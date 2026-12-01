<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasDashboardBreakdownModals;
use App\Filament\Pages\Concerns\HasDashboardDateFilter;
use App\Filament\Widgets\AccountantCreditSalesWidget;
use App\Filament\Widgets\AccountantCustomersWidget;
use App\Filament\Widgets\AccountantSalesRecordsWidget;
use App\Filament\Widgets\AccountantStockLevelsWidget;
use App\Filament\Widgets\AccountantStockMovementsWidget;
use App\Filament\Widgets\AuditActivityWidget;
use App\Filament\Widgets\AuditorApprovalStatsWidget;
use App\Filament\Widgets\CreditSalesOutstandingStatsWidget;
use App\Filament\Widgets\FinanceOverviewWidget;
use App\Filament\Widgets\GeneralAccountantStatsWidget;
use App\Filament\Widgets\OfficeSalesStatsWidget;
use App\Filament\Widgets\ProcurementOverviewWidget;
use Filament\Pages\Dashboard as BaseDashboard;

class AuditorDashboard extends BaseDashboard
{
    use HasDashboardBreakdownModals;
    use HasDashboardDateFilter;

    protected static string $routePath = '/auditor-dashboard';

    protected static ?string $slug = 'auditor-dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = 0;

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check() && auth()->user()->hasRole('auditor');
    }

    public static function canViewNavigation(): bool
    {
        return auth()->check() && auth()->user()->hasRole('auditor');
    }

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasRole('auditor');
    }

    public function mount()
    {
        if (! auth()->check() || ! auth()->user()->hasRole('auditor')) {
            return redirect()->to(Dashboard::getUrl([], isAbsolute: false, panel: 'admin'));
        }
    }

    public function getHeaderWidgets(): array
    {
        return [
            OfficeSalesStatsWidget::class,
            GeneralAccountantStatsWidget::class,
            FinanceOverviewWidget::class,
            CreditSalesOutstandingStatsWidget::class,
            ProcurementOverviewWidget::class,
            AuditorApprovalStatsWidget::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getDateFilterAction(),
            $this->getClearDateFilterAction(),
            $this->getCreditBreakdownAction(),
            $this->getOrderBreakdownAction(),
            $this->getOfficeSalesBreakdownAction(),
            $this->getRepSalesBreakdownAction(),
            $this->getCustomerBreakdownAction(),
            $this->getCustomersAddedTodayAction(),
            $this->getProspectBreakdownAction(),
            $this->getLoyalBreakdownAction(),
        ];
    }

    public function getWidgets(): array
    {
        return [
            AuditActivityWidget::class,
            AccountantCustomersWidget::class,
            AccountantCreditSalesWidget::class,
            AccountantSalesRecordsWidget::class,
            AccountantStockLevelsWidget::class,
            AccountantStockMovementsWidget::class,
        ];
    }
}
