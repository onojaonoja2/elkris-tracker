<?php

namespace Tests\Feature\Sales;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Widgets\SupervisorCsrListWidget;
use App\Filament\Widgets\SupervisorSalesRecordsWidget;
use App\Models\Region;
use App\Models\SalesRecord;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\User;
use App\Services\CsrAsmAssignmentService;
use App\Services\SalesHierarchyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CsrAsmAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private SalesRegion $south;

    private State $lagos;

    private State $ogun;

    private User $regionalManager;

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

        $this->ogun = State::create([
            'name' => 'Ogun',
            'code' => 'NG-OG',
            'region_id' => $region->id,
            'sales_region_id' => $this->south->id,
        ]);

        $this->regionalManager = User::factory()->regionalManager()->create([
            'sales_region_id' => $this->south->id,
        ]);
    }

    public function test_creating_an_asm_assigns_unassigned_csrs_in_the_covered_state(): void
    {
        $csr = $this->makeCsr($this->lagos);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'New Area Sales Manager',
                'email' => 'new-asm@example.com',
                'password' => 'secret-password',
                'role' => 'area_sales_manager',
                'regional_manager_id' => $this->regionalManager->id,
                'assignedStates' => [$this->lagos->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $asm = User::query()->where('email', 'new-asm@example.com')->firstOrFail();

        $this->assertSame($asm->id, $csr->fresh()->area_sales_manager_id);
    }

    public function test_changing_asm_coverage_reassigns_and_clears_affected_csrs(): void
    {
        $asm = $this->makeAsm([$this->lagos]);
        $csrLagos = $this->makeCsr($this->lagos, $asm);
        $csrOgun = $this->makeCsr($this->ogun);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(EditUser::class, ['record' => $asm->id])
            ->fillForm([
                'name' => $asm->name,
                'email' => $asm->email,
                'password' => 'secret-password',
                'role' => 'area_sales_manager',
                'regional_manager_id' => $this->regionalManager->id,
                'assignedStates' => [$this->ogun->id],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($csrLagos->fresh()->area_sales_manager_id);
        $this->assertSame($asm->id, $csrOgun->fresh()->area_sales_manager_id);
    }

    public function test_removing_a_state_reassigns_csrs_to_another_unique_covering_asm(): void
    {
        $asmOne = $this->makeAsm([$this->lagos, $this->ogun]);
        $asmTwo = $this->makeAsm([$this->lagos]);
        $csr = $this->makeCsr($this->lagos, $asmOne);

        $asmOne->assignedStates()->sync([$this->ogun->id]);
        CsrAsmAssignmentService::syncForAsm($asmOne->fresh('assignedStates'));

        $this->assertSame($asmTwo->id, $csr->fresh()->area_sales_manager_id);
    }

    public function test_multiple_asms_covering_a_state_require_supervisor_assignment(): void
    {
        $asmOne = $this->makeAsm([$this->lagos]);
        $asmTwo = $this->makeAsm([$this->lagos]);
        $csr = $this->makeCsr($this->lagos);

        $this->assertFalse(CsrAsmAssignmentService::assignForCsr($csr->fresh()));
        $this->assertNull($csr->fresh()->area_sales_manager_id);

        CsrAsmAssignmentService::assignBySupervisor(
            $csr->fresh(),
            $asmOne->id,
            User::factory()->supervisor()->create(),
        );

        $this->assertSame($asmOne->id, $csr->fresh()->area_sales_manager_id);

        CsrAsmAssignmentService::syncForAsm($asmTwo);
        $this->assertSame($asmOne->id, $csr->fresh()->area_sales_manager_id);
    }

    public function test_national_supervisor_can_assign_csr_to_an_asm_through_the_widget(): void
    {
        $asmOne = $this->makeAsm([$this->lagos]);
        $this->makeAsm([$this->lagos]);
        $csr = $this->makeCsr($this->lagos);
        $supervisor = User::factory()->supervisor()->create();

        $this->actingAs($supervisor);

        Livewire::test(SupervisorCsrListWidget::class)
            ->assertTableActionVisible('assignAsm', $csr->id)
            ->callTableAction('assignAsm', $csr->id, [
                'area_sales_manager_id' => $asmOne->id,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame($asmOne->id, $csr->fresh()->area_sales_manager_id);
    }

    public function test_state_supervisor_can_assign_csr_in_their_state_only(): void
    {
        $asmLagos = $this->makeAsm([$this->lagos]);
        $asmOgun = $this->makeAsm([$this->ogun]);
        $csrLagos = $this->makeCsr($this->lagos);
        $csrOgun = $this->makeCsr($this->ogun);
        $supervisor = User::factory()->stateSupervisor()->create([
            'state_id' => $this->lagos->id,
        ]);

        $this->actingAs($supervisor);

        Livewire::test(SupervisorCsrListWidget::class)
            ->assertCanSeeTableRecords([$csrLagos])
            ->assertCanNotSeeTableRecords([$csrOgun])
            ->callTableAction('assignAsm', $csrLagos->id, [
                'area_sales_manager_id' => $asmLagos->id,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame($asmLagos->id, $csrLagos->fresh()->area_sales_manager_id);

        $this->expectException(ValidationException::class);

        CsrAsmAssignmentService::assignBySupervisor($csrOgun, $asmOgun->id, $supervisor);
    }

    public function test_asm_cannot_use_the_supervisor_assignment_action(): void
    {
        $asm = $this->makeAsm([$this->lagos]);
        $csr = $this->makeCsr($this->lagos, $asm);

        $this->actingAs($asm);

        Livewire::test(SupervisorCsrListWidget::class)
            ->assertTableActionHidden('assignAsm', $csr->id);
    }

    public function test_assigning_an_asm_that_does_not_cover_the_csr_state_is_rejected(): void
    {
        $asmOgun = $this->makeAsm([$this->ogun]);
        $csrLagos = $this->makeCsr($this->lagos);

        $this->expectException(ValidationException::class);

        CsrAsmAssignmentService::assignBySupervisor(
            $csrLagos,
            $asmOgun->id,
            User::factory()->supervisor()->create(),
        );
    }

    public function test_state_change_auto_fills_unique_asm_in_the_user_form(): void
    {
        $asm = $this->makeAsm([$this->lagos]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Auto Assigned CSR',
                'email' => 'auto-assigned-csr@example.com',
                'password' => 'secret-password',
                'role' => 'community_sales_representative',
            ])
            ->set('data.state_id', $this->lagos->id)
            ->assertSet('data.area_sales_manager_id', $asm->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'auto-assigned-csr@example.com',
            'area_sales_manager_id' => $asm->id,
        ]);
    }

    public function test_sales_hierarchy_preparation_auto_assigns_unique_asm_for_csr(): void
    {
        $asm = $this->makeAsm([$this->lagos]);

        $prepared = SalesHierarchyService::prepare([
            'role' => 'community_sales_representative',
            'state_id' => $this->lagos->id,
        ], User::factory()->admin()->create());

        $this->assertSame($asm->id, $prepared['area_sales_manager_id']);
    }

    public function test_asm_can_see_auto_assigned_csr_and_their_sales_activity(): void
    {
        $asm = $this->makeAsm([$this->lagos]);
        $csr = $this->makeCsr($this->lagos);

        CsrAsmAssignmentService::syncForAsm($asm);
        $csr->refresh();

        $this->assertSame($asm->id, $csr->area_sales_manager_id);

        $sale = SalesRecord::factory()->create([
            'agent_id' => $csr->id,
            'agent_type' => 'community_sales_representative',
            'sales_region_id' => $this->south->id,
            'state_id' => $this->lagos->id,
            'created_at' => now(),
        ]);

        $this->actingAs($asm);

        Livewire::test(SupervisorCsrListWidget::class)
            ->assertCanSeeTableRecords([$csr]);

        Livewire::test(SupervisorSalesRecordsWidget::class)
            ->assertCanSeeTableRecords([$sale]);
    }

    public function test_sync_command_backfills_eligible_unassigned_csrs(): void
    {
        $asm = $this->makeAsm([$this->lagos]);
        $csr = $this->makeCsr($this->lagos);

        $this->artisan('csrs:sync-asms')->assertSuccessful();

        $this->assertSame($asm->id, $csr->fresh()->area_sales_manager_id);
    }

    /**
     * @param  array<int, State>  $states
     */
    private function makeAsm(array $states): User
    {
        $asm = User::factory()->areaSalesManager()->create([
            'regional_manager_id' => $this->regionalManager->id,
            'sales_region_id' => $this->south->id,
            'is_active' => true,
        ]);

        $asm->assignedStates()->sync(collect($states)->pluck('id')->all());

        return $asm;
    }

    private function makeCsr(State $state, ?User $asm = null): User
    {
        return User::factory()->communitySalesRepresentative()->create([
            'state_id' => $state->id,
            'sales_region_id' => $this->south->id,
            'area_sales_manager_id' => $asm?->id,
        ]);
    }
}
