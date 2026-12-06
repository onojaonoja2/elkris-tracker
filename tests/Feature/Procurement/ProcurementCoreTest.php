<?php

namespace Tests\Feature\Procurement;

use App\Enums\InvoiceStatus;
use App\Enums\LandedCostAllocationMethod;
use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseRequisitionStatus;
use App\Enums\ShipmentStatus;
use App\Models\GoodsReceiptNote;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GoodsReceiptService;
use App\Services\InvoiceService;
use App\Services\LandedCostService;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseRequisitionService;
use App\Services\ShipmentService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProcurementCoreTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Supplier $supplier;

    private ProductType $productType;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->supplier = Supplier::factory()->create(['name' => 'Prime Supplier']);
        $this->warehouse = Warehouse::factory()->create();
        $this->productType = ProductType::factory()->create([
            'name' => 'Procured Product',
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);
    }

    public function test_a_purchase_requisition_can_be_submitted_and_approved(): void
    {
        $requisition = PurchaseRequisitionService::create([
            'request_date' => now()->toDateString(),
            'department' => 'Warehouse',
            'items' => [[
                'product_type_id' => $this->productType->id,
                'description' => 'Procured Product 100g',
                'grammage' => 100,
                'quantity' => 20,
                'estimated_unit_price' => 500,
            ]],
        ], $this->admin);

        $this->assertSame(PurchaseRequisitionStatus::Draft, $requisition->status);
        $this->assertSame(10000.0, (float) $requisition->total_estimated);

        PurchaseRequisitionService::submit($requisition, $this->admin);
        PurchaseRequisitionService::approve($requisition->fresh(), $this->admin);

        $this->assertSame(PurchaseRequisitionStatus::Approved, $requisition->fresh()->status);
    }

    public function test_an_approved_requisition_converts_to_a_purchase_order(): void
    {
        $requisition = $this->approvedRequisition();

        $order = PurchaseOrderService::createFromRequisition($requisition, [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
            'items' => [],
        ], $this->admin);

        $this->assertSame($requisition->id, $order->purchase_requisition_id);
        $this->assertSame('Procured Product 100g', $order->items->first()->description);
        $this->assertSame(PurchaseRequisitionStatus::Converted, $requisition->fresh()->status);
    }

    public function test_purchase_orders_follow_the_approval_and_send_workflow(): void
    {
        $order = $this->draftPurchaseOrder(10, 100);

        PurchaseOrderService::submit($order, $this->admin);
        $this->assertSame(PurchaseOrderStatus::PendingApproval, $order->fresh()->status);

        PurchaseOrderService::approve($order->fresh(), $this->admin);
        PurchaseOrderService::send($order->fresh(), $this->admin);

        $this->assertSame(PurchaseOrderStatus::Sent, $order->fresh()->status);
    }

    public function test_goods_receipt_posting_updates_inventory_batches_and_the_grni(): void
    {
        $order = $this->approvedPurchaseOrder(10, 100);
        $orderItem = $order->items->first();

        $receipt = GoodsReceiptService::create([
            'purchase_order_id' => $order->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [[
                'purchase_order_item_id' => $orderItem->id,
                'quantity_received' => 10,
                'quantity_rejected' => 0,
                'unit_cost' => 100,
                'batch_number' => 'BATCH-001',
                'expiry_date' => now()->addYear()->toDateString(),
            ]],
        ], $this->admin);

        $receipt = GoodsReceiptService::post($receipt, $this->admin);

        $this->assertTrue($receipt->isPosted());
        $this->assertSame(10, Inventory::query()->where('warehouse_id', $this->warehouse->id)->sum('quantity'));
        $this->assertDatabaseHas('stock_batches', [
            'batch_number' => 'BATCH-001',
            'quantity_received' => 10,
            'quantity_remaining' => 10,
        ]);
        $this->assertSame(PurchaseOrderStatus::Received, $order->fresh()->status);
        $this->assertSame(10.0, (float) $order->items()->first()->quantity_received);

        $entry = $receipt->journalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(1000.0, (float) $lines['1200']->debit);
        $this->assertSame(1000.0, (float) $lines['2050']->credit);
    }

    public function test_a_supplier_invoice_must_match_received_value_and_clears_grni(): void
    {
        [$order, $receipt] = $this->receivedOrder(10, 100);

        $invoice = InvoiceService::create([
            'type' => 'purchase',
            'supplier_id' => $this->supplier->id,
            'purchase_order_id' => $order->id,
            'goods_receipt_note_id' => $receipt->id,
            'supplier_invoice_number' => 'SUP-INV-001',
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Procured Product 100g',
                'quantity' => 10,
                'unit_price' => 100,
                'tax_rate' => 0,
            ]],
        ], $this->admin);

        $invoice = InvoiceService::post($invoice, $this->admin);

        $this->assertSame(InvoiceStatus::Posted, $invoice->status);
        $this->assertSame('matched', $invoice->match_status->value);

        $entry = $invoice->journalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(1000.0, (float) $lines['2050']->debit);
        $this->assertSame(1000.0, (float) $lines['2000']->credit);
    }

    public function test_an_overpriced_supplier_invoice_is_rejected_by_matching(): void
    {
        [$order, $receipt] = $this->receivedOrder(10, 100);

        $invoice = InvoiceService::create([
            'type' => 'purchase',
            'supplier_id' => $this->supplier->id,
            'purchase_order_id' => $order->id,
            'goods_receipt_note_id' => $receipt->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Overpriced goods',
                'quantity' => 10,
                'unit_price' => 200,
                'tax_rate' => 0,
            ]],
        ], $this->admin);

        $this->expectException(ValidationException::class);

        InvoiceService::post($invoice, $this->admin);
    }

    public function test_landed_costs_are_allocated_and_capitalised_into_batch_cost(): void
    {
        [$order, $receipt] = $this->receivedOrder(10, 100);

        $cost = LandedCostService::create([
            'purchase_order_id' => $order->id,
            'cost_date' => now()->toDateString(),
            'cost_type' => 'freight',
            'description' => 'Sea freight',
            'amount' => 100,
            'allocation_method' => LandedCostAllocationMethod::Value->value,
        ], $this->admin);

        $this->assertCount(1, $cost->allocations);
        $this->assertSame(100.0, (float) $cost->allocations->first()->allocated_amount);

        $cost = LandedCostService::post($cost, $this->admin);

        $this->assertSame(110.0, (float) StockBatch::query()->first()->unit_cost);
        $this->assertDatabaseHas('journal_entries', [
            'id' => $cost->journal_entry_id,
            'status' => 'posted',
        ]);
    }

    public function test_shipment_statuses_update_tracking_dates(): void
    {
        $order = $this->approvedPurchaseOrder(10, 100);

        $shipment = ShipmentService::create([
            'purchase_order_id' => $order->id,
            'supplier_id' => $this->supplier->id,
            'shipment_date' => now()->toDateString(),
        ], $this->admin);

        ShipmentService::transition($shipment, ShipmentStatus::InTransit, $this->admin);
        ShipmentService::transition($shipment->fresh(), ShipmentStatus::AtPort, $this->admin);
        ShipmentService::transition($shipment->fresh(), ShipmentStatus::Cleared, $this->admin);

        $shipment->refresh();

        $this->assertSame(ShipmentStatus::Cleared, $shipment->status);
        $this->assertNotNull($shipment->arrival_date);
        $this->assertNotNull($shipment->clearance_date);
    }

    private function approvedRequisition(): PurchaseRequisition
    {
        $requisition = PurchaseRequisitionService::create([
            'request_date' => now()->toDateString(),
            'department' => 'Warehouse',
            'items' => [[
                'product_type_id' => $this->productType->id,
                'description' => 'Procured Product 100g',
                'grammage' => 100,
                'quantity' => 10,
                'estimated_unit_price' => 100,
            ]],
        ], $this->admin);

        PurchaseRequisitionService::submit($requisition, $this->admin);
        PurchaseRequisitionService::approve($requisition->fresh(), $this->admin);

        return $requisition->fresh('items');
    }

    private function draftPurchaseOrder(int $quantity, float $price): PurchaseOrder
    {
        return PurchaseOrderService::create([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
            'items' => [[
                'product_type_id' => $this->productType->id,
                'description' => 'Procured Product 100g',
                'grammage' => 100,
                'quantity_ordered' => $quantity,
                'unit_price' => $price,
                'tax_rate' => 0,
            ]],
        ], $this->admin);
    }

    private function approvedPurchaseOrder(int $quantity, float $price): PurchaseOrder
    {
        $order = $this->draftPurchaseOrder($quantity, $price);

        PurchaseOrderService::submit($order, $this->admin);
        PurchaseOrderService::approve($order->fresh(), $this->admin);
        PurchaseOrderService::send($order->fresh(), $this->admin);

        return $order->fresh(['items']);
    }

    /**
     * @return array{0: PurchaseOrder, 1: GoodsReceiptNote}
     */
    private function receivedOrder(int $quantity, float $price): array
    {
        $order = $this->approvedPurchaseOrder($quantity, $price);

        $receipt = GoodsReceiptService::create([
            'purchase_order_id' => $order->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [[
                'purchase_order_item_id' => $order->items->first()->id,
                'quantity_received' => $quantity,
                'quantity_rejected' => 0,
                'unit_cost' => $price,
            ]],
        ], $this->admin);

        return [$order->fresh(), GoodsReceiptService::post($receipt, $this->admin)];
    }
}
