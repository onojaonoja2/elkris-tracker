<?php

namespace App\Filament\Widgets;

use App\Filament\Exports\UserExporter;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ExportAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\On;

class LeadCsrAssignmentWidget extends TableWidget
{
    protected static ?int $sort = 5;

    protected static ?string $heading = 'CSR Assignment';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->check() && auth()->user()->hasRole('lead');
    }

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->query(
                fn () => User::where('role', 'community_sales_representative')
                    ->with(['state', 'lga', 'lead', 'portfolioAgent'])
                    ->orderBy('name')
            )
            ->columns([
                TextColumn::make('name')
                    ->label('CSR Name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('phone')
                    ->label('Phone')
                    ->placeholder('N/A'),

                TextColumn::make('lga.name')
                    ->label('LGA')
                    ->searchable(),

                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Active' : 'Suspended'),

                TextColumn::make('team_lead_assignment')
                    ->label('Team Lead')
                    ->getStateUsing(fn (User $record): string => match (true) {
                        $record->lead_id === null => 'Unassigned',
                        $record->lead_id === auth()->id() => 'You (Team Lead)',
                        default => $record->lead?->name ?? 'Other',
                    })
                    ->badge()
                    ->color(fn (User $record): string => match (true) {
                        $record->lead_id === null => 'gray',
                        $record->lead_id === auth()->id() => 'success',
                        default => 'info',
                    }),

                TextColumn::make('portfolioAgent.name')
                    ->label('Assigned Rep')
                    ->placeholder('Unassigned')
                    ->badge()
                    ->color(fn (?string $state): string => $state ? 'success' : 'gray'),
            ])
            ->recordActions([
                Action::make('assignTeamLead')
                    ->label('Assign to Me as Team Lead')
                    ->icon('heroicon-o-user-plus')
                    ->color('success')
                    ->size('sm')
                    ->visible(fn (User $record): bool => $record->lead_id !== auth()->id())
                    ->requiresConfirmation()
                    ->modalHeading('Assign CSR to Yourself')
                    ->modalDescription(fn (User $record): string => "Assign {$record->name} to yourself as their Team Lead?")
                    ->modalButton('Assign')
                    ->action(function (User $record): void {
                        $record->update(['lead_id' => auth()->id()]);

                        Notification::make()
                            ->title('Team Lead assigned')
                            ->body("{$record->name} has been assigned to you as Team Lead.")
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    }),

                Action::make('unassignTeamLead')
                    ->label('Remove Team Lead')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->size('sm')
                    ->visible(fn (User $record): bool => $record->lead_id === auth()->id())
                    ->requiresConfirmation()
                    ->modalHeading('Remove Team Lead Assignment')
                    ->modalDescription(fn (User $record): string => "Remove yourself as {$record->name}'s Team Lead?")
                    ->modalButton('Remove')
                    ->action(function (User $record): void {
                        $record->update(['lead_id' => null]);

                        Notification::make()
                            ->title('Team Lead removed')
                            ->body("{$record->name}'s Team Lead assignment has been removed.")
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    }),

                Action::make('assignRep')
                    ->label(fn (User $record): string => $record->portfolio_agent_id ? 'Reassign Rep' : 'Assign Rep')
                    ->icon('heroicon-o-user-group')
                    ->color('info')
                    ->size('sm')
                    ->visible(fn (): bool => User::activeRepOptions() !== [])
                    ->form([
                        Select::make('rep_id')
                            ->label('Select Rep')
                            ->options(fn (): array => User::activeRepOptions())
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (User $record, array $data): void {
                        $rep = User::find($data['rep_id']);

                        if (! $rep) {
                            return;
                        }

                        $record->update(['portfolio_agent_id' => $rep->id]);

                        Notification::make()
                            ->title('Rep assigned')
                            ->body("{$record->name} has been assigned to {$rep->name}.")
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    }),

                Action::make('unassignRep')
                    ->label('Remove Rep')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->size('sm')
                    ->visible(fn (User $record): bool => $record->portfolio_agent_id !== null)
                    ->requiresConfirmation()
                    ->modalHeading('Remove Rep Assignment')
                    ->modalDescription(fn (User $record): string => "Remove {$record->name}'s Rep assignment?")
                    ->modalButton('Remove')
                    ->action(function (User $record): void {
                        $record->update(['portfolio_agent_id' => null]);

                        Notification::make()
                            ->title('Rep unassigned')
                            ->body("{$record->name}'s Rep assignment has been removed.")
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    }),
            ])
            ->defaultSort('name')
            ->headerActions([
                ExportAction::make()
                    ->exporter(UserExporter::class),
            ])
            ->paginated([10, 25, 50, -1]);
    }
}
