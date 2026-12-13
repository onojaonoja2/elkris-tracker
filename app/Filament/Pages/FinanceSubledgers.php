<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Models\Invoice;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

class FinanceSubledgers extends Page
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/finance-subledgers';

    protected static ?string $slug = 'finance-subledgers';

    protected static ?string $title = 'Receivables & Payables';

    protected static ?string $navigationLabel = 'Receivables & Payables';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?int $navigationSort = 107;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
    ];

    protected string $view = 'filament.pages.finance-subledgers';

    public string $tab = 'receivables';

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
        $this->tab = in_array($tab, ['receivables', 'payables'], true) ? $tab : 'receivables';
    }

    /**
     * @return Collection<int, Invoice>
     */
    public function receivables(): Collection
    {
        return Invoice::query()
            ->sales()
            ->open()
            ->with('customer')
            ->orderBy('due_date')
            ->get();
    }

    /**
     * @return Collection<int, Invoice>
     */
    public function payables(): Collection
    {
        return Invoice::query()
            ->purchase()
            ->open()
            ->orderBy('due_date')
            ->get();
    }

    /**
     * @return array{total: float, overdue: float, count: int, overdue_count: int}
     */
    public function totals(Collection $invoices): array
    {
        $overdue = $invoices->filter(fn (Invoice $invoice): bool => $invoice->due_date && $invoice->due_date->isBefore(today()));

        return [
            'total' => round((float) $invoices->sum('balance'), 2),
            'overdue' => round((float) $overdue->sum('balance'), 2),
            'count' => $invoices->count(),
            'overdue_count' => $overdue->count(),
        ];
    }
}
