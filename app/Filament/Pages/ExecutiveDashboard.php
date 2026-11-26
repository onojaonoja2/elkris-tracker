<?php

namespace App\Filament\Pages;

use App\Enums\ReportFormat;
use App\Enums\ReportType;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\ReportSubscriptions\ReportSubscriptionResource;
use App\Models\Account;
use App\Models\DeliveryRun;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\ProductionRun;
use App\Models\PurchaseOrder;
use App\Models\SalesRecord;
use App\Services\AccountingService;
use App\Services\CommercialActivityService;
use App\Services\InventoryValuationService;
use App\Services\ReportExportService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OwenIt\Auditing\Models\Audit;

class ExecutiveDashboard extends Page
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/executive-dashboard';

    protected static ?string $slug = 'executive-dashboard';

    protected static ?string $title = 'Executive Dashboard';

    protected static ?string $navigationLabel = 'Executive Dashboard';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?int $navigationSort = -2;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
    ];

    protected string $view = 'filament.pages.executive-dashboard';

    public string $tab = 'overview';

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole(['admin', 'general_manager', 'manager']);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        $this->from = now()->startOfMonth()->toDateString();
        $this->to = now()->toDateString();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['overview', 'sales', 'orders', 'finance', 'procurement', 'inventory', 'logistics', 'production'], true)
            ? $tab
            : 'overview';
    }

    /**
     * @return array{from: Carbon, to: Carbon}
     */
    private function period(): array
    {
        try {
            $from = Carbon::parse($this->from ?: now()->startOfMonth());
            $to = Carbon::parse($this->to ?: now());
        } catch (\Throwable) {
            $from = now()->startOfMonth();
            $to = now();
        }

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * @return array<string, float|int>
     */
    public function summary(): array
    {
        $period = $this->period();

        $salesRevenue = (float) SalesRecord::query()
            ->whereBetween('created_at', [$period['from'], $period['to']])
            ->where('status', '!=', 'rejected')
            ->sum('total_value');

        $profit = AccountingService::profitAndLoss($period['from'], $period['to']);

        $cash = Account::query()->where('is_cash', true)->get()
            ->sum(fn (Account $account): float => AccountingService::accountBalance($account, $period['to']));

        $receivables = (float) Invoice::query()->sales()->open()->sum('balance');
        $payables = (float) Invoice::query()->purchase()->open()->sum('balance');
        $inventory = InventoryValuationService::summary();
        $openOrders = PurchaseOrder::query()->open();

        $productionVariance = (float) ProductionRun::query()
            ->whereBetween('production_date', [$period['from']->toDateString(), $period['to']->toDateString()])
            ->sum('variance');

        return [
            'sales_revenue' => round($salesRevenue, 2),
            'net_profit' => round((float) $profit['net_profit'], 2),
            'cash' => round($cash, 2),
            'receivables' => round($receivables, 2),
            'payables' => round($payables, 2),
            'inventory_value' => round((float) $inventory['value'], 2),
            'open_order_count' => (clone $openOrders)->count(),
            'open_order_value' => round((float) (clone $openOrders)->sum('total'), 2),
            'production_variance' => round($productionVariance, 2),
        ];
    }

    /**
     * @return Collection<int, SalesRecord>
     */
    public function sales(): Collection
    {
        $period = $this->period();

        return SalesRecord::query()
            ->whereBetween('created_at', [$period['from'], $period['to']])
            ->where('status', '!=', 'rejected')
            ->with(['agent', 'customer'])
            ->latest()
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, Order>
     */
    public function orders(): Collection
    {
        $period = $this->period();

        return Order::query()
            ->whereBetween('created_at', [$period['from'], $period['to']])
            ->with('customer')
            ->latest()
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, Invoice>
     */
    public function financeInvoices(): Collection
    {
        return Invoice::query()
            ->with(['customer', 'supplier'])
            ->latest('invoice_date')
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, PurchaseOrder>
     */
    public function purchaseOrders(): Collection
    {
        return PurchaseOrder::query()
            ->open()
            ->with('supplier')
            ->orderBy('expected_delivery_date')
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function inventoryRows(): Collection
    {
        return InventoryValuationService::byProduct();
    }

    /**
     * @return Collection<int, DeliveryRun>
     */
    public function deliveryRuns(): Collection
    {
        return DeliveryRun::query()
            ->with(['driver', 'vehicle', 'stops'])
            ->latest('run_date')
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, ProductionRun>
     */
    public function productionRuns(): Collection
    {
        return ProductionRun::query()
            ->with('billOfMaterial')
            ->latest('production_date')
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, Audit>
     */
    public function recentActivity(): Collection
    {
        return CommercialActivityService::query()
            ->with('user')
            ->latest('id')
            ->limit(20)
            ->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export Current View')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('info')
                ->visible(fn (): bool => $this->reportTypeForTab() !== null)
                ->form([
                    Select::make('format')
                        ->label('Format')
                        ->options(ReportFormat::class)
                        ->default(ReportFormat::Xlsx->value)
                        ->required(),
                ])
                ->action(function (array $data) {
                    $type = $this->reportTypeForTab();

                    if (! $type) {
                        return null;
                    }

                    $period = $this->period();
                    $format = $data['format'] instanceof ReportFormat
                        ? $data['format']
                        : ReportFormat::from($data['format']);

                    return ReportExportService::download($type, $period['from'], $period['to'], $format);
                }),
            Action::make('subscribe')
                ->label('Schedule a Report')
                ->icon('heroicon-o-envelope')
                ->color('gray')
                ->url(fn (): string => ReportSubscriptionResource::getUrl('create')),
        ];
    }

    private function reportTypeForTab(): ?ReportType
    {
        return match ($this->tab) {
            'sales' => ReportType::SalesSummary,
            'finance' => ReportType::TrialBalance,
            'procurement' => ReportType::OpenPurchaseOrders,
            'inventory' => ReportType::InventoryValuation,
            'logistics' => ReportType::DeliveryPerformance,
            'production' => ReportType::ProductionVariance,
            default => null,
        };
    }
}
