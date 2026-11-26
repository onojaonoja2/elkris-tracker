<?php

namespace App\Filament\Widgets;

use App\Models\Account;
use App\Services\BankReconciliationService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

class BankReconciliationStatsWidget extends BaseWidget
{
    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->isFinanceViewer() ?? false;
    }

    protected function getStats(): array
    {
        $bank = Account::query()
            ->where('is_cash', true)
            ->orderBy('code')
            ->first();

        if (! $bank) {
            return [
                Stat::make('Bank Reconciliation', 'No bank account')
                    ->description('Add a cash or bank account in the chart of accounts')
                    ->color('warning'),
            ];
        }

        $summary = BankReconciliationService::summary($bank, now()->startOfYear(), now());

        return [
            Stat::make('Book Balance', '₦'.number_format($summary['book_balance'], 2))
                ->description($bank->name)
                ->icon('heroicon-o-book-open')
                ->color('info'),
            Stat::make('Statement Movement', '₦'.number_format($summary['statement_movement'], 2))
                ->description('Year to date')
                ->icon('heroicon-o-building-library')
                ->color('primary'),
            Stat::make('Unmatched Lines', (string) $summary['unmatched_count'])
                ->description('₦'.number_format($summary['unmatched_net'], 2).' net')
                ->icon('heroicon-o-exclamation-triangle')
                ->color($summary['unmatched_count'] > 0 ? 'warning' : 'success'),
            Stat::make('Reconciled Balance', '₦'.number_format($summary['reconciled_balance'], 2))
                ->description('After unmatched statement items')
                ->icon('heroicon-o-check-badge')
                ->color('success'),
        ];
    }
}
