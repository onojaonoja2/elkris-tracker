<?php

namespace Tests\Feature\Widgets;

use App\Filament\Widgets\ManagerAgentManagementWidget;
use App\Models\AgentStock;
use App\Models\ProductType;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Notifications\AccountStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ManagerAgentCollectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_collect_all_stock_to_a_warehouse(): void
    {
        $manager = User::factory()->manager()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'Manager Collection Product']);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 7,
        ]);

        $this->actingAs($manager);

        Livewire::test(ManagerAgentManagementWidget::class)
            ->callTableAction('collectAllStock', $csr->id, [
                'to_warehouse_id' => $warehouse->id,
            ])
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
            'quantity' => 7,
        ]);

        $transfer = StockTransfer::where('from_agent_id', $csr->id)->first();

        $this->assertNotNull($transfer);
        $this->assertSame('received', $transfer->status->value);
        $this->assertSame($warehouse->id, $transfer->to_warehouse_id);
    }

    public function test_manager_can_collect_selected_stock_to_another_agent(): void
    {
        $manager = User::factory()->manager()->create();
        $sourceAgent = User::factory()->communitySalesRepresentative()->create();
        $destinationAgent = User::factory()->communitySalesRepresentative()->create();
        $selectedProduct = ProductType::factory()->create(['name' => 'Manager Selected Product']);
        $otherProduct = ProductType::factory()->create(['name' => 'Manager Other Product']);

        AgentStock::factory()->create([
            'user_id' => $sourceAgent->id,
            'product_type_id' => $selectedProduct->id,
            'product_name' => $selectedProduct->name,
            'grammage' => 100,
            'quantity' => 5,
        ]);

        AgentStock::factory()->create([
            'user_id' => $sourceAgent->id,
            'product_type_id' => $otherProduct->id,
            'product_name' => $otherProduct->name,
            'grammage' => 200,
            'quantity' => 2,
        ]);

        $this->actingAs($manager);

        Livewire::test(ManagerAgentManagementWidget::class)
            ->mountTableAction('collectStock', $sourceAgent->id)
            ->set('mountedActions.0.data.to_agent_id', $destinationAgent->id)
            ->set('mountedActions.0.data.notes', 'Transfer to another agent')
            ->set('mountedActions.0.data.items', [
                [
                    'product_type_id' => $selectedProduct->id,
                    'grammage' => 100,
                ],
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $sourceAgent->id,
            'product_name' => $selectedProduct->name,
            'grammage' => 100,
            'quantity' => 0,
        ]);

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $sourceAgent->id,
            'product_name' => $otherProduct->name,
            'grammage' => 200,
            'quantity' => 2,
        ]);

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $destinationAgent->id,
            'product_type_id' => $selectedProduct->id,
            'product_name' => $selectedProduct->name,
            'grammage' => 100,
            'quantity' => 5,
        ]);

        $transfer = StockTransfer::where('from_agent_id', $sourceAgent->id)->first();

        $this->assertNotNull($transfer);
        $this->assertSame('received', $transfer->status->value);
        $this->assertSame($destinationAgent->id, $transfer->to_agent_id);
    }

    public function test_manager_suspend_requires_destination_when_stock_exists(): void
    {
        Notification::fake();

        $manager = User::factory()->manager()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create(['name' => 'Manager Suspension Product']);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 3,
        ]);

        $this->actingAs($manager);

        Livewire::test(ManagerAgentManagementWidget::class)
            ->callTableAction('suspend', $csr->id, ['reason' => 'Policy violation'])
            ->assertHasTableActionErrors();

        $this->assertTrue($csr->fresh()->is_active);
        $this->assertDatabaseCount('stock_transfers', 0);
        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $csr->id,
            'quantity' => 3,
        ]);
    }

    public function test_manager_can_suspend_agent_and_transfer_stock_to_a_warehouse(): void
    {
        Notification::fake();

        $manager = User::factory()->manager()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'Manager Suspension Transfer Product']);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 3,
        ]);

        $this->actingAs($manager);

        Livewire::test(ManagerAgentManagementWidget::class)
            ->callTableAction('suspend', $csr->id, [
                'reason' => 'Policy violation',
                'to_warehouse_id' => $warehouse->id,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertFalse($csr->fresh()->is_active);

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $csr->id,
            'quantity' => 0,
        ]);

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 3,
        ]);

        $transfer = StockTransfer::where('from_agent_id', $csr->id)->first();

        $this->assertNotNull($transfer);
        $this->assertSame('received', $transfer->status->value);
        $this->assertSame($warehouse->id, $transfer->to_warehouse_id);

        Notification::assertSentTo($csr, AccountStatusNotification::class);
    }

    public function test_manager_can_suspend_agent_without_stock(): void
    {
        Notification::fake();

        $manager = User::factory()->manager()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();

        $this->actingAs($manager);

        Livewire::test(ManagerAgentManagementWidget::class)
            ->callTableAction('suspend', $csr->id, ['reason' => 'No stock'])
            ->assertHasNoTableActionErrors();

        $this->assertFalse($csr->fresh()->is_active);
        $this->assertDatabaseCount('stock_transfers', 0);

        Notification::assertSentTo($csr, AccountStatusNotification::class);
    }
}
