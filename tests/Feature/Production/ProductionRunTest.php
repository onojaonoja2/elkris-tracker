<?php

namespace Tests\Feature\Production;

use App\Filament\Resources\ProductionRuns\Pages\ManageProductionRuns;
use App\Models\BillOfMaterial;
use App\Models\ProductionRun;
use App\Models\ProductType;
use App\Models\RawMaterial;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ProductionRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OwenIt\Auditing\Contracts\Auditable;
use Tests\TestCase;

class ProductionRunTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_user_can_access_production_runs_page(): void
    {
        $user = User::factory()->productionManagement()->create();

        $this->actingAs($user)
            ->get('/admin/production-runs')
            ->assertOk();
    }

    public function test_run_creation_deducts_multiple_materials(): void
    {
        $user = User::factory()->productionManagement()->create();
        $materialA = RawMaterial::factory()->create([
            'quantity' => 200.0000,
            'unit_of_measure' => 'kg',
        ]);
        $materialB = RawMaterial::factory()->create([
            'quantity' => 100.0000,
            'unit_of_measure' => 'litres',
        ]);

        $run = ProductionRunService::create([
            'raw_materials' => [
                ['raw_material_id' => $materialA->id, 'quantity_used' => 50.0000],
                ['raw_material_id' => $materialB->id, 'quantity_used' => 25.0000],
            ],
            'production_date' => now()->format('Y-m-d'),
            'output_name' => 'Herbal Soap',
            'output_quantity' => 100.0000,
            'output_unit' => 'units',
            'created_by' => $user->id,
        ]);

        $this->assertDatabaseHas('production_runs', [
            'id' => $run->id,
            'status' => 'pending_review',
        ]);

        $this->assertCount(2, $run->fresh()->rawMaterials);
        $materialA->refresh();
        $materialB->refresh();
        $this->assertEquals(150.0000, $materialA->quantity);
        $this->assertEquals(75.0000, $materialB->quantity);
    }

    public function test_run_creation_fails_when_insufficient_stock(): void
    {
        $user = User::factory()->productionManagement()->create();
        $rawMaterial = RawMaterial::factory()->create([
            'quantity' => 10.0000,
            'unit_of_measure' => 'kg',
        ]);

        $this->expectException(ValidationException::class);

        ProductionRunService::create([
            'raw_materials' => [
                ['raw_material_id' => $rawMaterial->id, 'quantity_used' => 50.0000],
            ],
            'production_date' => now()->format('Y-m-d'),
            'output_name' => 'Herbal Soap',
            'output_quantity' => 100.0000,
            'output_unit' => 'units',
            'created_by' => $user->id,
        ]);
    }

    public function test_run_update_restores_old_and_applies_new_material_quantities(): void
    {
        $user = User::factory()->productionManagement()->create();
        $materialA = RawMaterial::factory()->create(['quantity' => 200.0000, 'unit_of_measure' => 'kg']);
        $materialB = RawMaterial::factory()->create(['quantity' => 100.0000, 'unit_of_measure' => 'kg']);

        $run = ProductionRunService::create([
            'raw_materials' => [
                ['raw_material_id' => $materialA->id, 'quantity_used' => 50.0000],
            ],
            'production_date' => now()->format('Y-m-d'),
            'output_name' => 'Herbal Soap',
            'output_quantity' => 100.0000,
            'output_unit' => 'units',
            'created_by' => $user->id,
        ]);

        ProductionRunService::update($run, [
            'raw_materials' => [
                ['raw_material_id' => $materialA->id, 'quantity_used' => 30.0000],
                ['raw_material_id' => $materialB->id, 'quantity_used' => 20.0000],
            ],
            'production_date' => now()->format('Y-m-d'),
            'output_name' => 'Herbal Soap',
            'output_quantity' => 100.0000,
            'output_unit' => 'units',
        ]);

        $materialA->refresh();
        $materialB->refresh();
        $this->assertEquals(170.0000, $materialA->quantity);
        $this->assertEquals(80.0000, $materialB->quantity);
        $this->assertCount(2, $run->fresh()->rawMaterials);
    }

    public function test_reviewed_run_cannot_be_updated(): void
    {
        $user = User::factory()->productionManagement()->create();
        $run = ProductionRun::factory()->reviewed()->create();
        $material = RawMaterial::factory()->create(['quantity' => 200.0000]);

        $this->expectException(ValidationException::class);

        ProductionRunService::update($run, [
            'raw_materials' => [
                ['raw_material_id' => $material->id, 'quantity_used' => 10.0000],
            ],
            'production_date' => now()->format('Y-m-d'),
            'output_name' => 'Herbal Soap',
            'output_quantity' => 100.0000,
            'output_unit' => 'units',
        ]);
    }

    public function test_accountant_can_review_production_run(): void
    {
        $accountant = User::factory()->accountant()->create();
        $run = ProductionRun::factory()->create([
            'status' => 'pending_review',
        ]);

        ProductionRunService::review($run, [
            'status' => 'reviewed',
            'accountant_notes' => 'Approved',
        ], $accountant->id);

        $run->refresh();
        $this->assertEquals('reviewed', $run->status);
        $this->assertEquals($accountant->id, $run->accountant_reviewed_by);
        $this->assertNotNull($run->accountant_reviewed_at);
    }

    public function test_reviewed_run_cannot_be_reviewed_again(): void
    {
        $accountant = User::factory()->accountant()->create();
        $run = ProductionRun::factory()->reviewed()->create();

        $this->expectException(ValidationException::class);

        ProductionRunService::review($run, [
            'status' => 'flagged',
        ], $accountant->id);
    }

    public function test_deleting_pending_run_restores_materials(): void
    {
        $user = User::factory()->productionManagement()->create();
        $material = RawMaterial::factory()->create(['quantity' => 200.0000]);

        $run = ProductionRunService::create([
            'raw_materials' => [
                ['raw_material_id' => $material->id, 'quantity_used' => 50.0000],
            ],
            'production_date' => now()->format('Y-m-d'),
            'output_name' => 'Herbal Soap',
            'output_quantity' => 100.0000,
            'output_unit' => 'units',
            'created_by' => $user->id,
        ]);

        $material->refresh();
        $this->assertEquals(150.0000, $material->quantity);

        $run->delete();

        $material->refresh();
        $this->assertEquals(200.0000, $material->quantity);
    }

    public function test_production_run_is_auditable(): void
    {
        $run = new ProductionRun;

        $this->assertInstanceOf(Auditable::class, $run);
    }

    public function test_review_action_is_configured_with_schema(): void
    {
        $accountant = User::factory()->accountant()->create();
        $run = ProductionRun::factory()->create(['status' => 'pending_review']);

        $this->actingAs($accountant);

        Livewire::test(ManageProductionRuns::class)
            ->callTableAction('reviewProductionRun', $run->id)
            ->assertFormFieldExists('status')
            ->assertFormFieldExists('accountant_notes');
    }

    public function test_accountant_can_review_via_table_action(): void
    {
        $accountant = User::factory()->accountant()->create();
        $run = ProductionRun::factory()->create(['status' => 'pending_review']);

        $this->actingAs($accountant);

        Livewire::test(ManageProductionRuns::class)
            ->callTableAction('reviewProductionRun', $run->id, [
                'status' => 'reviewed',
                'accountant_notes' => 'Approved by accountant',
            ]);

        $run->refresh();
        $this->assertEquals('reviewed', $run->status);
        $this->assertEquals($accountant->id, $run->accountant_reviewed_by);
        $this->assertNotNull($run->accountant_reviewed_at);
        $this->assertEquals('Approved by accountant', $run->accountant_notes);
    }

    public function test_non_reviewer_role_does_not_see_review_action(): void
    {
        $user = User::factory()->productionManagement()->create();
        $run = ProductionRun::factory()->create(['status' => 'pending_review']);

        $this->actingAs($user);

        Livewire::test(ManageProductionRuns::class)
            ->assertTableActionHidden('reviewProductionRun', $run->id);
    }

    public function test_create_action_creates_run_without_bom_and_shows_success_notification(): void
    {
        $user = User::factory()->productionManagement()->create();
        $material = RawMaterial::factory()->create([
            'quantity' => 200.0000,
            'unit_of_measure' => 'kg',
        ]);
        $warehouse = Warehouse::factory()->create([
            'has_production_module' => true,
            'is_active' => true,
        ]);
        $productType = ProductType::factory()->create([
            'available_grammages' => [500],
            'is_active' => true,
        ]);

        $this->actingAs($user);

        Livewire::test(ManageProductionRuns::class)
            ->mountAction('create')
            ->set('mountedActions.0.data.raw_materials', [[
                'raw_material_id' => $material->id,
                'quantity_used' => 25,
            ]])
            ->set('mountedActions.0.data.production_date', now()->format('Y-m-d'))
            ->set('mountedActions.0.data.output_name', 'Herbal Soap')
            ->set('mountedActions.0.data.output_quantity', 100)
            ->set('mountedActions.0.data.output_unit', 'units')
            ->set('mountedActions.0.data.output_warehouse_id', $warehouse->id)
            ->set('mountedActions.0.data.product_type_id', $productType->id)
            ->set('mountedActions.0.data.grammage', 500)
            ->set('mountedActions.0.data.finished_quantity', 100)
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Production run created successfully');

        $run = ProductionRun::query()->latest('id')->firstOrFail();

        $this->assertSame($user->id, $run->created_by);
        $this->assertNull($run->bill_of_material_id);
        $this->assertSame($warehouse->id, $run->output_warehouse_id);
        $this->assertCount(1, $run->rawMaterials);
        $this->assertEquals(175.0000, (float) $material->fresh()->quantity);
    }

    public function test_create_action_with_bom_prefills_materials_and_shows_success_notification(): void
    {
        $user = User::factory()->productionManagement()->create();
        $material = RawMaterial::factory()->create([
            'quantity' => 200.0000,
            'unit_of_measure' => 'kg',
        ]);
        $warehouse = Warehouse::factory()->create([
            'has_production_module' => true,
            'is_active' => true,
        ]);
        $productType = ProductType::factory()->create([
            'available_grammages' => [1800],
            'is_active' => true,
        ]);

        $bom = BillOfMaterial::create([
            'code' => 'BOM-TEST-001',
            'name' => 'Plantain Flour BOM',
            'product_type_id' => $productType->id,
            'grammage' => 1800,
            'output_quantity' => 100,
            'output_unit' => 'bags',
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $bom->items()->create([
            'raw_material_id' => $material->id,
            'quantity' => 10,
            'wastage_percent' => 0,
            'unit_cost' => 100,
        ]);

        $this->actingAs($user);

        Livewire::test(ManageProductionRuns::class)
            ->mountAction('create')
            ->set('mountedActions.0.data.bill_of_material_id', $bom->id)
            ->assertSet('mountedActions.0.data.product_type_id', $productType->id)
            ->assertSet('mountedActions.0.data.output_name', $bom->name)
            ->set('mountedActions.0.data.production_date', now()->format('Y-m-d'))
            ->set('mountedActions.0.data.output_warehouse_id', $warehouse->id)
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Production run created successfully');

        $run = ProductionRun::query()->latest('id')->firstOrFail();

        $this->assertSame($bom->id, $run->bill_of_material_id);
        $this->assertNotNull($run->work_order_number);
        $this->assertCount(1, $run->rawMaterials);
        $this->assertEquals(10.0000, (float) $run->rawMaterials->first()->pivot->quantity_used);
        $this->assertEquals(190.0000, (float) $material->fresh()->quantity);
    }

    public function test_create_action_shows_clear_error_notification_when_stock_is_insufficient(): void
    {
        $user = User::factory()->productionManagement()->create();
        $material = RawMaterial::factory()->create([
            'quantity' => 10.0000,
            'unit_of_measure' => 'kg',
        ]);
        $warehouse = Warehouse::factory()->create([
            'has_production_module' => true,
            'is_active' => true,
        ]);
        $productType = ProductType::factory()->create([
            'available_grammages' => [500],
            'is_active' => true,
        ]);

        $this->actingAs($user);

        Livewire::test(ManageProductionRuns::class)
            ->mountAction('create')
            ->set('mountedActions.0.data.raw_materials', [[
                'raw_material_id' => $material->id,
                'quantity_used' => 50,
            ]])
            ->set('mountedActions.0.data.production_date', now()->format('Y-m-d'))
            ->set('mountedActions.0.data.output_name', 'Herbal Soap')
            ->set('mountedActions.0.data.output_quantity', 100)
            ->set('mountedActions.0.data.output_unit', 'units')
            ->set('mountedActions.0.data.output_warehouse_id', $warehouse->id)
            ->set('mountedActions.0.data.product_type_id', $productType->id)
            ->set('mountedActions.0.data.grammage', 500)
            ->set('mountedActions.0.data.finished_quantity', 100)
            ->callMountedAction()
            ->assertNotified('Production run not created');

        $this->assertDatabaseCount('production_runs', 0);
        $this->assertEquals(10.0000, (float) $material->fresh()->quantity);
    }
}
