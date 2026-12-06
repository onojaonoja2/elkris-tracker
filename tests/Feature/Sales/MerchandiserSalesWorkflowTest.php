<?php

namespace Tests\Feature\Sales;

use App\Models\DamagedStockReturn;
use App\Models\Distributor;
use App\Models\DistributorInventory;
use App\Models\ProductType;
use App\Models\Region;
use App\Models\SalesRecord;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\StockCount;
use App\Models\User;
use App\Services\DistributorInventoryService;
use App\Services\SalesRecordService;
use App\Services\StockCountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MerchandiserSalesWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private State $lagos;

    private Distributor $distributor;

    private User $merchandiser;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        $south = SalesRegion::query()->where('code', 'SOUTH')->firstOrFail();
        $region = Region::create(['name' => 'Test Region', 'code' => 'TR']);

        $this->lagos = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
            'sales_region_id' => $south->id,
        ]);

        $this->distributor = Distributor::factory()->create(['state_id' => $this->lagos->id]);
        $this->merchandiser = User::factory()->merchandiser()->create([
            'state_id' => $this->lagos->id,
            'distributor_id' => $this->distributor->id,
        ]);

        $this->productType = ProductType::factory()->create(['name' => 'Merch Product']);

        DistributorInventory::create([
            'distributor_id' => $this->distributor->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);
    }

    public function test_distributor_stock_count_approval_creates_inventory(): void
    {
        $count = StockCount::create([
            'user_id' => User::factory()->supervisor()->create()->id,
            'distributor_id' => $this->distributor->id,
            'status' => 'pending',
        ]);

        $count->items()->create([
            'product_type_id' => $this->productType->id,
            'product_name' => $this->productType->name,
            'grammage' => 200,
            'quantity' => 5,
        ]);

        StockCountService::finalApprove($count, User::factory()->accountant()->create()->id);

        $this->assertDatabaseHas('distributor_inventories', [
            'distributor_id' => $this->distributor->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 200,
            'quantity' => 5,
        ]);
    }

    public function test_merchandiser_sale_deducts_distributor_inventory(): void
    {
        $sale = SalesRecordService::submitSale([
            'agent_type' => 'merchandiser',
            'stock_source' => 'distributor',
            'products' => [[
                'product_name' => $this->productType->name,
                'grammage' => 100,
                'quantity' => 3,
                'price' => 500,
            ]],
        ], $this->merchandiser->id);

        $this->assertSame('distributor', $sale->stock_source);
        $this->assertSame($this->distributor->id, $sale->distributor_id);
        $this->assertDatabaseHas('distributor_inventories', [
            'distributor_id' => $this->distributor->id,
            'grammage' => 100,
            'quantity' => 7,
        ]);
    }

    public function test_merchandiser_sale_can_be_approved_by_any_scoped_field_approver(): void
    {
        $supervisor = User::factory()->stateSupervisor()->create(['state_id' => $this->lagos->id]);
        $asm = User::factory()->areaSalesManager()->create();
        $asm->assignedStates()->attach($this->lagos);
        $regionalManager = User::factory()->regionalManager()->create(['sales_region_id' => $this->lagos->sales_region_id]);

        foreach ([$supervisor, $asm, $regionalManager] as $approver) {
            $sale = SalesRecordService::submitSale([
                'agent_type' => 'merchandiser',
                'stock_source' => 'distributor',
                'products' => [[
                    'product_name' => $this->productType->name,
                    'grammage' => 100,
                    'quantity' => 1,
                    'price' => 500,
                ]],
            ], $this->merchandiser->id);

            SalesRecordService::fieldApproveMerchandiserSale($sale, null, $approver->id);

            $this->assertSame('approved', $sale->fresh()->status);
            $this->assertSame($approver->id, $sale->fresh()->field_approved_by);
        }
    }

    public function test_field_rejection_restores_distributor_inventory(): void
    {
        $sale = $this->makeSale();
        $supervisor = User::factory()->stateSupervisor()->create(['state_id' => $this->lagos->id]);

        SalesRecordService::fieldRejectMerchandiserSale($sale, 'Wrong product recorded.', $supervisor->id);

        $this->assertSame('rejected', $sale->fresh()->status);
        $this->assertDatabaseHas('distributor_inventories', [
            'distributor_id' => $this->distributor->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);
    }

    public function test_accountant_can_flag_but_cannot_approve_a_merchandiser_sale(): void
    {
        $sale = $this->makeSale();
        $accountant = User::factory()->accountant()->create();

        try {
            SalesRecordService::approve($sale, [], $accountant->id);
            $this->fail('Expected the accountant approval to be blocked.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        SalesRecordService::flagMerchandiserSale($sale, 'Receipt does not match the amount.', $accountant->id);

        $this->assertTrue($sale->fresh()->isFlaggedByAccountant());

        $supervisor = User::factory()->stateSupervisor()->create(['state_id' => $this->lagos->id]);

        try {
            SalesRecordService::fieldApproveMerchandiserSale($sale, null, $supervisor->id);
            $this->fail('Expected flagged sale approval to be blocked.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $asm = User::factory()->areaSalesManager()->create();
        $asm->assignedStates()->attach($this->lagos);

        SalesRecordService::resolveMerchandiserFlag($sale, 'Clarified with merchandiser.', $asm->id);
        SalesRecordService::fieldApproveMerchandiserSale($sale->fresh(), null, $supervisor->id);

        $this->assertSame('approved', $sale->fresh()->status);
        $this->assertNotNull($sale->fresh()->accountant_flag_resolved_at);
    }

    public function test_distributor_damaged_return_reduces_distributor_inventory(): void
    {
        $return = DamagedStockReturn::create([
            'user_id' => User::factory()->supervisor()->create()->id,
            'distributor_id' => $this->distributor->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 2,
            'reason' => 'Damaged during handling',
            'status' => 'pending',
            'source' => 'distributor',
        ]);

        DistributorInventoryService::reduceForDamagedReturn($return);

        $this->assertDatabaseHas('distributor_inventories', [
            'distributor_id' => $this->distributor->id,
            'grammage' => 100,
            'quantity' => 8,
        ]);
    }

    private function makeSale(): SalesRecord
    {
        return SalesRecordService::submitSale([
            'agent_type' => 'merchandiser',
            'stock_source' => 'distributor',
            'products' => [[
                'product_name' => $this->productType->name,
                'grammage' => 100,
                'quantity' => 2,
                'price' => 500,
            ]],
        ], $this->merchandiser->id);
    }
}
