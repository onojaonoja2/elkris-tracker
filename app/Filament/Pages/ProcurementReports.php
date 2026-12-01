<?php

namespace App\Filament\Pages;

use App\Enums\GoodsReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Models\GoodsReceiptNote;
use App\Models\LandedCost;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProcurementReports extends Page
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/procurement-reports';

    protected static ?string $slug = 'procurement-reports';

    protected static ?string $title = 'Procurement Reports';

    protected static ?string $navigationLabel = 'Procurement Reports';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 116;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
        'procurement_officer',
        'warehouse_manager',
        'supervisor',
    ];

    protected string $view = 'filament.pages.procurement-reports';

    public string $tab = 'open_orders';

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->isProcurementViewer();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check() && auth()->user()->isProcurementViewer();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['open_orders', 'grn_register', 'supplier_spend', 'landed_costs'], true)
            ? $tab
            : 'open_orders';
    }

    /**
     * @return Collection<int, PurchaseOrder>
     */
    public function openOrders(): Collection
    {
        return PurchaseOrder::query()
            ->open()
            ->with(['supplier', 'items'])
            ->orderBy('expected_delivery_date')
            ->get();
    }

    /**
     * @return Collection<int, GoodsReceiptNote>
     */
    public function grnRegister(): Collection
    {
        return GoodsReceiptNote::query()
            ->where('status', GoodsReceiptStatus::Posted->value)
            ->with(['supplier', 'purchaseOrder', 'warehouse', 'items'])
            ->orderByDesc('received_date')
            ->get();
    }

    /**
     * @return Collection<int, Supplier>
     */
    public function supplierSpend(): Collection
    {
        return Supplier::query()
            ->withSum(['purchaseOrders as spend' => fn ($query) => $query->whereNotIn('status', [
                PurchaseOrderStatus::Cancelled->value,
                PurchaseOrderStatus::Rejected->value,
            ])], 'total')
            ->withSum(['invoices as invoiced' => fn ($query) => $query->whereNot('status', 'void')], 'total')
            ->orderByDesc('spend')
            ->get();
    }

    /**
     * @return Collection<int, LandedCost>
     */
    public function landedCosts(): Collection
    {
        return LandedCost::query()
            ->with(['supplier', 'purchaseOrder', 'shipment'])
            ->orderByDesc('cost_date')
            ->get();
    }

    /**
     * @return array{open_value: float, pending_approvals: int, received_this_month: int, landed_this_month: float}
     */
    public function summary(): array
    {
        return [
            'open_value' => round((float) PurchaseOrder::query()->open()->sum('total'), 2),
            'pending_approvals' => PurchaseOrder::query()
                ->where('status', PurchaseOrderStatus::PendingApproval->value)
                ->count(),
            'received_this_month' => GoodsReceiptNote::query()
                ->where('status', GoodsReceiptStatus::Posted->value)
                ->whereYear('received_date', now()->year)
                ->whereMonth('received_date', now()->month)
                ->count(),
            'landed_this_month' => round((float) LandedCost::query()
                ->where('status', 'posted')
                ->whereYear('cost_date', now()->year)
                ->whereMonth('cost_date', now()->month)
                ->sum('amount'), 2),
        ];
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
            'grn_register' => $this->grnRows(),
            'supplier_spend' => $this->supplierRows(),
            'landed_costs' => $this->landedCostRows(),
            default => $this->orderRows(),
        };

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');

            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, 'procurement-'.$this->tab.'-'.now()->format('Ymd_His').'.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function orderRows(): array
    {
        $rows = [['PO Number', 'Supplier', 'Order Date', 'Expected', 'Total', 'Status']];

        foreach ($this->openOrders() as $order) {
            $rows[] = [
                $order->number,
                $order->supplier?->name,
                $order->order_date?->format('d/m/Y'),
                $order->expected_delivery_date?->format('d/m/Y'),
                (float) $order->total,
                $order->status->getLabel(),
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function grnRows(): array
    {
        $rows = [['GRN Number', 'PO Number', 'Supplier', 'Warehouse', 'Received Date', 'Value']];

        foreach ($this->grnRegister() as $receipt) {
            $rows[] = [
                $receipt->number,
                $receipt->purchaseOrder?->number,
                $receipt->supplier?->name,
                $receipt->warehouse?->name,
                $receipt->received_date?->format('d/m/Y'),
                $receipt->totalReceivedValue(),
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function supplierRows(): array
    {
        $rows = [['Supplier', 'PO Spend', 'Invoiced', 'Active']];

        foreach ($this->supplierSpend() as $supplier) {
            $rows[] = [
                $supplier->name,
                (float) $supplier->spend,
                (float) $supplier->invoiced,
                $supplier->is_active ? 'Yes' : 'No',
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function landedCostRows(): array
    {
        $rows = [['Number', 'PO', 'Cost Type', 'Amount', 'Method', 'Status']];

        foreach ($this->landedCosts() as $cost) {
            $rows[] = [
                $cost->number,
                $cost->purchaseOrder?->number,
                $cost->cost_type,
                (float) $cost->amount,
                $cost->allocation_method->getLabel(),
                $cost->status->getLabel(),
            ];
        }

        return $rows;
    }
}
