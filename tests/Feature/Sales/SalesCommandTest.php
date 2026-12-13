<?php

namespace Tests\Feature\Sales;

use App\Enums\SalesTargetScope;
use App\Enums\SalesTargetStatus;
use App\Filament\Pages\SalesCommand;
use App\Filament\Pages\SalesRegionMapping;
use App\Models\Region;
use App\Models\SalesRecord;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\User;
use App\Services\SalesTargetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SalesCommandTest extends TestCase
{
    use RefreshDatabase;

    private SalesRegion $north;

    private SalesRegion $south;

    private State $lagos;

    private User $regionalManager;

    private User $asm;

    private User $csr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->north = SalesRegion::query()->where('code', 'NORTH')->firstOrFail();
        $this->south = SalesRegion::query()->where('code', 'SOUTH')->firstOrFail();

        $southWest = Region::create(['name' => 'South West', 'code' => 'SW']);
        $northCentral = Region::create(['name' => 'North Central', 'code' => 'NC']);

        $this->lagos = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $southWest->id,
            'sales_region_id' => $this->south->id,
        ]);

        State::create([
            'name' => 'Kogi',
            'code' => 'NG-KO',
            'region_id' => $northCentral->id,
            'sales_region_id' => $this->north->id,
        ]);

        $this->regionalManager = User::factory()->regionalManager()->create([
            'sales_region_id' => $this->south->id,
        ]);

        $this->asm = User::factory()->areaSalesManager()->create([
            'regional_manager_id' => $this->regionalManager->id,
            'sales_region_id' => $this->south->id,
        ]);
        $this->asm->assignedStates()->attach($this->lagos);

        $this->csr = User::factory()->communitySalesRepresentative()->create([
            'state_id' => $this->lagos->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);

        SalesRecord::factory()->create([
            'agent_id' => $this->csr->id,
            'status' => 'approved',
            'total_value' => 5000,
        ]);
    }

    public function test_master_roles_can_open_sales_command(): void
    {
        foreach ([
            User::factory()->manager()->create(),
            User::factory()->accountant()->create(),
            User::factory()->generalAccountant()->create(),
            User::factory()->nationalSupervisor()->create(),
        ] as $user) {
            $this->actingAs($user);

            Livewire::test(SalesCommand::class)
                ->assertOk()
                ->assertSee('Sales Command')
                ->assertActionVisible('setSalesTarget');
        }
    }

    public function test_master_can_open_the_target_form(): void
    {
        $this->actingAs(User::factory()->manager()->create());

        Livewire::test(SalesCommand::class)
            ->mountAction('setSalesTarget')
            ->assertFormFieldVisible('scope_type')
            ->assertFormFieldVisible('period_start')
            ->assertFormFieldVisible('target_amount');
    }

    public function test_master_can_set_a_national_target_through_the_dashboard(): void
    {
        $this->actingAs(User::factory()->manager()->create());

        Livewire::test(SalesCommand::class)
            ->mountAction('setSalesTarget')
            ->set('mountedActions.0.data.scope_type', 'national')
            ->set('mountedActions.0.data.period_type', 'monthly')
            ->set('mountedActions.0.data.period_start', now()->startOfMonth()->toDateString())
            ->set('mountedActions.0.data.period_end', now()->endOfMonth()->toDateString())
            ->set('mountedActions.0.data.target_amount', 500000)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('sales_targets', [
            'scope_type' => 'national',
            'target_amount' => 500000,
            'status' => 'active',
            'is_master_target' => true,
        ]);
    }

    public function test_auditor_gets_national_visibility_but_cannot_set_targets(): void
    {
        $this->actingAs(User::factory()->auditor()->create());

        Livewire::test(SalesCommand::class)
            ->assertOk()
            ->assertSee('National Overview')
            ->assertActionHidden('setSalesTarget');
    }

    public function test_regional_manager_is_scoped_to_its_region(): void
    {
        $this->actingAs($this->regionalManager);

        $component = Livewire::test(SalesCommand::class)
            ->assertOk()
            ->assertSee('Regional Overview')
            ->assertSee('South')
            ->assertDontSee('North');

        $scope = $component->instance();
        $this->assertSame($this->south->id, $scope->scope()->salesRegionId());
        $this->assertSame([$this->lagos->id], $scope->scope()->stateIds());
    }

    public function test_area_sales_manager_only_sees_assigned_csrs(): void
    {
        $otherAsm = User::factory()->areaSalesManager()->create([
            'regional_manager_id' => $this->regionalManager->id,
            'sales_region_id' => $this->south->id,
        ]);
        $otherCsr = User::factory()->communitySalesRepresentative()->create([
            'state_id' => $this->lagos->id,
            'area_sales_manager_id' => $otherAsm->id,
        ]);

        $this->actingAs($this->asm);

        $component = Livewire::test(SalesCommand::class)
            ->assertOk()
            ->assertSee($this->csr->name)
            ->assertDontSee($otherCsr->name);

        $this->assertSame([$this->csr->id], $component->instance()->scope()->csrIds());
    }

    public function test_area_sales_manager_sees_merchandisers_on_the_merchandiser_tab(): void
    {
        $merchandiser = User::factory()->merchandiser()->create([
            'name' => 'Area Merchandiser',
            'state_id' => $this->lagos->id,
        ]);

        $this->actingAs($this->asm);

        Livewire::test(SalesCommand::class)
            ->call('setTab', 'merchandisers')
            ->assertSee('Merchandiser Performance')
            ->assertSee($merchandiser->name);
    }

    public function test_state_supervisor_can_set_merchandiser_targets_in_their_state(): void
    {
        $this->actingAs(User::factory()->stateSupervisor()->create([
            'state_id' => $this->lagos->id,
        ]));

        Livewire::test(SalesCommand::class)
            ->assertOk()
            ->assertSee('State Overview')
            ->assertActionVisible('setSalesTarget')
            ->mountAction('setSalesTarget')
            ->assertFormFieldVisible('scope_type');
    }

    public function test_regional_manager_target_is_pending_when_master_target_exists_for_the_same_scope(): void
    {
        $master = User::factory()->manager()->create();

        $masterTarget = SalesTargetService::create([
            'scope_type' => SalesTargetScope::State->value,
            'state_id' => $this->lagos->id,
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_amount' => 100000,
        ], $master);

        $regionalTarget = SalesTargetService::create([
            'scope_type' => SalesTargetScope::State->value,
            'state_id' => $this->lagos->id,
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_amount' => 120000,
        ], $this->regionalManager);

        $this->assertTrue($masterTarget->status === SalesTargetStatus::Active);
        $this->assertTrue($regionalTarget->status === SalesTargetStatus::PendingApproval);

        SalesTargetService::approve($regionalTarget->fresh(), $master);

        $this->assertTrue($regionalTarget->fresh()->status === SalesTargetStatus::Active);
        $this->assertTrue($masterTarget->fresh()->status === SalesTargetStatus::Superseded);
    }

    public function test_sales_record_creation_snapshots_region_state_and_asm(): void
    {
        $record = SalesRecord::factory()->create([
            'agent_id' => $this->csr->id,
            'status' => 'approved',
        ]);

        $this->assertSame($this->south->id, $record->sales_region_id);
        $this->assertSame($this->lagos->id, $record->state_id);
        $this->assertSame($this->asm->id, $record->area_sales_manager_id);
    }

    public function test_admin_can_open_sales_region_mapping(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(SalesRegionMapping::class)
            ->assertOk()
            ->assertSee('North / South Sales Region Mapping');
    }

    public function test_admin_can_remap_a_state_between_north_and_south(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(SalesRegionMapping::class)
            ->set('mapping.'.$this->lagos->id, (string) $this->north->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('states', [
            'id' => $this->lagos->id,
            'sales_region_id' => $this->north->id,
        ]);
    }
}
