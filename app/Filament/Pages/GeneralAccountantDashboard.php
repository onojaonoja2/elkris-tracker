<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasDashboardBreakdownModals;
use App\Filament\Pages\Concerns\HasDashboardDateFilter;
use App\Filament\Widgets\AccountantCreditSalesWidget;
use App\Filament\Widgets\AccountantCsrOverviewWidget;
use App\Filament\Widgets\AccountantDamagedReturnsWidget;
use App\Filament\Widgets\AccountantRepSalesWidget;
use App\Filament\Widgets\AccountantSalesRecordsWidget;
use App\Filament\Widgets\AccountantStockCountApprovalWidget;
use App\Filament\Widgets\AccountantStockLevelsWidget;
use App\Filament\Widgets\AccountantStockMovementsWidget;
use App\Filament\Widgets\AccountantStockReceiveRequestsWidget;
use App\Filament\Widgets\CreditSalesOutstandingStatsWidget;
use App\Filament\Widgets\DamagedReturnsBreakdownWidget;
use App\Filament\Widgets\FinanceOverviewWidget;
use App\Filament\Widgets\GeneralAccountantStatsWidget;
use App\Filament\Widgets\ManagerConversionWidget;
use App\Filament\Widgets\ManagerCreditSalesWidget;
use App\Filament\Widgets\ManagerCustomersWidget;
use App\Filament\Widgets\ManagerPortfolioPerAgentWidget;
use App\Filament\Widgets\ManagerStockLevelsOverviewWidget;
use App\Filament\Widgets\OfficeSalesStatsWidget;
use App\Filament\Widgets\OrderStatsWidget;
use App\Filament\Widgets\ProductionActivityWidget;
use App\Filament\Widgets\ProductionOutgoingTransfersWidget;
use App\Filament\Widgets\ProductionRawMaterialsWidget;
use App\Filament\Widgets\ProductionRunsWidget;
use App\Filament\Widgets\ProductionStoreStockWidget;
use Filament\Pages\Dashboard as BaseDashboard;

class GeneralAccountantDashboard extends BaseDashboard
{
    use HasDashboardBreakdownModals;
    use HasDashboardDateFilter;

    protected static string $routePath = '/general-accountant-dashboard';

    protected static ?string $slug = 'general-accountant-dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = 1;

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check() && auth()->user()->isFinanceViewer();
    }

    public static function canViewNavigation(): bool
    {
        return auth()->check() && auth()->user()->isFinanceViewer();
    }

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->isFinanceViewer();
    }

    public static function getNavigationLabel(): string
    {
        return auth()->user()?->hasRole('general_accountant') ? 'Dashboard' : 'General Accountant Dashboard';
    }

    public function mount()
    {
        if (! auth()->check() || ! auth()->user()->isFinanceViewer()) {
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
            OrderStatsWidget::class,
            ProductionActivityWidget::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getDateFilterAction(),
            $this->getClearDateFilterAction(),
            $this->getCreditBreakdownAction(),
            $this->getOrderBreakdownAction(),
            $this->getCsrOrderBreakdownAction(),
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
            ManagerCustomersWidget::class,
            ManagerPortfolioPerAgentWidget::class,
            ManagerConversionWidget::class,
            AccountantStockReceiveRequestsWidget::class,
            AccountantStockCountApprovalWidget::class,
            AccountantDamagedReturnsWidget::class,
            DamagedReturnsBreakdownWidget::class,
            AccountantCreditSalesWidget::class,
            ManagerCreditSalesWidget::class,
            AccountantSalesRecordsWidget::class,
            AccountantCsrOverviewWidget::class,
            AccountantRepSalesWidget::class,
            ManagerStockLevelsOverviewWidget::class,
            AccountantStockLevelsWidget::class,
            AccountantStockMovementsWidget::class,
            ProductionRunsWidget::class,
            ProductionRawMaterialsWidget::class,
            ProductionStoreStockWidget::class,
            ProductionOutgoingTransfersWidget::class,
        ];
    }
}
