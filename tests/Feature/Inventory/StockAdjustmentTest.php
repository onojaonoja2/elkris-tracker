<?php

namespace Tests\Feature\Inventory;

use App\Enums\StockAdjustmentType;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\StockBatch;
use App\Models\StockBatchMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockAdjustmentService;
use App\Services\StockBatchService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $approver;

    private Warehouse $warehouse;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->requester = User::factory()->warehouseManager()->create();
        $this->approver = User::factory()->admin()->create();
        $this->warehouse = Warehouse::factory()->create();
        $this->productType = ProductType::factory()->create();
    }

    public function test_a_stock_decrease_can_be_requested_and_approved(): void
    {
        $this->seedStock(10, 100);

        $adjustment = StockAdjustmentService::create([
            'warehouse_id' => $this->warehouse->id,
            'adjustment_date' => now()->toDateString(),
            'type' => StockAdjustmentType::Decrease->value,
            'reason' => 'Damaged during audit',
            'items' => [[
                'product_type_id' => $this->productType->id,
                'grammage' => 100,
                'quantity' => 3,
                'unit_cost' => 100,
            ]],
        ], $this->requester);

        StockAdjustmentService::approve($adjustment, $this->approver);

        $inventory = Inventory::query()->firstOrFail();

        $this->assertSame(7, $inventory->quantity);
        $this->assertSame(7.0, (float) StockBatch::query()->sum('quantity_remaining'));
        $this->assertSame('approved', $adjustment->fresh()->status->value);
        $this->assertSame(2, StockBatchMovement::query()->count());
        $this->assertNotNull($adjustment->fresh()->journal_entry_id);
    }

    public function test_a_stock_increase_creates_a_batch_and_posts_a_gain(): void
    {
        $adjustment = StockAdjustmentService::create([
            'warehouse_id' => $this->warehouse->id,
            'adjustment_date' => now()->toDateString(),
            'type' => StockAdjustmentType::Increase->value,
            'reason' => 'Found stock',
            'items' => [[
                'product_type_id' => $this->productType->id,
                'grammage' => 100,
                'quantity' => 5,
                'unit_cost' => 120,
            ]],
        ], $this->requester);

        StockAdjustmentService::approve($adjustment, $this->approver);

        $this->assertSame(5, Inventory::query()->firstOrFail()->quantity);
        $this->assertSame(5.0, (float) StockBatch::query()->firstOrFail()->quantity_remaining);
        $this->assertSame('approved', $adjustment->fresh()->status->value);
    }

    public function test_the_requester_cannot_approve_their_own_adjustment(): void
    {
        $manager = User::factory()->manager()->create();

        $adjustment = StockAdjustmentService::create([
            'warehouse_id' => $this->warehouse->id,
            'adjustment_date' => now()->toDateString(),
            'type' => StockAdjustmentType::Increase->value,
            'reason' => 'Self approval test',
            'items' => [[
                'product_type_id' => $this->productType->id,
                'grammage' => 100,
                'quantity' => 1,
                'unit_cost' => 10,
            ]],
        ], $manager);

        $this->expectException(ValidationException::class);

        StockAdjustmentService::approve($adjustment, $manager);
    }

    public function test_a_decrease_cannot_exceed_available_stock(): void
    {
        $this->seedStock(2, 100);

        $adjustment = StockAdjustmentService::create([
            'warehouse_id' => $this->warehouse->id,
            'adjustment_date' => now()->toDateString(),
            'type' => StockAdjustmentType::Decrease->value,
            'reason' => 'Too much',
            'items' => [[
                'product_type_id' => $this->productType->id,
                'grammage' => 100,
                'quantity' => 5,
                'unit_cost' => 100,
            ]],
        ], $this->requester);

        $this->expectException(ValidationException::class);

        StockAdjustmentService::approve($adjustment, $this->approver);
    }

    private function seedStock(int $quantity, float $unitCost): void
    {
        Inventory::create([
            'warehouse_id' => $this->warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => $quantity,
        ]);

        StockBatchService::receive([
            'warehouse_id' => $this->warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => $quantity,
            'unit_cost' => $unitCost,
            'batch_number' => 'SEED-'.uniqid(),
        ]);
    }
}
