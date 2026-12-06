<?php

namespace App\Filament\Widgets;

use App\Models\AgentStock;
use App\Models\Customer;
use App\Models\SalesRecord;
use App\Support\DashboardDateScope;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

class MerchandiserStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->check() && auth()->user()->hasRole('merchandiser');
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        [$from, $to] = DashboardDateScope::fromSession();

        $stockQuantity = (int) AgentStock::query()->where('user_id', $user->id)->sum('quantity');
        $customerCount = Customer::query()->where('agent_id', $user->id)->count();
        $salesCount = SalesRecord::query()
            ->where('agent_id', $user->id)
            ->whereBetween('created_at', [$from, $to])
            ->count();
        $salesValue = (float) SalesRecord::query()
            ->where('agent_id', $user->id)
            ->whereBetween('created_at', [$from, $to])
            ->where('status', '!=', 'rejected')
            ->sum('total_value');
        $creditPending = (float) SalesRecord::outstanding()
            ->where('agent_id', $user->id)
            ->whereBetween('created_at', [$from, $to])
            ->sum('total_value');
        $flagged = SalesRecord::query()
            ->where('agent_id', $user->id)
            ->whereNotNull('accountant_flagged_at')
            ->whereNull('accountant_flag_resolved_at')
            ->count();

        return [
            Stat::make('My Sales', '₦'.number_format($salesValue, 2))
                ->description($salesCount.' records in selected range')
                ->icon('heroicon-o-banknotes')
                ->color('success'),
            Stat::make('Stock at Hand', number_format($stockQuantity))
                ->description('Units currently held')
                ->icon('heroicon-o-cube')
                ->color('info'),
            Stat::make('Customers', number_format($customerCount))
                ->description('Customers added by you')
                ->icon('heroicon-o-users')
                ->color('primary'),
            Stat::make('Credit Outstanding', '₦'.number_format($creditPending, 2))
                ->description('Pending collections')
                ->icon('heroicon-o-clock')
                ->color('warning'),
            Stat::make('Accountant Flags', number_format($flagged))
                ->description('Awaiting ASM clarification')
                ->icon('heroicon-o-flag')
                ->color($flagged > 0 ? 'danger' : 'gray'),
            Stat::make('Assignment', $user->merchandiserAssignmentName() ?? 'Unassigned')
                ->description($user->merchandiserAssignmentType() ?? 'Awaiting assignment')
                ->icon('heroicon-o-user-group')
                ->color('gray'),
        ];
    }
}
