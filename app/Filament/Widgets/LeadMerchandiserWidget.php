<?php

namespace App\Filament\Widgets;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\On;

class LeadMerchandiserWidget extends TableWidget
{
    protected static ?int $sort = 6;

    protected static ?string $heading = 'My Merchandisers';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->check() && auth()->user()->hasRole('lead');
    }

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public function table(Table $table): Table
    {
        $leadId = auth()->id();
        $leadStateId = auth()->user()->state_id;

        return $table
            ->query(
                fn () => User::query()
                    ->where('role', 'merchandiser')
                    ->where(function ($query) use ($leadId, $leadStateId): void {
                        $query->where('merchandiser_team_lead_id', $leadId)
                            ->orWhere(function ($query) use ($leadStateId): void {
                                $query->whereNull('distributor_id')
                                    ->whereNull('merchandiser_team_lead_id')
                                    ->when($leadStateId, fn ($query) => $query->where('state_id', $leadStateId))
                                    ->when(! $leadStateId, fn ($query) => $query->whereRaw('1 = 0'));
                            });
                    })
                    ->with(['state', 'lga', 'distributor', 'merchandiserTeamLead'])
                    ->orderBy('name')
            )
            ->columns([
                TextColumn::make('name')
                    ->label('Merchandiser')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->label('Phone')
                    ->placeholder('-'),
                TextColumn::make('state.name')
                    ->label('State')
                    ->placeholder('-'),
                TextColumn::make('lga.name')
                    ->label('LGA')
                    ->placeholder('-'),
                TextColumn::make('assigned_cities')
                    ->label('Assigned Cities')
                    ->getStateUsing(fn (User $record): string => implode(', ', $record->assigned_cities ?? []) ?: '-')
                    ->wrap(),
                TextColumn::make('assignment')
                    ->label('Assignment')
                    ->getStateUsing(fn (User $record): string => $record->merchandiserAssignmentType() ?? 'Unassigned')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Team Lead' => 'success',
                        'Distributor' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('assignment_name')
                    ->label('Assigned To')
                    ->getStateUsing(fn (User $record): string => $record->merchandiserAssignmentName() ?? 'Unassigned'),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Active' : 'Suspended')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
            ])
            ->recordActions([
                Action::make('assignToMe')
                    ->label('Assign to Me')
                    ->icon('heroicon-o-user-plus')
                    ->color('success')
                    ->visible(fn (User $record): bool => $record->distributor_id === null
                        && $record->merchandiser_team_lead_id === null)
                    ->requiresConfirmation()
                    ->modalHeading('Assign Merchandiser to Yourself')
                    ->modalDescription(fn (User $record): string => "Assign {$record->name} to yourself as their Team Lead?")
                    ->action(function (User $record): void {
                        $record->update([
                            'distributor_id' => null,
                            'merchandiser_team_lead_id' => auth()->id(),
                        ]);

                        Notification::make()
                            ->title('Merchandiser assigned')
                            ->body("{$record->name} has been assigned to you as Team Lead.")
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    }),
                Action::make('remove')
                    ->label('Remove')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (User $record): bool => (int) $record->merchandiser_team_lead_id === (int) auth()->id())
                    ->requiresConfirmation()
                    ->modalHeading('Remove Merchandiser Assignment')
                    ->modalDescription(fn (User $record): string => "Remove yourself as {$record->name}'s Team Lead?")
                    ->action(function (User $record): void {
                        $record->update(['merchandiser_team_lead_id' => null]);

                        Notification::make()
                            ->title('Merchandiser unassigned')
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    }),
            ])
            ->defaultSort('name')
            ->paginated([10, 25, 50, -1]);
    }
}
