<?php

namespace Tests\Feature\Widgets;

use App\Filament\Widgets\SupervisorCsrListWidget;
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

class SupervisorCsrSuspensionTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervisor_can_suspend_csr_and_stock_is_transferred_to_a_warehouse(): void
    {
        Notification::fake();

        $supervisor = User::factory()->supervisor()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'Suspension Product']);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 6,
        ]);

        $this->actingAs($supervisor);

        Livewire::test(SupervisorCsrListWidget::class)
            ->assertTableActionVisible('suspend', $csr->id)
            ->callTableAction('suspend', $csr->id, [
                'reason' => 'Policy violation',
                'to_warehouse_id' => $warehouse->id,
            ])
            ->assertHasNoTableActionErrors();

        $csr->refresh();

        $this->assertFalse($csr->is_active);
        $this->assertNotNull($csr->suspended_at);
        $this->assertSame('Policy violation', $csr->suspension_reason);

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $csr->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 0,
        ]);

        $transfer = StockTransfer::where('from_agent_id', $csr->id)->first();

        $this->assertNotNull($transfer);
        $this->assertSame('received', $transfer->status->value);
        $this->assertSame($warehouse->id, $transfer->to_warehouse_id);
        $this->assertSame($supervisor->id, $transfer->collected_by);
        $this->assertSame($supervisor->id, $transfer->received_by);
        $this->assertDatabaseHas('stock_transfer_items', [
            'stock_transfer_id' => $transfer->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 6,
        ]);
        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 6,
        ]);
        $this->assertDatabaseHas('stock_transactions', [
            'type' => 'received',
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 6,
        ]);

        Notification::assertSentTo($csr, AccountStatusNotification::class);
    }

    public function test_suspend_with_stock_requires_a_destination(): void
    {
        Notification::fake();

        $supervisor = User::factory()->supervisor()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create(['name' => 'Required Destination Product']);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 4,
        ]);

        $this->actingAs($supervisor);

        Livewire::test(SupervisorCsrListWidget::class)
            ->callTableAction('suspend', $csr->id, ['reason' => 'Policy violation'])
            ->assertHasTableActionErrors();

        $this->assertTrue($csr->fresh()->is_active);
        $this->assertDatabaseCount('stock_transfers', 0);
        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $csr->id,
            'quantity' => 4,
        ]);
    }

    public function test_supervisor_can_suspend_csr_without_stock(): void
    {
        Notification::fake();

        $supervisor = User::factory()->supervisor()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();

        $this->actingAs($supervisor);

        Livewire::test(SupervisorCsrListWidget::class)
            ->callTableAction('suspend', $csr->id, ['reason' => 'No longer active'])
            ->assertHasNoTableActionErrors();

        $this->assertFalse($csr->fresh()->is_active);
        $this->assertDatabaseCount('stock_transfers', 0);
        $this->assertDatabaseCount('agent_stocks', 0);

        Notification::assertSentTo($csr, AccountStatusNotification::class);
    }

    public function test_suspend_action_is_hidden_for_an_inactive_csr(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $csr = User::factory()->communitySalesRepresentative()->create(['is_active' => false]);

        $this->actingAs($supervisor);

        Livewire::test(SupervisorCsrListWidget::class)
            ->call('setStatusTab', 'suspended')
            ->assertTableActionHidden('suspend', $csr->id)
            ->assertTableActionVisible('reactivate', $csr->id);
    }

    public function test_supervisor_can_reactivate_a_suspended_csr(): void
    {
        Notification::fake();

        $supervisor = User::factory()->supervisor()->create();
        $csr = User::factory()->communitySalesRepresentative()->create([
            'is_active' => false,
            'suspended_at' => now(),
            'suspension_reason' => 'Temporary suspension',
        ]);

        $this->actingAs($supervisor);

        Livewire::test(SupervisorCsrListWidget::class)
            ->call('setStatusTab', 'suspended')
            ->callTableAction('reactivate', $csr->id)
            ->assertHasNoTableActionErrors();

        $csr->refresh();

        $this->assertTrue($csr->is_active);
        $this->assertNull($csr->suspended_at);
        $this->assertNull($csr->suspension_reason);

        Notification::assertSentTo($csr, AccountStatusNotification::class);
    }

    public function test_active_and_suspended_csrs_are_separated_into_tabs(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $activeCsr = User::factory()->communitySalesRepresentative()->create(['name' => 'Active CSR']);
        $suspendedCsr = User::factory()->communitySalesRepresentative()->create([
            'name' => 'Suspended CSR',
            'is_active' => false,
            'suspended_at' => now(),
            'suspension_reason' => 'Policy violation',
        ]);

        $this->actingAs($supervisor);

        Livewire::test(SupervisorCsrListWidget::class)
            ->assertCanSeeTableRecords([$activeCsr])
            ->assertCanNotSeeTableRecords([$suspendedCsr])
            ->call('setStatusTab', 'suspended')
            ->assertCanSeeTableRecords([$suspendedCsr])
            ->assertCanNotSeeTableRecords([$activeCsr]);
    }

    public function test_collecting_all_stock_deducts_agent_stock_and_credits_warehouse(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $firstProduct = ProductType::factory()->create(['name' => 'First Product']);
        $secondProduct = ProductType::factory()->create(['name' => 'Second Product']);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $firstProduct->id,
            'product_name' => $firstProduct->name,
            'grammage' => 100,
            'quantity' => 4,
        ]);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $secondProduct->id,
            'product_name' => $secondProduct->name,
            'grammage' => 200,
            'quantity' => 3,
        ]);

        $this->actingAs($supervisor);

        Livewire::test(SupervisorCsrListWidget::class)
            ->callTableAction('collectAllStock', $csr->id, [
                'to_warehouse_id' => $warehouse->id,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $csr->id,
            'product_name' => $firstProduct->name,
            'grammage' => 100,
            'quantity' => 0,
        ]);

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $csr->id,
            'product_name' => $secondProduct->name,
            'grammage' => 200,
            'quantity' => 0,
        ]);

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $firstProduct->id,
            'grammage' => 100,
            'quantity' => 4,
        ]);

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $secondProduct->id,
            'grammage' => 200,
            'quantity' => 3,
        ]);

        $transfer = StockTransfer::where('from_agent_id', $csr->id)->first();

        $this->assertNotNull($transfer);
        $this->assertSame('received', $transfer->status->value);
        $this->assertSame($warehouse->id, $transfer->to_warehouse_id);
        $this->assertSame(2, $transfer->items()->count());
    }

    public function test_collecting_selected_stock_only_moves_selected_items(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $selectedProduct = ProductType::factory()->create(['name' => 'Selected Product']);
        $otherProduct = ProductType::factory()->create(['name' => 'Other Product']);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $selectedProduct->id,
            'product_name' => $selectedProduct->name,
            'grammage' => 100,
            'quantity' => 4,
        ]);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $otherProduct->id,
            'product_name' => $otherProduct->name,
            'grammage' => 200,
            'quantity' => 3,
        ]);

        $this->actingAs($supervisor);

        Livewire::test(SupervisorCsrListWidget::class)
            ->mountTableAction('collectStock', $csr->id)
            ->set('mountedActions.0.data.to_warehouse_id', $warehouse->id)
            ->set('mountedActions.0.data.notes', 'Partial collection')
            ->set('mountedActions.0.data.items', [
                [
                    'product_type_id' => $selectedProduct->id,
                    'grammage' => 100,
                ],
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $csr->id,
            'product_name' => $selectedProduct->name,
            'grammage' => 100,
            'quantity' => 0,
        ]);

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $csr->id,
            'product_name' => $otherProduct->name,
            'grammage' => 200,
            'quantity' => 3,
        ]);

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $selectedProduct->id,
            'grammage' => 100,
            'quantity' => 4,
        ]);

        $transfer = StockTransfer::where('from_agent_id', $csr->id)->first();

        $this->assertNotNull($transfer);
        $this->assertSame('received', $transfer->status->value);
        $this->assertSame($warehouse->id, $transfer->to_warehouse_id);
        $this->assertSame(1, $transfer->items()->count());
        $this->assertSame(4, (int) $transfer->items()->first()->quantity);
    }
}
