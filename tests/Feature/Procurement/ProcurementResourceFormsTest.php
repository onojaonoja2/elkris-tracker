<?php

namespace Tests\Feature\Procurement;

use App\Enums\LandedCostAllocationMethod;
use App\Enums\ShipmentStatus;
use App\Filament\Resources\GoodsReceiptNotes\Pages\CreateGoodsReceiptNote;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\LandedCosts\Pages\CreateLandedCost;
use App\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseRequisitions\Pages\CreatePurchaseRequisition;
use App\Filament\Resources\Shipments\Pages\CreateShipment;
use App\Filament\Resources\Suppliers\Pages\CreateSupplier;
use App\Models\GoodsReceiptNote;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\Region;
use App\Models\State;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceiptService;
use App\Services\PurchaseOrderService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProcurementResourceFormsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Supplier $supplier;

    private Warehouse $warehouse;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->supplier = Supplier::factory()->create();
        $this->warehouse = Warehouse::factory()->create();
        $this->productType = ProductType::factory()->create([
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);
        $this->actingAs($this->admin);
    }

    public function test_a_supplier_can_be_created_through_the_form(): void
    {
        Livewire::test(CreateSupplier::class)
            ->fillForm([
                'name' => 'Form Supplier',
                'contact_person' => 'Jane Doe',
                'phone' => '08012345678',
                'payment_terms_days' => 45,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('suppliers', [
            'name' => 'Form Supplier',
            'payment_terms_days' => 45,
        ]);
    }

    public function test_a_supplier_phone_number_must_be_exactly_eleven_digits(): void
    {
        Livewire::test(CreateSupplier::class)
            ->fillForm([
                'name' => 'Invalid Phone Supplier',
                'phone' => '0801234567',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['phone']);

        $this->assertDatabaseMissing('suppliers', [
            'name' => 'Invalid Phone Supplier',
        ]);
    }

    public function test_a_supplier_can_be_linked_to_a_state(): void
    {
        $region = Region::create(['name' => 'South West', 'code' => 'SW']);
        $state = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
        ]);

        Livewire::test(CreateSupplier::class)
            ->fillForm([
                'name' => 'State Supplier',
                'phone' => '08012345678',
                'state_id' => $state->id,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('suppliers', [
            'name' => 'State Supplier',
            'state_id' => $state->id,
            'state' => 'Lagos',
        ]);
    }

    public function test_a_purchase_requisition_can_be_created_through_the_form(): void
    {
        Livewire::test(CreatePurchaseRequisition::class)
            ->fillForm([
                'request_date' => now()->toDateString(),
                'department' => 'Warehouse',
                'items' => [[
                    'product_type_id' => $this->productType->id,
                    'description' => 'Form item',
                    'grammage' => 100,
                    'quantity' => 5,
                    'estimated_unit_price' => 200,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('purchase_requisitions', [
            'department' => 'Warehouse',
            'status' => 'draft',
            'total_estimated' => 1000,
        ]);
    }

    public function test_a_purchase_order_can_be_created_through_the_form(): void
    {
        Livewire::test(CreatePurchaseOrder::class)
            ->fillForm([
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->warehouse->id,
                'order_date' => now()->toDateString(),
                'items' => [[
                    'product_type_id' => $this->productType->id,
                    'description' => 'Form PO item',
                    'grammage' => 100,
                    'quantity_ordered' => 5,
                    'unit_price' => 200,
                    'tax_rate' => 0,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('purchase_orders', [
            'supplier_id' => $this->supplier->id,
            'status' => 'draft',
            'total' => 1000,
        ]);
    }

    public function test_a_goods_receipt_note_can_be_created_through_the_form(): void
    {
        $order = $this->approvedOrder();

        Livewire::test(CreateGoodsReceiptNote::class)
            ->fillForm([
                'purchase_order_id' => $order->id,
                'warehouse_id' => $this->warehouse->id,
                'received_date' => now()->toDateString(),
                'items' => [[
                    'purchase_order_item_id' => $order->items->first()->id,
                    'product_type_id' => $this->productType->id,
                    'description' => 'Form receipt',
                    'grammage' => 100,
                    'quantity_received' => 5,
                    'quantity_rejected' => 0,
                    'unit_cost' => 200,
                    'batch_status' => 'available',
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('goods_receipt_notes', [
            'purchase_order_id' => $order->id,
            'status' => 'draft',
        ]);
    }

    public function test_a_shipment_can_be_created_through_the_form(): void
    {
        $order = $this->approvedOrder();

        Livewire::test(CreateShipment::class)
            ->fillForm([
                'purchase_order_id' => $order->id,
                'supplier_id' => $this->supplier->id,
                'status' => ShipmentStatus::Planned->value,
                'shipment_date' => now()->toDateString(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('shipments', [
            'purchase_order_id' => $order->id,
            'supplier_id' => $this->supplier->id,
            'status' => 'planned',
        ]);
    }

    public function test_a_supplier_invoice_can_be_created_through_the_form(): void
    {
        Livewire::test(CreateInvoice::class)
            ->fillForm([
                'type' => 'purchase',
                'supplier_id' => $this->supplier->id,
                'supplier_invoice_number' => 'SUP-FORM-001',
                'invoice_date' => now()->toDateString(),
                'lines' => [[
                    'description' => 'Supplier invoice line',
                    'quantity' => 2,
                    'unit_price' => 150,
                    'discount' => 0,
                    'tax_rate' => 0,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('invoices', [
            'type' => 'purchase',
            'supplier_id' => $this->supplier->id,
            'supplier_invoice_number' => 'SUP-FORM-001',
            'status' => 'posted',
            'total' => 300,
        ]);
    }

    public function test_a_landed_cost_can_be_created_through_the_form(): void
    {
        [$order] = $this->receivedOrder();

        Livewire::test(CreateLandedCost::class)
            ->fillForm([
                'purchase_order_id' => $order->id,
                'supplier_id' => $this->supplier->id,
                'cost_date' => now()->toDateString(),
                'cost_type' => 'freight',
                'description' => 'Form freight',
                'amount' => 50,
                'allocation_method' => LandedCostAllocationMethod::Value->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('landed_costs', [
            'purchase_order_id' => $order->id,
            'description' => 'Form freight',
            'amount' => 50,
            'status' => 'draft',
        ]);
    }

    private function approvedOrder(): PurchaseOrder
    {
        $order = PurchaseOrderService::create([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
            'items' => [[
                'product_type_id' => $this->productType->id,
                'description' => 'Order item',
                'grammage' => 100,
                'quantity_ordered' => 5,
                'unit_price' => 200,
                'tax_rate' => 0,
            ]],
        ], $this->admin);

        PurchaseOrderService::submit($order, $this->admin);
        PurchaseOrderService::approve($order->fresh(), $this->admin);

        return $order->fresh(['items']);
    }

    /**
     * @return array{0: PurchaseOrder, 1: GoodsReceiptNote}
     */
    private function receivedOrder(): array
    {
        $order = $this->approvedOrder();

        $receipt = GoodsReceiptService::create([
            'purchase_order_id' => $order->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [[
                'purchase_order_item_id' => $order->items->first()->id,
                'quantity_received' => 5,
                'quantity_rejected' => 0,
                'unit_cost' => 200,
            ]],
        ], $this->admin);

        return [$order->fresh(), GoodsReceiptService::post($receipt, $this->admin)];
    }
}
