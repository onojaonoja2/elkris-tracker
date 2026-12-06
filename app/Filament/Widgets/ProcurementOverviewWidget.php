<?php

namespace App\Filament\Widgets;

use App\Enums\GoodsReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Filament\Pages\ProcurementReports;
use App\Models\GoodsReceiptNote;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

class ProcurementOverviewWidget extends BaseWidget
{
    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->isProcurementViewer() ?? false;
    }

    protected function getStats(): array
    {
        $openOrders = PurchaseOrder::query()->open();
        $openValue = (float) (clone $openOrders)->sum('total');
        $openCount = (clone $openOrders)->count();
        $pending = PurchaseOrder::query()->where('status', PurchaseOrderStatus::PendingApproval->value)->count();
        $received = GoodsReceiptNote::query()
            ->where('status', GoodsReceiptStatus::Posted->value)
            ->whereYear('received_date', now()->year)
            ->whereMonth('received_date', now()->month)
            ->count();
        $suppliers = Supplier::query()->where('is_active', true)->count();

        return [
            Stat::make('Open Purchase Orders', (string) $openCount)
                ->description('₦'.number_format($openValue, 2).' committed')
                ->icon('heroicon-o-shopping-cart')
                ->color('info')
                ->url(ProcurementReports::getUrl()),
            Stat::make('Pending PO Approvals', (string) $pending)
                ->description('Awaiting management approval')
                ->icon('heroicon-o-clock')
                ->color($pending > 0 ? 'warning' : 'success'),
            Stat::make('Goods Received This Month', (string) $received)
                ->description('Posted GRNs')
                ->icon('heroicon-o-inbox-arrow-down')
                ->color('success')
                ->url(ProcurementReports::getUrl()),
            Stat::make('Active Suppliers', (string) $suppliers)
                ->description('Approved supplier records')
                ->icon('heroicon-o-truck')
                ->color('primary'),
        ];
    }
}
