<?php

namespace Tests\Feature\Sales;

use App\Enums\SalesTargetScope;
use App\Enums\SalesTargetStatus;
use App\Filament\Pages\SalesCommand;
use App\Models\Region;
use App\Models\SalesRegion;
use App\Models\SalesTarget;
use App\Models\State;
use App\Models\User;
use App\Services\SalesTargetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SalesTargetManagementTest extends TestCase
{
    use RefreshDatabase;

    private SalesRegion $south;

    private State $lagos;

    private User $regionalManager;

    private User $asm;

    private User $csr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->south = SalesRegion::query()->where('code', 'SOUTH')->firstOrFail();
        $region = Region::create(['name' => 'South West', 'code' => 'SW']);

        $this->lagos = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
            'sales_region_id' => $this->south->id,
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
    }

    public function test_hr_can_open_sales_command_and_set_an_rm_target(): void
    {
        $hr = User::factory()->hr()->create();

        $this->actingAs($hr);

        Livewire::test(SalesCommand::class)
            ->assertOk()
            ->assertSee('National Overview')
            ->assertActionVisible('setSalesTarget')
            ->mountAction('setSalesTarget')
            ->set('mountedActions.0.data.scope_type', SalesTargetScope::RegionalManager->value)
            ->set('mountedActions.0.data.user_id', $this->regionalManager->id)
            ->set('mountedActions.0.data.period_type', 'monthly')
            ->set('mountedActions.0.data.period_start', now()->startOfMonth()->toDateString())
            ->set('mountedActions.0.data.period_end', now()->endOfMonth()->toDateString())
            ->set('mountedActions.0.data.target_amount', 500000)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('sales_targets', [
            'scope_type' => SalesTargetScope::RegionalManager->value,
            'sales_region_id' => $this->south->id,
            'user_id' => $this->regionalManager->id,
            'target_amount' => 500000,
            'status' => SalesTargetStatus::Active->value,
        ]);

        $this->assertDatabaseHas('sales_targets', [
            'scope_type' => SalesTargetScope::Region->value,
            'sales_region_id' => $this->south->id,
            'target_amount' => 500000,
            'status' => SalesTargetStatus::Active->value,
        ]);
    }

    public function test_hr_cannot_set_national_or_region_targets(): void
    {
        $hr = User::factory()->hr()->create();

        $this->expectException(ValidationException::class);

        SalesTargetService::create([
            'scope_type' => SalesTargetScope::National->value,
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_amount' => 100000,
        ], $hr);
    }

    public function test_hr_target_override_requires_confirmation_and_notifies_the_national_supervisor(): void
    {
        $hr = User::factory()->hr()->create();
        $supervisor = User::factory()->nationalSupervisor()->create();

        $existing = SalesTargetService::create([
            'scope_type' => SalesTargetScope::Asm->value,
            'user_id' => $this->asm->id,
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_amount' => 100000,
        ], $supervisor);

        try {
            SalesTargetService::create([
                'scope_type' => SalesTargetScope::Asm->value,
                'user_id' => $this->asm->id,
                'period_type' => 'monthly',
                'period_start' => now()->startOfMonth()->toDateString(),
                'period_end' => now()->endOfMonth()->toDateString(),
                'target_amount' => 150000,
            ], $hr);

            $this->fail('Expected an override confirmation error.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('confirm_override', $exception->errors());
        }

        $replacement = SalesTargetService::create([
            'scope_type' => SalesTargetScope::Asm->value,
            'user_id' => $this->asm->id,
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_amount' => 150000,
            'confirm_override' => true,
        ], $hr);

        $this->assertSame(SalesTargetStatus::Superseded, $existing->fresh()->status);
        $this->assertSame(SalesTargetStatus::Active, $replacement->fresh()->status);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $supervisor->id,
            'notifiable_type' => User::class,
        ]);
    }

    public function test_national_supervisor_target_assignment_notifies_hr(): void
    {
        $hr = User::factory()->hr()->create();
        $supervisor = User::factory()->nationalSupervisor()->create();

        SalesTargetService::create([
            'scope_type' => SalesTargetScope::Asm->value,
            'user_id' => $this->asm->id,
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_amount' => 80000,
        ], $supervisor);

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $hr->id,
            'notifiable_type' => User::class,
        ]);
    }

    public function test_hr_can_assign_targets_to_all_csrs_in_a_filtered_group(): void
    {
        $hr = User::factory()->hr()->create();

        $secondCsr = User::factory()->communitySalesRepresentative()->create([
            'state_id' => $this->lagos->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);

        $targets = SalesTargetService::createForCsrs([
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_amount' => 25000,
        ], $hr, [$this->csr->id, $secondCsr->id]);

        $this->assertCount(2, $targets);
        $this->assertDatabaseHas('sales_targets', [
            'scope_type' => SalesTargetScope::Csr->value,
            'user_id' => $this->csr->id,
            'target_amount' => 25000,
        ]);
        $this->assertDatabaseHas('sales_targets', [
            'scope_type' => SalesTargetScope::Csr->value,
            'user_id' => $secondCsr->id,
            'target_amount' => 25000,
        ]);
    }

    public function test_csr_group_form_displays_filters_and_conflict_notice_when_targets_exist(): void
    {
        $hr = User::factory()->hr()->create();
        $manager = User::factory()->manager()->create();

        SalesTargetService::create([
            'scope_type' => SalesTargetScope::Csr->value,
            'user_id' => $this->csr->id,
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_amount' => 20000,
        ], $manager);

        $this->actingAs($hr);

        Livewire::test(SalesCommand::class)
            ->mountAction('setSalesTarget')
            ->set('mountedActions.0.data.scope_type', SalesTargetScope::Csr->value)
            ->set('mountedActions.0.data.csr_selection_mode', 'all')
            ->set('mountedActions.0.data.period_type', 'monthly')
            ->set('mountedActions.0.data.period_start', now()->startOfMonth()->toDateString())
            ->set('mountedActions.0.data.period_end', now()->endOfMonth()->toDateString())
            ->set('mountedActions.0.data.csr_filter_region_id', $this->south->id)
            ->assertFormFieldVisible('csr_filter_region_id')
            ->assertFormFieldVisible('csr_filter_state_id')
            ->assertFormFieldVisible('confirm_override');
    }

    public function test_hr_can_resolve_all_csrs_from_region_filter_through_the_dashboard_action(): void
    {
        $hr = User::factory()->hr()->create();
        $secondCsr = User::factory()->communitySalesRepresentative()->create([
            'state_id' => $this->lagos->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);

        $this->actingAs($hr);

        Livewire::test(SalesCommand::class)
            ->mountAction('setSalesTarget')
            ->set('mountedActions.0.data.scope_type', SalesTargetScope::Csr->value)
            ->set('mountedActions.0.data.csr_selection_mode', 'all')
            ->set('mountedActions.0.data.csr_filter_region_id', $this->south->id)
            ->assertSet('mountedActions.0.data.csr_selection_mode', 'all')
            ->assertSet('mountedActions.0.data.csr_filter_region_id', $this->south->id)
            ->set('mountedActions.0.data.period_type', 'monthly')
            ->set('mountedActions.0.data.period_start', now()->startOfMonth()->toDateString())
            ->set('mountedActions.0.data.period_end', now()->endOfMonth()->toDateString())
            ->set('mountedActions.0.data.target_amount', 30000)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(2, SalesTarget::query()->where('scope_type', SalesTargetScope::Csr->value)->count());
        $this->assertDatabaseHas('sales_targets', [
            'user_id' => $this->csr->id,
            'target_amount' => 30000,
        ]);
        $this->assertDatabaseHas('sales_targets', [
            'user_id' => $secondCsr->id,
            'target_amount' => 30000,
        ]);
    }
}
