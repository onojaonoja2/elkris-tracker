<?php

namespace Tests\Feature\Csr;

use App\Enums\DamageSource;
use App\Models\AgentStock;
use App\Models\DamagedStockReturn;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseReturn;
use App\Services\CsrReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CsrReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reconciles_issued_sold_and_returned_stock_per_csr(): void
    {
        $csr = User::factory()->communitySalesRepresentative()->create();
        $otherCsr = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create();

        $received = StockTransfer::factory()->create([
            'to_agent_id' => $csr->id,
            'status' => 'received',
            'source_type' => 'agent_request',
        ]);

        StockTransferItem::factory()->create([
            'stock_transfer_id' => $received->id,
            'product_type_id' => $productType->id,
            'quantity' => 100,
            'rejected_quantity' => 5,
        ]);

        $inTransit = StockTransfer::factory()->create([
            'to_agent_id' => $csr->id,
            'status' => 'dispatched',
            'source_type' => 'agent_request',
        ]);

        StockTransferItem::factory()->create([
            'stock_transfer_id' => $inTransit->id,
            'product_type_id' => $productType->id,
            'quantity' => 20,
            'rejected_quantity' => 0,
        ]);

        SalesRecord::factory()->create([
            'agent_id' => $csr->id,
            'status' => 'approved',
            'stock_source' => 'held',
            'stock_deducted_at' => now(),
            'products' => [[
                'product_name' => $productType->name,
                'grammage' => 100,
                'quantity' => 30,
            ]],
        ]);

        SalesRecord::factory()->create([
            'agent_id' => $csr->id,
            'status' => 'approved',
            'stock_source' => 'warehouse',
            'stock_deducted_at' => now(),
            'products' => [[
                'product_name' => $productType->name,
                'grammage' => 100,
                'quantity' => 50,
            ]],
        ]);

        WarehouseReturn::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'quantity' => 10,
            'status' => 'approved',
        ]);

        DamagedStockReturn::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'quantity' => 5,
            'status' => 'approved',
            'source' => DamageSource::AgentReturn->value,
        ]);

        $collected = StockTransfer::factory()->create([
            'from_agent_id' => $csr->id,
            'to_warehouse_id' => Warehouse::factory(),
            'status' => 'received',
            'source_type' => 'agent_collection',
        ]);

        StockTransferItem::factory()->create([
            'stock_transfer_id' => $collected->id,
            'product_type_id' => $productType->id,
            'quantity' => 7,
            'rejected_quantity' => 0,
        ]);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 38,
        ]);

        $rows = CsrReconciliationService::summaryMap();

        $this->assertArrayHasKey($csr->id, $rows);
        $this->assertArrayHasKey($otherCsr->id, $rows);

        $row = $rows[$csr->id];

        $this->assertSame(95.0, $row['issued']);
        $this->assertSame(20.0, $row['in_transit']);
        $this->assertSame(30.0, $row['sold']);
        $this->assertSame(22.0, $row['returned']);
        $this->assertSame(43.0, $row['expected']);
        $this->assertSame(38.0, $row['actual']);
        $this->assertSame(-5.0, $row['variance']);

        $otherRow = $rows[$otherCsr->id];

        $this->assertSame(0.0, $otherRow['issued']);
        $this->assertSame(0.0, $otherRow['actual']);
        $this->assertSame(0.0, $otherRow['variance']);
    }

    public function test_export_rows_include_all_reconciliation_columns(): void
    {
        $csr = User::factory()->communitySalesRepresentative()->create();
        AgentStock::factory()->create(['user_id' => $csr->id, 'quantity' => 12]);

        $rows = CsrReconciliationService::toExportRows(CsrReconciliationService::summaryMap());

        $this->assertCount(1, $rows);
        $this->assertSame($csr->name, $rows->first()[0]);
        $this->assertSame(12.0, $rows->first()[7]);
    }
}
