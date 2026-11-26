<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\FinanceSubledgers;
use App\Filament\Pages\FinancialReports;
use App\Models\Account;
use App\Models\Invoice;
use App\Services\AccountingService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

class FinanceOverviewWidget extends BaseWidget
{
    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->isFinanceViewer() ?? false;
    }

    protected function getStats(): array
    {
        if (! AccountingService::configured()) {
            return [
                Stat::make('Finance Not Configured', 'Set up accounts')
                    ->description('Seed the chart of accounts to enable financial reporting')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->color('warning')
                    ->url(FinancialReports::getUrl()),
            ];
        }

        $profit = AccountingService::profitAndLoss(now()->startOfMonth(), now());
        $cashAccounts = Account::query()->where('is_cash', true)->get();
        $cash = $cashAccounts->sum(fn (Account $account): float => AccountingService::accountBalance($account, now()));
        $receivables = Invoice::query()->sales()->open()->sum('balance');
        $payables = Invoice::query()->purchase()->open()->sum('balance');

        return [
            Stat::make('Revenue (This Month)', self::formatCurrency((float) $profit['total_income']))
                ->description('Posted income')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->url(FinancialReports::getUrl()),
            Stat::make('Net Profit (This Month)', self::formatCurrency((float) $profit['net_profit']))
                ->description('Income less expenses')
                ->icon('heroicon-o-chart-bar')
                ->color($profit['net_profit'] >= 0 ? 'success' : 'danger')
                ->url(FinancialReports::getUrl()),
            Stat::make('Cash & Bank', self::formatCurrency((float) $cash))
                ->description('Current cash position')
                ->icon('heroicon-o-building-library')
                ->color('info'),
            Stat::make('Receivables', self::formatCurrency((float) $receivables))
                ->description('Open customer invoices')
                ->icon('heroicon-o-arrow-down-left')
                ->color('warning')
                ->url(FinanceSubledgers::getUrl()),
            Stat::make('Payables', self::formatCurrency((float) $payables))
                ->description('Open supplier invoices')
                ->icon('heroicon-o-arrow-up-right')
                ->color('danger')
                ->url(FinanceSubledgers::getUrl()),
        ];
    }

    private static function formatCurrency(float $amount): string
    {
        $absolute = abs($amount);

        if ($absolute >= 1000000000) {
            return '₦'.number_format($amount / 1000000000, 1).'B';
        }

        if ($absolute >= 1000000) {
            return '₦'.number_format($amount / 1000000, 1).'M';
        }

        if ($absolute >= 1000) {
            return '₦'.number_format($amount / 1000, 1).'K';
        }

        return '₦'.number_format($amount, 2);
    }
}
