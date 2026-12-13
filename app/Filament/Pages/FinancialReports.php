<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Models\Account;
use App\Services\AccountingService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialReports extends Page
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/financial-reports';

    protected static ?string $slug = 'financial-reports';

    protected static ?string $title = 'Financial Reports';

    protected static ?string $navigationLabel = 'Financial Reports';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?int $navigationSort = 108;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
    ];

    protected string $view = 'filament.pages.financial-reports';

    public string $tab = 'trial_balance';

    public string $from = '';

    public string $to = '';

    public $accountId = null;

    public function mount(): void
    {
        $this->from = now()->startOfYear()->toDateString();
        $this->to = now()->toDateString();
        $this->accountId = Account::query()->active()->orderBy('code')->value('id');
    }

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->canAccessFinance();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check()
            && auth()->user()->canAccessFinance()
            && ! auth()->user()->hasRole('supervisor');
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['trial_balance', 'profit_and_loss', 'balance_sheet', 'cash_flow', 'general_ledger'], true)
            ? $tab
            : 'trial_balance';
    }

    /**
     * @return array{from: Carbon, to: Carbon}
     */
    private function period(): array
    {
        try {
            $from = Carbon::parse($this->from ?: now()->startOfYear());
            $to = Carbon::parse($this->to ?: now());
        } catch (\Throwable) {
            $from = now()->startOfYear();
            $to = now();
        }

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function trialBalance(): Collection
    {
        $period = $this->period();

        return AccountingService::trialBalance($period['from'], $period['to']);
    }

    /**
     * @return array<string, mixed>
     */
    public function profitAndLoss(): array
    {
        $period = $this->period();

        return AccountingService::profitAndLoss($period['from'], $period['to']);
    }

    /**
     * @return array<string, mixed>
     */
    public function balanceSheet(): array
    {
        return AccountingService::balanceSheet($this->period()['to']);
    }

    /**
     * @return array<string, mixed>
     */
    public function cashFlow(): array
    {
        $period = $this->period();

        return AccountingService::cashFlow($period['from'], $period['to']);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function generalLedger(): ?array
    {
        $account = $this->accountId ? Account::query()->find($this->accountId) : null;

        if (! $account) {
            return null;
        }

        $period = $this->period();

        return array_merge(
            ['account' => $account],
            AccountingService::generalLedger($account, $period['from'], $period['to']),
        );
    }

    /**
     * @return array<int, string>
     */
    public function accounts(): array
    {
        return Account::query()
            ->active()
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Account $account): array => [
                $account->id => "{$account->code} - {$account->name}",
            ])
            ->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('info')
                ->action(fn (): StreamedResponse => $this->exportCurrentTab()),
        ];
    }

    private function exportCurrentTab(): StreamedResponse
    {
        $rows = match ($this->tab) {
            'profit_and_loss' => $this->profitAndLossExportRows(),
            'balance_sheet' => $this->balanceSheetExportRows(),
            'cash_flow' => $this->cashFlowExportRows(),
            'general_ledger' => $this->generalLedgerExportRows(),
            default => $this->trialBalanceExportRows(),
        };

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Financial Report', str_replace('_', ' ', ucfirst($this->tab)), $this->from, $this->to]);

            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, 'financial-report-'.str_replace('_', '-', $this->tab).'-'.now()->format('Ymd_His').'.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function trialBalanceExportRows(): array
    {
        $rows = [['Code', 'Account', 'Type', 'Debit', 'Credit', 'Balance']];

        foreach ($this->trialBalance() as $row) {
            $rows[] = [
                $row['account']->code,
                $row['account']->name,
                $row['account']->type->getLabel(),
                $row['debit'],
                $row['credit'],
                $row['balance'],
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function profitAndLossExportRows(): array
    {
        $report = $this->profitAndLoss();
        $rows = [['Type', 'Account', 'Amount']];

        foreach ($report['income'] as $row) {
            $rows[] = ['Income', $row['account']->name, $row['amount']];
        }

        foreach ($report['expenses'] as $row) {
            $rows[] = ['Expense', $row['account']->name, $row['amount']];
        }

        $rows[] = ['Net Profit', '', $report['net_profit']];

        return $rows;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function balanceSheetExportRows(): array
    {
        $report = $this->balanceSheet();
        $rows = [['Section', 'Code', 'Account', 'Amount']];

        foreach ($report['assets'] as $row) {
            $rows[] = ['Assets', $row['code'], $row['name'], $row['amount']];
        }

        foreach ($report['liabilities'] as $row) {
            $rows[] = ['Liabilities', $row['code'], $row['name'], $row['amount']];
        }

        foreach ($report['equity'] as $row) {
            $rows[] = ['Equity', $row['code'], $row['name'], $row['amount']];
        }

        $rows[] = ['Total Assets', '', '', $report['total_assets']];
        $rows[] = ['Total Liabilities & Equity', '', '', $report['total_liabilities_and_equity']];

        return $rows;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function cashFlowExportRows(): array
    {
        $report = $this->cashFlow();
        $rows = [['Section', 'Description', 'Amount']];

        $rows[] = ['Operating', 'Net profit', $report['net_profit']];

        foreach ($report['sections'] as $section => $lines) {
            foreach ($lines as $line) {
                $rows[] = [ucfirst($section), $line['name'], $line['amount']];
            }
        }

        $rows[] = ['Net Change in Cash', '', $report['net_change']];
        $rows[] = ['Opening Cash', '', $report['opening_cash']];
        $rows[] = ['Closing Cash', '', $report['closing_cash']];

        return $rows;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function generalLedgerExportRows(): array
    {
        $report = $this->generalLedger();
        $rows = [['Date', 'Reference', 'Description', 'Debit', 'Credit', 'Balance']];

        if (! $report) {
            return $rows;
        }

        $rows[] = ['', '', 'Opening Balance', '', '', $report['opening_balance']];

        foreach ($report['lines'] as $line) {
            $rows[] = [
                $line['date']?->format('d/m/Y'),
                $line['reference'],
                $line['description'],
                $line['debit'],
                $line['credit'],
                $line['balance'],
            ];
        }

        $rows[] = ['', '', 'Closing Balance', '', '', $report['closing_balance']];

        return $rows;
    }
}
