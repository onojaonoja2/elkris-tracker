<?php

namespace App\Filament\Widgets;

use App\Enums\PayrollRunStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseRequisitionStatus;
use App\Enums\StockAdjustmentStatus;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Resources\PurchaseRequisitions\PurchaseRequisitionResource;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Models\PayrollRun;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\StockAdjustment;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

class AuditorApprovalStatsWidget extends BaseWidget
{
    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->hasRole('auditor') ?? false;
    }

    protected function getStats(): array
    {
        $pendingRequisitions = PurchaseRequisition::query()
            ->where('status', PurchaseRequisitionStatus::Submitted->value)
            ->count();

        $pendingPurchaseOrders = PurchaseOrder::query()
            ->where('status', PurchaseOrderStatus::PendingApproval->value)
            ->count();

        $pendingAdjustments = StockAdjustment::query()
            ->where('status', StockAdjustmentStatus::Pending->value)
            ->count();

        $calculatedPayrolls = PayrollRun::query()
            ->where('status', PayrollRunStatus::Calculated->value)
            ->count();

        return [
            Stat::make('Requisitions Awaiting Approval', (string) $pendingRequisitions)
                ->description('Submitted purchase requisitions')
                ->icon('heroicon-o-clipboard-document-check')
                ->color($pendingRequisitions > 0 ? 'warning' : 'success')
                ->url(PurchaseRequisitionResource::getUrl('index')),
            Stat::make('Purchase Orders Awaiting Approval', (string) $pendingPurchaseOrders)
                ->description('Pending supplier commitments')
                ->icon('heroicon-o-shopping-cart')
                ->color($pendingPurchaseOrders > 0 ? 'warning' : 'success')
                ->url(PurchaseOrderResource::getUrl('index')),
            Stat::make('Stock Adjustments Pending', (string) $pendingAdjustments)
                ->description('Awaiting finance approval')
                ->icon('heroicon-o-adjustments-horizontal')
                ->color($pendingAdjustments > 0 ? 'warning' : 'success')
                ->url(StockAdjustmentResource::getUrl('index')),
            Stat::make('Payroll Runs Calculated', (string) $calculatedPayrolls)
                ->description('Awaiting approval and payment')
                ->icon('heroicon-o-banknotes')
                ->color($calculatedPayrolls > 0 ? 'info' : 'success')
                ->url(PayrollRunResource::getUrl('index')),
        ];
    }
}
