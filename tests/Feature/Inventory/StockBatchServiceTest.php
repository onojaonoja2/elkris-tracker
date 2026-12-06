<?php

namespace Tests\Feature\Inventory;

use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\StockBatch;
use App\Models\Warehouse;
use App\Services\StockBatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockBatchServiceTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::factory()->create();
        $this->productType = ProductType::factory()->create([
            'name' => 'Batch Product',
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);
    }

    public function test_fifo_consumes_the_oldest_manufactured_batch_first(): void
    {
        $this->batch('BATCH-OLD', 5, 10, now()->subYear()->toDateString(), now()->addYear()->toDateString());
        $this->batch('BATCH-MID', 5, 12, now()->subMonths(11)->toDateString(), now()->addMonths(6)->toDateString());

        $result = StockBatchService::consume(
            $this->warehouse->id,
            $this->productType->id,
            100,
            7,
            'Test FIFO',
            null,
            null,
            null,
            false,
        );

        $this->assertSame(7.0, $result['quantity']);
        $this->assertSame(74.0, $result['cost']);
        $this->assertSame(3.0, (float) StockBatch::where('batch_number', 'BATCH-MID')->value('quantity_remaining'));
        $this->assertSame(0.0, (float) StockBatch::where('batch_number', 'BATCH-OLD')->value('quantity_remaining'));
    }

    public function test_fefo_consumes_the_earliest_expiring_batch_first(): void
    {
        $this->batch('BATCH-LATE', 5, 10, now()->subYear()->toDateString(), now()->addYears(2)->toDateString());
        $this->batch('BATCH-EARLY', 5, 12, now()->subMonths(11)->toDateString(), now()->addMonths(6)->toDateString());

        $result = StockBatchService::consume(
            $this->warehouse->id,
            $this->productType->id,
            100,
            7,
            'Test FEFO',
            null,
            null,
            null,
            true,
        );

        $this->assertSame(80.0, $result['cost']);
        $this->assertSame(0.0, (float) StockBatch::where('batch_number', 'BATCH-EARLY')->value('quantity_remaining'));
        $this->assertSame(3.0, (float) StockBatch::where('batch_number', 'BATCH-LATE')->value('quantity_remaining'));
    }

    public function test_valuation_and_reconciliation_report_batch_value_and_unbatched_stock(): void
    {
        $this->batch('BATCH-A', 10, 100);

        Inventory::create([
            'warehouse_id' => $this->warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 15,
        ]);

        $valuation = StockBatchService::valuation($this->warehouse->id);
        $reconciliation = StockBatchService::reconciliation($this->warehouse->id);

        $this->assertSame(10.0, $valuation['quantity']);
        $this->assertSame(1000.0, $valuation['value']);
        $this->assertCount(1, $reconciliation);
        $this->assertSame(5.0, $reconciliation->first()['variance']);
    }

    public function test_fefo_picking_returns_an_allocation_without_moving_stock(): void
    {
        $this->batch('BATCH-EARLY', 3, 10, now()->subYear()->toDateString(), now()->addMonth()->toDateString());
        $this->batch('BATCH-LATE', 5, 10, now()->subMonths(11)->toDateString(), now()->addMonths(6)->toDateString());

        $picks = StockBatchService::pickFefo($this->warehouse->id, $this->productType->id, 100, 6);

        $this->assertCount(2, $picks);
        $this->assertSame(3.0, $picks[0]['quantity']);
        $this->assertSame(3.0, $picks[1]['quantity']);
        $this->assertSame(8.0, (float) StockBatch::sum('quantity_remaining'));
    }

    private function batch(string $number, float $quantity, float $cost, ?string $manufactured = null, ?string $expiry = null): StockBatch
    {
        return StockBatchService::receive([
            'warehouse_id' => $this->warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => $quantity,
            'unit_cost' => $cost,
            'batch_number' => $number,
            'manufacturing_date' => $manufactured,
            'expiry_date' => $expiry,
        ], null, null, null);
    }
}
