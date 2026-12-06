<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Merchandisers\MerchandiserAssignmentResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Customer;
use App\Models\SalesRecord;
use App\Models\User;
use App\Support\SalesScope;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\On;

class SupervisorMerchandiserListWidget extends TableWidget
{
    protected static ?int $sort = 4;

    protected static ?string $heading = 'Merchandiser Overview';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole([
            'admin',
            'general_manager',
            'manager',
            'supervisor',
            'regional_manager',
            'area_sales_manager',
        ]);
    }

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public function table(Table $table): Table
    {
        $merchandiserIds = SalesScope::for(auth()->user())->merchandiserIds();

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
            ->query(
                fn () => User::query()
                    ->where('role', 'merchandiser')
                    ->whereIn('id', $merchandiserIds)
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
                    ->placeholder('-')
                    ->sortable(),
                TextColumn::make('lga.name')
                    ->label('LGA')
                    ->placeholder('-'),
                TextColumn::make('assigned_cities')
                    ->label('Assigned Cities')
                    ->getStateUsing(fn (User $record): string => implode(', ', $record->assigned_cities ?? []) ?: '-')
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('assignment_type')
                    ->label('Assigned To')
                    ->getStateUsing(fn (User $record): string => $record->merchandiserAssignmentType() ?? 'Unassigned')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Distributor' => 'info',
                        'Team Lead' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('assignment_name')
                    ->label('Assignee')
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
                TextColumn::make('sales_value')
                    ->label('Sales Value')
                    ->getStateUsing(fn (User $record): string => '₦'.number_format((float) ($salesTotals->get($record->id)?->sales_value ?? 0), 2))
                    ->toggleable(),
            ])
            ->recordActions([
                Action::make('manageAssignment')
                    ->label('Assign Merchandiser')
                    ->icon('heroicon-o-user-plus')
                    ->color('primary')
                    ->url(MerchandiserAssignmentResource::getUrl('index')),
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
}
