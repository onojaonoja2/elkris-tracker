<?php

namespace Tests\Feature\Inventory;

use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\StockBatch;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\RepackService;
use App\Services\StockBatchService;
use App\Services\StockTransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FifoIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->productType = ProductType::factory()->create([
            'name' => 'FIFO Input Product',
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);
    }

    public function test_warehouse_transfer_carries_batch_cost_to_the_destination(): void
    {
        $source = Warehouse::factory()->create();
        $destination = Warehouse::factory()->create();

        $this->seedStock($source, 10, 50);

        $transfer = StockTransfer::factory()->create([
            'from_warehouse_id' => $source->id,
            'to_warehouse_id' => $destination->id,
            'to_agent_id' => null,
            'status' => 'approved',
            'requested_by' => $this->admin->id,
        ]);

        $item = $transfer->items()->create([
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 4,
        ]);

        StockTransferService::dispatchByWarehouse($transfer, $this->admin->id);
        StockTransferService::receive($transfer->fresh(), [[
            'item_id' => $item->id,
            'accepted_quantity' => 4,
            'rejected_quantity' => 0,
        ]]);

        $this->assertSame(6, Inventory::query()->where('warehouse_id', $source->id)->value('quantity'));
        $this->assertSame(4, Inventory::query()->where('warehouse_id', $destination->id)->value('quantity'));
        $this->assertSame(50.0, (float) StockBatch::query()->where('warehouse_id', $destination->id)->value('unit_cost'));
        $this->assertSame(50.0, (float) $item->fresh()->unit_cost);
    }

    public function test_repack_creates_an_output_batch_with_the_input_cost(): void
    {
        $warehouse = Warehouse::factory()->create();
        $outputProduct = ProductType::factory()->create([
            'name' => 'FIFO Output Product',
            'available_grammages' => [['grammage' => 200, 'carton_quantity' => 10]],
        ]);

        $this->seedStock($warehouse, 10, 100);

        RepackService::post([
            'warehouse_id' => $warehouse->id,
            'input_product_type_id' => $this->productType->id,
            'input_grammage' => 100,
            'input_quantity' => 4,
            'output_product_type_id' => $outputProduct->id,
            'output_grammage' => 200,
            'output_quantity' => 2,
        ], $this->admin->id);

        $inputBatch = StockBatch::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('product_type_id', $this->productType->id)
            ->firstOrFail();
        $outputBatch = StockBatch::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('product_type_id', $outputProduct->id)
            ->firstOrFail();

        $this->assertSame(6.0, (float) $inputBatch->quantity_remaining);
        $this->assertSame(2.0, (float) $outputBatch->quantity_remaining);
        $this->assertSame(200.0, (float) $outputBatch->unit_cost);
    }

    private function seedStock(Warehouse $warehouse, int $quantity, float $unitCost): void
    {
        Inventory::create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => $quantity,
        ]);

        StockBatchService::receive([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'batch_number' => 'FIFO-'.uniqid(),
        ]);
    }
}
