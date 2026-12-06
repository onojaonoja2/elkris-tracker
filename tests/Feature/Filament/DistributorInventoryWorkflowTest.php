<?php

namespace Tests\Feature\Filament;

use App\Filament\Widgets\AccountantStockCountApprovalWidget;
use App\Filament\Widgets\DistributorInventoryWidget;
use App\Models\Distributor;
use App\Models\ProductType;
use App\Models\Region;
use App\Models\State;
use App\Models\StockCount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DistributorInventoryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervisor_submits_distributor_count_and_accountant_approves_it(): void
    {
        $region = Region::create(['name' => 'Test Region', 'code' => 'TR']);
        $state = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
        ]);

        $distributor = Distributor::factory()->create(['state_id' => $state->id]);
        $productType = ProductType::factory()->create(['name' => 'Count Product']);
        $supervisor = User::factory()->stateSupervisor()->create(['state_id' => $state->id]);

        $this->actingAs($supervisor);

        Livewire::test(DistributorInventoryWidget::class)
            ->mountTableAction('submitCount', $distributor->id)
            ->set('mountedActions.0.data.is_additional_count', false)
            ->set('mountedActions.0.data.items', [[
                'product_type_id' => $productType->id,
                'grammage' => 100,
                'quantity' => 7,
            ]])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $count = StockCount::where('distributor_id', $distributor->id)->firstOrFail();

        $this->assertSame('pending', $count->status);

        $accountant = User::factory()->accountant()->create();

        $this->actingAs($accountant);

        Livewire::test(AccountantStockCountApprovalWidget::class)
            ->assertCanSeeTableRecords([$count])
            ->callTableAction('accountantApprove', $count->id)
            ->assertNotified();

        $this->assertDatabaseHas('distributor_inventories', [
            'distributor_id' => $distributor->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 7,
        ]);
    }
}
