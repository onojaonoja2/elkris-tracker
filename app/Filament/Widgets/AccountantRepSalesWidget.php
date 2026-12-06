<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Support\AccountantScope;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;

class AccountantRepSalesWidget extends TableWidget
{
    protected static ?string $heading = 'Rep & Lead Sales Breakdown';

    protected int|string|array $columnSpan = 'full';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->isFinanceViewer() ?? false;
    }

    private function salesQuery(): Builder
    {
        $role = $this->tableFilters['role']['value'] ?? 'rep';
        $relation = $role === 'lead' ? 'leadCustomers' : 'repCustomers';

        $scope = AccountantScope::for(auth()->user());

        return User::where('role', $role)
            ->when($scope->isScoped(), fn (Builder $query) => $query->whereIn('state_id', $scope->stateIds()))
            ->with('lead')
            ->withCount(["{$relation} as orders_count" => function ($query) {
                $query->whereHas('orders', fn ($orders) => $orders->whereIn('status', [
                    'delivered',
                    'confirmed',
                    'completed',
                ]));
            }]);
    }

    public function table(Table $table): Table
    {
        $role = $this->tableFilters['role']['value'] ?? 'rep';

        return $table
            ->query($this->salesQuery())
            ->columns([
                TextColumn::make('name')
                    ->label(ucfirst($role)),
                TextColumn::make('my_id')
                    ->label('ID')
                    ->placeholder('-'),
                TextColumn::make('lead.name')
                    ->label('Team Lead')
                    ->placeholder('Unassigned'),
                TextColumn::make('total_sales')
                    ->label('Total Sales (₦)')
                    ->money('NGN')
                    ->state(function (User $record): float {
                        return $this->salesTotal($record);
                    }),
                TextColumn::make('orders_count')
                    ->label('Orders'),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Show')
                    ->options([
                        'rep' => 'Reps',
                        'lead' => 'Leads',
                    ])
                    ->default('rep'),
            ])
            ->defaultSort('orders_count', 'desc')
            ->recordActions([
                Action::make('viewRepSales')
                    ->label('View')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->action(fn (User $record) => $this->dispatch('open-rep-sales-breakdown', userId: $record->id)),
            ])
            ->headerActions([
                Action::make('export')
                    ->label('Export')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('info')
                    ->action(function () {
                        $role = $this->tableFilters['role']['value'] ?? 'rep';
                        $records = $this->getFilteredTableQuery()
                            ->orderByDesc('orders_count')
                            ->get();

                        return response()->streamDownload(function () use ($records) {
                            $file = fopen('php://output', 'w');
                            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
                            fputcsv($file, ['Name', 'ID', 'Team Lead', 'Orders', 'Total Sales (NGN)']);

                            foreach ($records as $record) {
                                fputcsv($file, [
                                    $record->name,
                                    $record->my_id ?? '-',
                                    $record->lead?->name ?? '-',
                                    $record->orders_count,
                                    number_format($this->salesTotal($record), 2),
                                ]);
                            }

                            fclose($file);
                        }, 'rep_lead_sales_breakdown_'.$role.'_'.date('Y_m_d_H_i_s').'.csv', [
                            'Content-Type' => 'text/csv',
                        ]);
                    }),
            ])
            ->paginated(false);
    }

    protected function salesTotal(User $record): float
    {
        $relation = $record->role === 'lead' ? 'leadCustomers' : 'repCustomers';

        return (float) $record->{$relation}()
            ->whereHas('orders', fn ($orders) => $orders->whereIn('status', [
                'delivered',
                'confirmed',
                'completed',
            ]))
            ->join('orders', 'orders.customer_id', '=', 'customers.id')
            ->whereIn('orders.status', ['delivered', 'confirmed', 'completed'])
            ->sum('orders.total_price');
    }
}
