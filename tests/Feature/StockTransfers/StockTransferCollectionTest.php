<?php

namespace Tests\Feature\StockTransfers;

use App\Enums\StockTransferStatus;
use App\Filament\Resources\StockTransfers\Pages\ListStockTransfers;
use App\Models\AgentStock;
use App\Models\ProductType;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockTransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class StockTransferCollectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_collecting_to_a_warehouse_debits_agent_stock_and_credits_inventory(): void
    {
        $manager = User::factory()->manager()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'Collection Product']);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 5,
        ]);

        $this->actingAs($manager);

        $transfer = StockTransferService::collectToDestination(
            $csr,
            [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'quantity' => 3,
            ]],
            ['to_warehouse_id' => $warehouse->id],
            'Collected during audit',
        );

        $this->assertNotNull($transfer);
        $this->assertSame('received', $transfer->status->value);
        $this->assertSame($csr->id, $transfer->from_agent_id);
        $this->assertSame($warehouse->id, $transfer->to_warehouse_id);
        $this->assertSame($manager->id, $transfer->requested_by);
        $this->assertSame($manager->id, $transfer->collected_by);
        $this->assertSame($manager->id, $transfer->received_by);
        $this->assertNotNull($transfer->collected_at);
        $this->assertNotNull($transfer->received_at);

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $csr->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 2,
        ]);

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 3,
        ]);

        $this->assertDatabaseHas('stock_transfer_items', [
            'stock_transfer_id' => $transfer->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 3,
        ]);

        $this->assertDatabaseHas('stock_transactions', [
            'type' => 'received',
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 3,
        ]);
    }

    public function test_collecting_to_an_agent_moves_stock_between_agent_balances(): void
    {
        $manager = User::factory()->manager()->create();
        $sourceAgent = User::factory()->communitySalesRepresentative()->create();
        $destinationAgent = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create(['name' => 'Agent Destination Product']);

        AgentStock::factory()->create([
            'user_id' => $sourceAgent->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 200,
            'quantity' => 2,
        ]);

        $this->actingAs($manager);

        $transfer = StockTransferService::collectToDestination(
            $sourceAgent,
            [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 200,
                'quantity' => 1,
            ]],
            ['to_agent_id' => $destinationAgent->id],
        );

        $this->assertNotNull($transfer);
        $this->assertSame('received', $transfer->status->value);
        $this->assertSame($destinationAgent->id, $transfer->to_agent_id);

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $sourceAgent->id,
            'product_name' => $productType->name,
            'grammage' => 200,
            'quantity' => 1,
        ]);

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $destinationAgent->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 200,
            'quantity' => 1,
        ]);
    }

    public function test_collecting_requires_exactly_one_destination(): void
    {
        $manager = User::factory()->manager()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $destinationAgent = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create(['name' => 'Destination Validation Product']);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 2,
        ]);

        $this->actingAs($manager);

        try {
            StockTransferService::collectToDestination(
                $csr,
                [[
                    'product_type_id' => $productType->id,
                    'product_name' => $productType->name,
                    'grammage' => 100,
                    'quantity' => 1,
                ]],
                [
                    'to_warehouse_id' => $warehouse->id,
                    'to_agent_id' => $destinationAgent->id,
                ],
            );

            $this->fail('Expected a validation exception for multiple destinations.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('to_warehouse_id', $exception->errors());
        }

        $this->assertDatabaseCount('stock_transfers', 0);
        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $csr->id,
            'quantity' => 2,
        ]);
    }

    public function test_collecting_rejects_insufficient_agent_stock_without_moving_anything(): void
    {
        $manager = User::factory()->manager()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'Insufficient Product']);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 1,
        ]);

        $this->actingAs($manager);

        try {
            StockTransferService::collectToDestination(
                $csr,
                [[
                    'product_type_id' => $productType->id,
                    'product_name' => $productType->name,
                    'grammage' => 100,
                    'quantity' => 2,
                ]],
                ['to_warehouse_id' => $warehouse->id],
            );

            $this->fail('Expected a validation exception for insufficient stock.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        $this->assertDatabaseCount('stock_transfers', 0);
        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $csr->id,
            'quantity' => 1,
        ]);
        $this->assertDatabaseMissing('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
        ]);
    }

    public function test_collect_from_agent_resource_action_moves_stock_to_a_warehouse(): void
    {
        $manager = User::factory()->manager()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'Resource Collection Product']);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 4,
        ]);

        $anchor = StockTransfer::create([
            'requested_by' => $manager->id,
            'status' => StockTransferStatus::Requested,
            'source_type' => 'agent_collection',
            'source_name' => 'Resource test anchor',
        ]);

        $this->actingAs($manager);

        Livewire::test(ListStockTransfers::class)
            ->mountTableAction('collectFromAgent', $anchor->id)
            ->set('mountedActions.0.data.from_agent_id', $csr->id)
            ->set('mountedActions.0.data.to_warehouse_id', $warehouse->id)
            ->set('mountedActions.0.data.items', [
                [
                    'product_type_id' => $productType->id,
                    'grammage' => 100,
                    'quantity' => 4,
                ],
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $csr->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 0,
        ]);

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 4,
        ]);

        $transfer = StockTransfer::where('from_agent_id', $csr->id)->first();

        $this->assertNotNull($transfer);
        $this->assertSame('received', $transfer->status->value);
        $this->assertSame($warehouse->id, $transfer->to_warehouse_id);
        $this->assertSame($manager->id, $transfer->collected_by);
    }
}
