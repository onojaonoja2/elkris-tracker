<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\SalesRecords\SalesRecordResource;
use App\Filament\Resources\StockTransactions\StockTransactionResource;
use App\Models\AgentStock;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\SalesRecord;
use App\Models\SalesRegion;
use App\Support\AccountantScope;
use App\Support\DashboardDateScope;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

class AccountantStatsOverviewWidget extends BaseWidget
{
    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    protected function getStats(): array
    {
        [$from, $to] = DashboardDateScope::fromSession();
        $scope = AccountantScope::for(auth()->user());

        $pendingSalesRecords = $scope->applyToSalesRecords(
            SalesRecord::whereIn('status', ['pending', 'receipt_uploaded'])
                ->whereBetween('created_at', [$from, $to])
        )->count();

        $totalCustomers = $scope->applyToCustomers(Customer::assigned())->count();

        $customersAddedToday = $scope->applyToCustomers(Customer::assigned())->whereDate('created_at', today())->count();

        $prospects = $scope->applyToCustomers(Customer::assigned())->hasNotPlacedOrder()->count();

        $loyalCustomers = $scope->applyToCustomers(Customer::assigned())->hasPlacedOrder()->count();

        $repSalesValue = $scope->applyToOrders(
            Order::where('status', OrderStatus::Delivered)
                ->where('is_migrated_order', false)
                ->whereBetween('created_at', [$from, $to])
                ->whereHas('customer', fn ($q) => $q->whereNotNull('rep_id'))
        )->sum('total_price');

        $totalWarehouseStock = $scope->applyToInventory(Inventory::query())->sum('quantity');

        $totalAgentStock = $scope->isScoped()
            ? AgentStock::whereIn('user_id', $scope->agentIds())->sum('quantity')
            : AgentStock::sum('quantity');

        $scopedAgentIds = $scope->isScoped()
            ? ($scope->agentIds() ?: [-1])
            : null;
        $totalChannelValue = SalesRecord::revenue($scopedAgentIds, $from, $to);

        $creditSalesOutstanding = $scope->applyToSalesRecords(SalesRecord::outstanding())
            ->whereBetween('created_at', [$from, $to])
            ->sum('total_value');

        $stats = [];

        if ($scope->isScoped()) {
            $stats[] = Stat::make(
                'Finance Zone',
                SalesRegion::query()->whereKey($scope->salesRegionId())->value('name') ?? 'Assigned zone',
            )
                ->description('Dashboard data is scoped to this zone')
                ->icon('heroicon-o-map')
                ->color('info');
        }

        $stats = array_merge($stats, [
            Stat::make('Total Customers', $totalCustomers)
                ->icon('heroicon-o-users')
                ->color('info')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-customer-breakdown')"]),
            Stat::make('Customers Added Today', $customersAddedToday)
                ->description('Added today')
                ->icon('heroicon-o-user-plus')
                ->color('success')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-customers-added-today')"]),
            Stat::make('Prospects', $prospects)
                ->description('Customers without orders')
                ->icon('heroicon-o-user')
                ->color('warning')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-prospect-breakdown')"]),
            Stat::make('Loyal Customers', $loyalCustomers)
                ->description('Customers with orders')
                ->icon('heroicon-o-heart')
                ->color('success')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-loyal-breakdown')"]),
            Stat::make('Pending Sales Records', $pendingSalesRecords)
                ->description('Pending accountant verification in selected range')
                ->icon('heroicon-o-receipt-percent')
                ->color('warning')
                ->url(SalesRecordResource::getUrl('index')),
            Stat::make('Credit Sales Outstanding', self::formatCurrency($creditSalesOutstanding))
                ->description('Pending credit collection in selected range')
                ->icon('heroicon-o-clock')
                ->color('danger')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-credit-breakdown', { category: 'total' })"]),
            Stat::make('Channel Sales Value', self::formatCurrency($totalChannelValue))
                ->description('Approved sales records in selected range')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-revenue-breakdown')"]),
            Stat::make('Rep Sales Value', self::formatCurrency($repSalesValue))
                ->description('Delivered orders in selected range')
                ->icon('heroicon-o-shopping-bag')
                ->color('info')
                ->url(OrderResource::getUrl('index')),
            Stat::make('Warehouse Stock', number_format($totalWarehouseStock))
                ->description('Total units in all warehouses')
                ->icon('heroicon-o-building-storefront')
                ->color('primary')
                ->url(StockTransactionResource::getUrl('index')),
            Stat::make('Agent Stock', number_format($totalAgentStock))
                ->description('Total units with agents')
                ->icon('heroicon-o-users')
                ->color('gray'),
        ]);

        return $stats;
    }

    protected static function formatCurrency(float $amount): string
    {
        if ($amount >= 1000000000) {
            return '₦'.number_format($amount / 1000000000, 1).'B';
        }
        if ($amount >= 1000000) {
            return '₦'.number_format($amount / 1000000, 1).'M';
        }
        if ($amount >= 1000) {
            return '₦'.number_format($amount / 1000, 1).'K';
        }

        return '₦'.number_format($amount, 0);
    }

    public static function canView(): bool
    {
        return auth()->user()?->isFinanceViewer() ?? false;
    }
}
