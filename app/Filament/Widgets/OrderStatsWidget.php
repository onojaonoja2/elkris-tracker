<?php

namespace App\Filament\Widgets;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Support\AccountantScope;
use App\Support\DashboardDateScope;
use App\Support\SalesScope;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

class OrderStatsWidget extends BaseWidget
{
    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole([
            'rep',
            'lead',
            'sales',
            'community_sales_representative',
            'open_market',
            'retail_market',
            'supervisor',
            'accountant',
            'general_accountant',
            'auditor',
            'manager',
            'general_manager',
            'admin',
        ]);
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $role = $user->getPrimaryRole();

        if (in_array($role, ['rep', 'lead', 'sales', 'community_sales_representative', 'open_market', 'retail_market'], true)) {
            return $this->agentStats($user->id);
        }

        if (in_array($role, ['supervisor', 'regional_manager', 'area_sales_manager'], true)) {
            return $this->supervisorStats();
        }

        if ($role === 'accountant' && AccountantScope::for($user)->isScoped()) {
            return $this->managementStats(true);
        }

        return $this->managementStats();
    }

    /**
     * @return array<int, Stat>
     */
    private function agentStats(int $userId): array
    {
        [$from, $to] = DashboardDateScope::fromSession();

        $role = auth()->user()->getPrimaryRole();
        $isCsr = $role === 'community_sales_representative';
        $isSales = $role === 'sales';

        $baseQuery = Order::where('is_migrated_order', false)
            ->whereBetween('created_at', [$from, $to]);

        if ($isCsr) {
            $baseQuery->where('assigned_to', $userId);
        } elseif ($isSales) {
            $baseQuery->where(fn ($q) => $q->where('user_id', $userId)->orWhere('assigned_to', $userId));
        } else {
            $baseQuery->where('user_id', $userId);
        }

        $total = (clone $baseQuery)->sum('total_price');
        $pending = (clone $baseQuery)->pendingDelivery()->sum('total_price');
        $delivered = (clone $baseQuery)->where('status', OrderStatus::Delivered)->sum('total_price');

        $stats = [
            Stat::make('My Total Orders', '₦'.number_format($total))
                ->description('Orders in selected range')
                ->icon('heroicon-o-shopping-cart')
                ->color('info')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-order-breakdown', { category: 'my' })"]),
            Stat::make('My Pending Orders', '₦'.number_format($pending))
                ->description('Awaiting delivery')
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-order-breakdown', { category: 'pending' })"]),
            Stat::make('My Delivered Orders', '₦'.number_format($delivered))
                ->description('Completed orders')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-order-breakdown', { category: 'delivered' })"]),
        ];

        if ($isSales) {
            $processedQuery = Order::where('is_migrated_order', false)
                ->whereBetween('created_at', [$from, $to])
                ->where('assigned_to', $userId)
                ->where('status', OrderStatus::Delivered);

            $processedValue = (clone $processedQuery)->sum('total_price');
            $processedCount = (clone $processedQuery)->count();

            $stats[] = Stat::make('My Processed Orders', '₦'.number_format($processedValue))
                ->description(number_format($processedCount).' delivered order(s) processed')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-order-breakdown', { category: 'processed' })"]);
        }

        return $stats;
    }

    /**
     * @return array<int, Stat>
     */
    private function supervisorStats(): array
    {
        [$from, $to] = DashboardDateScope::fromSession();

        $csrIds = SalesScope::for(auth()->user())->csrIds();
        $baseQuery = Order::whereIn('assigned_to', $csrIds)
            ->where('is_migrated_order', false)
            ->whereBetween('created_at', [$from, $to]);

        $total = (clone $baseQuery)->sum('total_price');
        $pending = (clone $baseQuery)->pendingDelivery()->sum('total_price');
        $delivered = (clone $baseQuery)->where('status', OrderStatus::Delivered)->sum('total_price');
        $completed = (clone $baseQuery)->where('status', OrderStatus::Delivered)->count();

        return [
            Stat::make('CSR Orders Total', '₦'.number_format($total))
                ->description('All CSR orders')
                ->icon('heroicon-o-shopping-cart')
                ->color('info')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-order-breakdown', { category: 'csr' })"]),
            Stat::make('CSR Pending Orders', '₦'.number_format($pending))
                ->description('Awaiting delivery')
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-order-breakdown', { category: 'pending' })"]),
            Stat::make('CSR Delivered Orders', '₦'.number_format($delivered))
                ->description('Completed orders')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-order-breakdown', { category: 'delivered' })"]),
            Stat::make('CSR Completed Orders', number_format($completed))
                ->description('Number of completed orders')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-csr-order-breakdown')"]),
        ];
    }

    /**
     * @return array<int, Stat>
     */
    private function managementStats(bool $accountantScoped = false): array
    {
        [$from, $to] = DashboardDateScope::fromSession();

        $scope = $accountantScoped ? AccountantScope::for(auth()->user()) : null;

        $csrIds = User::where('role', 'community_sales_representative')
            ->when($scope?->isScoped(), fn ($query) => $query->whereIn('state_id', $scope->stateIds()))
            ->active()
            ->pluck('id');

        $baseQuery = Order::where('is_migrated_order', false)
            ->whereBetween('created_at', [$from, $to]);

        if ($scope) {
            $baseQuery = $scope->applyToOrders($baseQuery);
        }

        $total = (clone $baseQuery)->sum('total_price');
        $pending = (clone $baseQuery)->pendingDelivery()->sum('total_price');
        $delivered = (clone $baseQuery)->where('status', OrderStatus::Delivered)->sum('total_price');
        $csrCompleted = (clone $baseQuery)
            ->where('status', OrderStatus::Delivered)
            ->whereIn('assigned_to', $csrIds)
            ->count();

        $stats = [
            Stat::make('Total Orders Value', '₦'.number_format($total))
                ->description('Across all channels')
                ->icon('heroicon-o-shopping-cart')
                ->color('info')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-order-breakdown', { category: 'total' })"]),
            Stat::make('Pending Orders Value', '₦'.number_format($pending))
                ->description('Awaiting delivery')
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-order-breakdown', { category: 'pending' })"]),
            Stat::make('Delivered Orders Value', '₦'.number_format($delivered))
                ->description('Completed orders')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-order-breakdown', { category: 'delivered' })"]),
        ];

        $categories = [
            ['label' => 'CSR Orders', 'role' => 'community_sales_representative', 'icon' => 'heroicon-o-users'],
            ['label' => 'Open Market Orders', 'role' => 'open_market', 'icon' => 'heroicon-o-shopping-bag'],
            ['label' => 'Retail Market Orders', 'role' => 'retail_market', 'icon' => 'heroicon-o-building-storefront'],
        ];

        foreach ($categories as $category) {
            if ($category['role'] === 'community_sales_representative') {
                $categoryScoped = (clone $baseQuery)->whereIn('assigned_to', $csrIds);
            } else {
                $categoryScoped = (clone $baseQuery)->whereHas('user', fn ($q) => $q->where('role', $category['role']));
            }

            $categoryTotal = (clone $categoryScoped)->sum('total_price');

            $categoryPending = (clone $categoryScoped)
                ->pendingDelivery()
                ->sum('total_price');

            $categoryDelivered = (clone $categoryScoped)
                ->where('status', OrderStatus::Delivered)
                ->sum('total_price');

            $stats[] = Stat::make($category['label'], '₦'.number_format($categoryTotal))
                ->description('Pending: ₦'.number_format($categoryPending).' | Delivered: ₦'.number_format($categoryDelivered))
                ->icon($category['icon'])
                ->color('primary')
                ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-order-breakdown', { category: '{$category['role']}' })"]);
        }

        $stats[] = Stat::make('CSR Completed Orders', number_format($csrCompleted))
            ->description('Number of completed orders')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->extraAttributes(['class' => 'cursor-pointer', 'wire:click' => "\$dispatch('open-csr-order-breakdown')"]);

        return $stats;
    }
}
