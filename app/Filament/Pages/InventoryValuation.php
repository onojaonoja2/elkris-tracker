<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Models\ProductType;
use App\Models\Warehouse;
use App\Services\InventoryValuationService;
use App\Services\StockBatchService;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

class InventoryValuation extends Page
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/inventory-valuation';

    protected static ?string $slug = 'inventory-valuation';

    protected static ?string $title = 'Inventory Valuation';

    protected static ?string $navigationLabel = 'Inventory Valuation';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 122;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
        'warehouse_manager',
        'supervisor',
        'production_management',
    ];

    protected string $view = 'filament.pages.inventory-valuation';

    public string $tab = 'valuation';

    public $warehouseId = null;

    public $productTypeId = null;

    public $grammage = null;

    public $pickQuantity = 0;

    /** @var array<int, array<string, mixed>> */
    public array $pickResults = [];

    public ?string $pickMessage = null;

    public static function canAccess(): bool
    {
        return auth()->check() && (
            auth()->user()->isProcurementViewer()
            || auth()->user()->isFinanceViewer()
            || auth()->user()->hasRole('production_management')
        );
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['valuation', 'reconciliation', 'expired', 'fefo'], true) ? $tab : 'valuation';
    }

    /**
     * @return array<string, float|int>
     */
    public function summary(): array
    {
        return InventoryValuationService::summary($this->warehouseId);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function byWarehouse(): Collection
    {
        return InventoryValuationService::byWarehouse($this->warehouseId);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function byProduct(): Collection
    {
        return InventoryValuationService::byProduct($this->warehouseId);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function reconciliation(): Collection
    {
        return InventoryValuationService::reconciliation($this->warehouseId);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function expired(): Collection
    {
        return InventoryValuationService::expiredBatches();
    }

    /**
     * @return array<int, string>
     */
    public function warehouses(): array
    {
        return Warehouse::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    public function productTypes(): array
    {
        return ProductType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    public function runFefoPick(): void
    {
        $this->pickResults = [];
        $this->pickMessage = null;

        if (! $this->warehouseId || ! $this->productTypeId || ! $this->grammage || $this->pickQuantity <= 0) {
            $this->pickMessage = 'Select a warehouse, product, grammage and quantity.';

            return;
        }

        $results = StockBatchService::pickFefo(
            $this->warehouseId,
            $this->productTypeId,
            $this->grammage,
            $this->pickQuantity,
        );

        $allocated = $results->sum('quantity');

        $this->pickResults = $results->map(fn (array $row): array => [
            'batch_number' => $row['stock_batch']->batch_number,
            'expiry_date' => $row['stock_batch']->expiry_date?->format('d/m/Y'),
            'quantity' => $row['quantity'],
            'unit_cost' => $row['unit_cost'],
            'total_cost' => $row['total_cost'],
        ])->all();

        $this->pickMessage = $allocated >= $this->pickQuantity
            ? 'FEFO allocation ready.'
            : 'Only '.$allocated.' units are available in tracked batches.';

        if ($this->pickResults === []) {
            $this->pickMessage = 'No tracked batches are available for this product.';
        }
    }
}
