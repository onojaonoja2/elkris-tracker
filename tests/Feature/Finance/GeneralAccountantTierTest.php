<?php

namespace Tests\Feature\Finance;

use App\Enums\AccountingPeriodStatus;
use App\Filament\Resources\AccountingPeriods\AccountingPeriodResource;
use App\Filament\Resources\BillOfMaterials\BillOfMaterialResource;
use App\Filament\Resources\ChartOfAccounts\ChartOfAccountsResource;
use App\Filament\Resources\GoodsReceiptNotes\GoodsReceiptNoteResource;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Models\AccountingPeriod;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingPeriodService;
use App\Services\PurchaseOrderService;
use App\Services\StockAdjustmentService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GeneralAccountantTierTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private Warehouse $warehouse;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->supplier = Supplier::factory()->create();
        $this->warehouse = Warehouse::factory()->create();
        $this->productType = ProductType::factory()->create([
            'name' => 'Tier Product',
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);
    }

    public function test_accountants_can_create_finance_master_data_but_cannot_close_periods(): void
    {
        $generalAccountant = User::factory()->generalAccountant()->create();
        $accountant = User::factory()->accountant()->create();
        $auditor = User::factory()->auditor()->create();

        $this->actingAs($generalAccountant);
        $this->assertTrue(ChartOfAccountsResource::canCreate());
        $this->assertTrue(AccountingPeriodResource::canCreate());

        $this->actingAs($accountant);
        $this->assertTrue(ChartOfAccountsResource::canCreate());
        $this->assertTrue(AccountingPeriodResource::canCreate());

        $period = AccountingPeriod::create([
            'name' => 'Accountant Close Guard Period',
            'start_date' => now()->addMonths(3)->startOfMonth()->toDateString(),
            'end_date' => now()->addMonths(3)->endOfMonth()->toDateString(),
            'status' => AccountingPeriodStatus::Open,
        ]);

        try {
            AccountingPeriodService::close($period, $accountant);
            $this->fail('An Accountant should not be able to close an accounting period.');
        } catch (ValidationException) {
            $this->assertTrue($period->fresh()->isOpen());
        }

        $this->actingAs($auditor);
        $this->assertTrue(ChartOfAccountsResource::canCreate());
        $this->assertTrue(AccountingPeriodResource::canCreate());
    }

    public function test_accountant_general_accountant_and_auditor_can_approve_purchase_orders_below_threshold(): void
    {
        foreach (['accountant', 'general_accountant', 'auditor'] as $role) {
            $admin = User::factory()->admin()->create();
            $order = $this->order($admin, quantity: 5, price: 200);
            PurchaseOrderService::submit($order, $admin);

            $approver = User::factory()->state(['role' => $role])->create();
            PurchaseOrderService::approve($order->fresh(), $approver);

            $this->assertSame('approved', $order->fresh()->status->value, "Role {$role} should approve below threshold.");
        }
    }

    public function test_manager_and_accountant_cannot_approve_above_threshold_but_general_accountant_and_auditor_can(): void
    {
        foreach (['manager', 'accountant'] as $role) {
            $admin = User::factory()->admin()->create();
            $order = $this->order($admin, quantity: 6000, price: 200);
            PurchaseOrderService::submit($order, $admin);

            $approver = User::factory()->state(['role' => $role])->create();

            try {
                PurchaseOrderService::approve($order->fresh(), $approver);
                $this->fail("Role {$role} should not approve above threshold.");
            } catch (ValidationException) {
                $this->assertSame('pending_approval', $order->fresh()->status->value);
            }
        }

        foreach (['general_accountant', 'auditor'] as $role) {
            $admin = User::factory()->admin()->create();
            $order = $this->order($admin, quantity: 6000, price: 200);
            PurchaseOrderService::submit($order, $admin);

            $approver = User::factory()->state(['role' => $role])->create();
            PurchaseOrderService::approve($order->fresh(), $approver);

            $this->assertSame('approved', $order->fresh()->status->value, "Role {$role} should approve above threshold.");
        }
    }

    public function test_a_purchase_order_creator_cannot_approve_their_own_order(): void
    {
        $manager = User::factory()->manager()->create();
        $order = $this->order($manager, quantity: 5, price: 200);

        PurchaseOrderService::submit($order, $manager);

        $this->expectException(ValidationException::class);

        PurchaseOrderService::approve($order->fresh(), $manager);
    }

    public function test_auditor_can_create_all_seven_finance_and_operations_records(): void
    {
        $this->actingAs(User::factory()->auditor()->create());

        $this->assertTrue(ChartOfAccountsResource::canCreate());
        $this->assertTrue(AccountingPeriodResource::canCreate());
        $this->assertTrue(SupplierResource::canCreate());
        $this->assertTrue(PurchaseOrderResource::canCreate());
        $this->assertTrue(GoodsReceiptNoteResource::canCreate());
        $this->assertTrue(BillOfMaterialResource::canCreate());
        $this->assertTrue(StockAdjustmentResource::canCreate());
    }

    public function test_general_accountant_and_auditor_can_close_and_reopen_periods(): void
    {
        $period = AccountingPeriod::create([
            'name' => 'Tier Test Period',
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'status' => AccountingPeriodStatus::Open,
        ]);

        $generalAccountant = User::factory()->generalAccountant()->create();
        AccountingPeriodService::close($period, $generalAccountant);

        $this->assertFalse($period->fresh()->isOpen());

        $auditor = User::factory()->auditor()->create();
        AccountingPeriodService::reopen($period->fresh(), $auditor);

        $this->assertTrue($period->fresh()->isOpen());
    }

    public function test_high_value_stock_adjustments_require_a_general_accountant_or_auditor(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);

        $admin = User::factory()->admin()->create();
        $adjustment = StockAdjustmentService::create([
            'warehouse_id' => $this->warehouse->id,
            'adjustment_date' => now()->toDateString(),
            'type' => 'increase',
            'reason' => 'High-value tier test',
            'items' => [[
                'product_type_id' => $this->productType->id,
                'grammage' => 100,
                'quantity' => 1000,
                'unit_cost' => 2000,
            ]],
        ], $admin);

        $accountant = User::factory()->accountant()->create();

        try {
            StockAdjustmentService::approve($adjustment->fresh(), $accountant);
            $this->fail('An Accountant should not approve a stock adjustment above the finance threshold.');
        } catch (ValidationException) {
            $this->assertTrue($adjustment->fresh()->isPending());
        }

        $generalAccountant = User::factory()->generalAccountant()->create();
        StockAdjustmentService::approve($adjustment->fresh(), $generalAccountant);

        $this->assertFalse($adjustment->fresh()->isPending());
    }

    private function order(User $creator, float $quantity, float $price): PurchaseOrder
    {
        return PurchaseOrderService::create([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
            'items' => [[
                'product_type_id' => $this->productType->id,
                'description' => 'Tier order',
                'grammage' => 100,
                'quantity_ordered' => $quantity,
                'unit_price' => $price,
                'tax_rate' => 0,
            ]],
        ], $creator);
    }
}
