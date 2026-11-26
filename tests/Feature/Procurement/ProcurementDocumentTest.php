<?php

namespace Tests\Feature\Procurement;

use App\Models\ProductType;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FinanceDocumentExporter;
use App\Services\GoodsReceiptService;
use App\Services\PurchaseOrderService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class ProcurementDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_order_and_grn_pdfs_download(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        $admin = User::factory()->admin()->create();
        $supplier = Supplier::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create([
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);

        $order = PurchaseOrderService::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'order_date' => now()->toDateString(),
            'items' => [[
                'product_type_id' => $productType->id,
                'description' => 'Document item',
                'grammage' => 100,
                'quantity_ordered' => 5,
                'unit_price' => 200,
                'tax_rate' => 0,
            ]],
        ], $admin);

        PurchaseOrderService::submit($order, $admin);
        PurchaseOrderService::approve($order->fresh(), $admin);

        $orderPdf = FinanceDocumentExporter::purchaseOrder($order->fresh(['items']));
        $this->assertSame(200, $orderPdf->getStatusCode());
        $this->assertStringStartsWith('%PDF', $this->streamedContent($orderPdf));

        $receipt = GoodsReceiptService::create([
            'purchase_order_id' => $order->id,
            'warehouse_id' => $warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [[
                'purchase_order_item_id' => $order->items->first()->id,
                'quantity_received' => 5,
                'quantity_rejected' => 0,
                'unit_cost' => 200,
            ]],
        ], $admin);

        $receiptPdf = FinanceDocumentExporter::goodsReceiptNote($receipt);
        $this->assertSame(200, $receiptPdf->getStatusCode());
        $this->assertStringStartsWith('%PDF', $this->streamedContent($receiptPdf));
    }

    private function streamedContent(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        return is_string($content) ? $content : '';
    }
}
