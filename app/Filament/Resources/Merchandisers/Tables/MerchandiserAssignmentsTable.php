<?php

namespace App\Filament\Resources\Merchandisers\Tables;

use App\Filament\Resources\Merchandisers\MerchandiserAssignmentResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Customer;
use App\Models\Distributor;
use App\Models\SalesRecord;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MerchandiserAssignmentsTable
{
    public static function configure(Table $table): Table
    {
        $merchandiserIds = MerchandiserAssignmentResource::getEloquentQuery()->pluck('id');

        $customerCounts = Customer::query()
            ->whereIn('agent_id', $merchandiserIds)
            ->selectRaw('agent_id, COUNT(*) as aggregate')
            ->groupBy('agent_id')
            ->pluck('aggregate', 'agent_id');

        $salesTotals = SalesRecord::query()
            ->whereIn('agent_id', $merchandiserIds)
            ->where('status', 'approved')
            ->selectRaw('agent_id, COUNT(*) as sales_count, COALESCE(SUM(total_value), 0) as sales_value')
            ->groupBy('agent_id')
            ->get()
            ->keyBy('agent_id');

        return $table
            ->query(fn () => MerchandiserAssignmentResource::getEloquentQuery()->orderBy('name'))
            ->columns([
                TextColumn::make('name')
                    ->label('Merchandiser')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->label('Phone')
                    ->searchable()
                    ->placeholder('-'),
                TextColumn::make('state.name')
                    ->label('State')
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('lga.name')
                    ->label('LGA')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('assigned_cities')
                    ->label('Assigned Cities')
                    ->getStateUsing(fn (User $record): string => implode(', ', $record->assigned_cities ?? []) ?: '-')
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('assignment_type')
                    ->label('Assignment Type')
                    ->getStateUsing(fn (User $record): string => $record->merchandiserAssignmentType() ?? 'Unassigned')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Distributor' => 'info',
                        'Team Lead' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('assignment_name')
                    ->label('Assigned To')
                    ->getStateUsing(fn (User $record): string => $record->merchandiserAssignmentName() ?? 'Unassigned')
                    ->placeholder('Unassigned'),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Active' : 'Suspended')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                TextColumn::make('customers_added')
                    ->label('Customers')
                    ->getStateUsing(fn (User $record): int => (int) ($customerCounts[$record->id] ?? 0))
                    ->numeric()
                    ->toggleable(),
                TextColumn::make('sales_count')
                    ->label('Sales')
                    ->getStateUsing(fn (User $record): int => (int) ($salesTotals->get($record->id)?->sales_count ?? 0))
                    ->numeric()
                    ->toggleable(),
                TextColumn::make('sales_value')
                    ->label('Sales Value')
                    ->getStateUsing(fn (User $record): string => '₦'.number_format((float) ($salesTotals->get($record->id)?->sales_value ?? 0), 2))
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Registered')
                    ->date('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('state_id')
                    ->label('State')
                    ->relationship('state', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('is_active')
                    ->label('Status')
                    ->options([
                        '1' => 'Active',
                        '0' => 'Suspended',
                    ]),
                Filter::make('assignment_type')
                    ->label('Assignment')
                    ->form([
                        Select::make('assignment_type')
                            ->options([
                                'distributor' => 'Assigned to Distributor',
                                'team_lead' => 'Assigned to Team Lead',
                                'unassigned' => 'Unassigned',
                            ])
                            ->placeholder('All'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['assignment_type'] ?? null) {
                            'distributor' => $query->whereNotNull('distributor_id'),
                            'team_lead' => $query->whereNotNull('merchandiser_team_lead_id'),
                            'unassigned' => $query->whereNull('distributor_id')->whereNull('merchandiser_team_lead_id'),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                self::assignAction(),
                self::unassignAction(),
                Action::make('viewProfile')
                    ->label('View Profile')
                    ->icon('heroicon-o-identification')
                    ->color('gray')
                    ->url(fn (User $record): string => UserResource::getUrl('edit', ['record' => $record]))
                    ->visible(fn (User $record): bool => UserResource::canEditRecord($record)),
            ])
            ->defaultSort('name')
            ->paginated([10, 25, 50, -1]);
    }

    private static function assignAction(): Action
    {
        return Action::make('assign')
            ->label(fn (User $record): string => $record->distributor_id || $record->merchandiser_team_lead_id ? 'Reassign' : 'Assign')
            ->icon('heroicon-o-user-plus')
            ->color('primary')
            ->form(function (User $record): array {
                $isTeamLead = auth()->user()?->hasRole('lead') ?? false;

                return [
                    Radio::make('assignment_type')
                        ->label('Assign To')
                        ->options($isTeamLead
                            ? ['team_lead' => 'Me (Team Lead)']
                            : [
                                'distributor' => 'Distributor',
                                'team_lead' => 'Team Lead',
                            ])
                        ->default($isTeamLead
                            ? 'team_lead'
                            : ($record->distributor_id ? 'distributor' : ($record->merchandiser_team_lead_id ? 'team_lead' : null)))
                        ->required()
                        ->live(),
                    Select::make('distributor_id')
                        ->label('Distributor')
                        ->options(fn (): array => Distributor::activeOptions($record->state_id))
                        ->searchable()
                        ->visible(fn (Get $get): bool => ! $isTeamLead && $get('assignment_type') === 'distributor')
                        ->required(fn (Get $get): bool => ! $isTeamLead && $get('assignment_type') === 'distributor')
                        ->default($record->distributor_id),
                    Select::make('team_lead_id')
                        ->label('Team Lead')
                        ->options(fn (): array => $isTeamLead
                            ? [auth()->id() => auth()->user()->name]
                            : self::teamLeadOptions($record->state_id))
                        ->searchable()
                        ->visible(fn (Get $get): bool => $get('assignment_type') === 'team_lead')
                        ->required(fn (Get $get): bool => $get('assignment_type') === 'team_lead')
                        ->default($isTeamLead ? auth()->id() : $record->merchandiser_team_lead_id),
                ];
            })
            ->action(function (User $record, array $data): void {
                $type = $data['assignment_type'] ?? null;
                $isTeamLead = auth()->user()?->hasRole('lead') ?? false;

                if ($isTeamLead && ($type !== 'team_lead' || (int) ($data['team_lead_id'] ?? 0) !== (int) auth()->id())) {
                    self::assignmentFailed('Team leads can only assign merchandisers to themselves.');

                    return;
                }

                if ($type === 'distributor') {
                    $distributor = Distributor::query()->active()->find($data['distributor_id'] ?? null);

                    if (! $distributor) {
                        self::assignmentFailed('The selected distributor is no longer active.');

                        return;
                    }

                    if ($record->state_id && $distributor->state_id && (int) $distributor->state_id !== (int) $record->state_id) {
                        self::assignmentFailed('The distributor is outside the merchandiser\'s state.');

                        return;
                    }

                    $record->update([
                        'distributor_id' => $distributor->id,
                        'merchandiser_team_lead_id' => null,
                    ]);
                } elseif ($type === 'team_lead') {
                    $teamLead = User::query()
                        ->where('role', 'lead')
                        ->active()
                        ->find($data['team_lead_id'] ?? null);

                    if (! $teamLead) {
                        self::assignmentFailed('The selected team lead is no longer active.');

                        return;
                    }

                    if ($record->state_id && $teamLead->state_id && (int) $teamLead->state_id !== (int) $record->state_id) {
                        self::assignmentFailed('The team lead is outside the merchandiser\'s state.');

                        return;
                    }

                    $record->update([
                        'distributor_id' => null,
                        'merchandiser_team_lead_id' => $teamLead->id,
                    ]);
                } else {
                    self::assignmentFailed('Select a distributor or team lead.');

                    return;
                }

                Notification::make()
                    ->title('Merchandiser assigned')
                    ->body("{$record->name}'s assignment has been updated.")
                    ->success()
                    ->send();
            });
    }

    private static function unassignAction(): Action
    {
        return Action::make('unassign')
            ->label('Unassign')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Unassign Merchandiser')
            ->modalDescription(fn (User $record): string => "Remove {$record->name}'s distributor/team lead assignment?")
            ->visible(fn (User $record): bool => $record->distributor_id !== null || $record->merchandiser_team_lead_id !== null)
            ->action(function (User $record): void {
                $record->update([
                    'distributor_id' => null,
                    'merchandiser_team_lead_id' => null,
                ]);

                Notification::make()
                    ->title('Merchandiser unassigned')
                    ->success()
                    ->send();
            });
    }

    /**
     * @return array<int, string>
     */
    private static function teamLeadOptions(?int $stateId): array
    {
        return User::query()
            ->where('role', 'lead')
            ->active()
            ->when($stateId, fn (Builder $query) => $query->where(function (Builder $query) use ($stateId): void {
                $query->whereNull('state_id')->orWhere('state_id', $stateId);
            }))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private static function assignmentFailed(string $message): void
    {
        Notification::make()
            ->danger()
            ->title('Assignment failed')
            ->body($message)
            ->send();
    }
}
