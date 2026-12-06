<?php

namespace Tests\Feature\Procurement;

use App\Filament\Resources\BillOfMaterials\BillOfMaterialResource;
use App\Filament\Resources\GoodsReceiptNotes\GoodsReceiptNoteResource;
use App\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Resources\Suppliers\Pages\ListSuppliers;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PurchaseOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ProcurementOfficerTest extends TestCase
{
    use RefreshDatabase;

    public function test_procurement_officer_lands_on_procurement_reports(): void
    {
        $this->actingAs(User::factory()->procurementOfficer()->create())
            ->get('/admin')
            ->assertRedirect('/admin/procurement-reports');
    }

    public function test_procurement_officer_can_create_suppliers_and_purchase_orders(): void
    {
        $officer = User::factory()->procurementOfficer()->create();
        $supplier = Supplier::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create([
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);

        $this->actingAs($officer);

        $this->assertTrue(SupplierResource::canCreate());
        $this->assertTrue(PurchaseOrderResource::canCreate());

        Livewire::test(CreatePurchaseOrder::class)
            ->fillForm([
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'order_date' => now()->toDateString(),
                'items' => [[
                    'product_type_id' => $productType->id,
                    'description' => 'Officer PO item',
                    'grammage' => 100,
                    'quantity_ordered' => 5,
                    'unit_price' => 200,
                    'tax_rate' => 0,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('purchase_orders', [
            'supplier_id' => $supplier->id,
            'status' => 'draft',
            'created_by' => $officer->id,
        ]);
    }

    public function test_procurement_officer_can_submit_but_not_approve_purchase_orders(): void
    {
        $officer = User::factory()->procurementOfficer()->create();
        $order = $this->draftOrder($officer);

        PurchaseOrderService::submit($order, $officer);

        $this->assertSame('pending_approval', $order->fresh()->status->value);

        $this->expectException(ValidationException::class);

        PurchaseOrderService::approve($order->fresh(), $officer);
    }

    public function test_procurement_officer_cannot_create_goods_receipts_or_bills_of_materials(): void
    {
        $this->actingAs(User::factory()->procurementOfficer()->create());

        $this->assertFalse(GoodsReceiptNoteResource::canCreate());
        $this->assertFalse(BillOfMaterialResource::canCreate());
        $this->assertTrue(GoodsReceiptNoteResource::canViewAny());
    }

    public function test_create_buttons_follow_the_procurement_permissions(): void
    {
        $this->actingAs(User::factory()->procurementOfficer()->create());
        Livewire::test(ListSuppliers::class)->assertActionVisible('create');
        Livewire::test(ListPurchaseOrders::class)->assertActionVisible('create');

        $this->actingAs(User::factory()->warehouseManager()->create());
        Livewire::test(ListSuppliers::class)->assertActionHidden('create');
        Livewire::test(ListPurchaseOrders::class)->assertActionHidden('create');
    }

    private function draftOrder(User $creator): PurchaseOrder
    {
        $supplier = Supplier::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create([
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);

        return PurchaseOrderService::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'order_date' => now()->toDateString(),
            'items' => [[
                'product_type_id' => $productType->id,
                'description' => 'Officer order',
                'grammage' => 100,
                'quantity_ordered' => 5,
                'unit_price' => 200,
                'tax_rate' => 0,
            ]],
        ], $creator);
    }
}
