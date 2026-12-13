<?php

namespace Tests\Feature\Sales;

use App\Enums\SalesTargetScope;
use App\Filament\Pages\SalesCommand;
use App\Models\Region;
use App\Models\SalesRecord;
use App\Models\SalesRegion;
use App\Models\SalesTarget;
use App\Models\State;
use App\Models\User;
use App\Services\SalesTargetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SalesCommandFiltersTest extends TestCase
{
    use RefreshDatabase;

    private SalesRegion $south;

    private SalesRegion $north;

    private State $lagos;

    private State $kogi;

    private User $manager;

    private User $regionalManager;

    private User $asm;

    private User $csr;

    private User $merchandiser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->south = SalesRegion::query()->where('code', 'SOUTH')->firstOrFail();
        $this->north = SalesRegion::query()->where('code', 'NORTH')->firstOrFail();

        $southWest = Region::create(['name' => 'South West', 'code' => 'SW']);
        $northCentral = Region::create(['name' => 'North Central', 'code' => 'NC']);

        $this->lagos = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $southWest->id,
            'sales_region_id' => $this->south->id,
        ]);

        $this->kogi = State::create([
            'name' => 'Kogi',
            'code' => 'NG-KO',
            'region_id' => $northCentral->id,
            'sales_region_id' => $this->north->id,
        ]);

        $this->manager = User::factory()->manager()->create();
        $this->regionalManager = User::factory()->regionalManager()->create([
            'sales_region_id' => $this->south->id,
        ]);
        $this->asm = User::factory()->areaSalesManager()->create([
            'regional_manager_id' => $this->regionalManager->id,
            'sales_region_id' => $this->south->id,
        ]);
        $this->asm->assignedStates()->attach($this->lagos);

        $this->csr = User::factory()->communitySalesRepresentative()->create([
            'name' => 'Lagos CSR',
            'state_id' => $this->lagos->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);

        $this->merchandiser = User::factory()->merchandiser()->create([
            'name' => 'Lagos Merchandiser',
            'state_id' => $this->lagos->id,
        ]);
    }

    public function test_state_filter_narrows_the_csr_table(): void
    {
        $northCsr = User::factory()->communitySalesRepresentative()->create([
            'name' => 'Kogi CSR',
            'state_id' => $this->kogi->id,
        ]);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('setTab', 'csrs')
            ->set('filterStateId', $this->lagos->id)
            ->assertSee($this->csr->name)
            ->assertDontSee($northCsr->name);

        Livewire::test(SalesCommand::class)
            ->call('setTab', 'csrs')
            ->set('filterStateId', null)
            ->set('filterSearch', 'Kogi CSR')
            ->assertSee($northCsr->name)
            ->assertDontSee($this->csr->name);
    }

    public function test_reporting_and_performance_filters_use_computed_values(): void
    {
        $belowTarget = User::factory()->communitySalesRepresentative()->create([
            'name' => 'Below Target CSR',
            'state_id' => $this->lagos->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);
        $onTrack = User::factory()->communitySalesRepresentative()->create([
            'name' => 'On Track CSR',
            'state_id' => $this->lagos->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);
        $noTarget = User::factory()->communitySalesRepresentative()->create([
            'name' => 'No Target CSR',
            'state_id' => $this->lagos->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);

        $this->createTarget(SalesTargetScope::Csr, userId: $belowTarget->id, amount: 1_000_000);
        $this->createTarget(SalesTargetScope::Csr, userId: $onTrack->id, amount: 10_000);
        $this->createSale($belowTarget, 10_000);
        $this->createSale($onTrack, 20_000);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('setTab', 'csrs')
            ->set('filterPerformance', 'below_target')
            ->assertSee($belowTarget->name)
            ->assertDontSee($onTrack->name)
            ->assertDontSee($noTarget->name)
            ->set('filterPerformance', 'on_track')
            ->assertSee($onTrack->name)
            ->assertDontSee($belowTarget->name)
            ->assertDontSee($noTarget->name)
            ->set('filterPerformance', 'no_target')
            ->assertSee($noTarget->name)
            ->assertDontSee($belowTarget->name)
            ->assertDontSee($onTrack->name)
            ->set('filterPerformance', null)
            ->set('filterReporting', 'yes')
            ->assertSee($belowTarget->name)
            ->assertSee($onTrack->name)
            ->assertDontSee($noTarget->name);
    }

    public function test_merchandiser_assignment_status_and_performance_filters(): void
    {
        $teamLead = User::factory()->lead()->create();
        $teamLeadMerchandiser = User::factory()->merchandiser()->create([
            'name' => 'Team Lead Merchandiser',
            'state_id' => $this->lagos->id,
            'merchandiser_team_lead_id' => $teamLead->id,
        ]);
        $suspended = User::factory()->merchandiser()->create([
            'name' => 'Suspended Merchandiser',
            'state_id' => $this->lagos->id,
            'is_active' => false,
        ]);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('setTab', 'merchandisers')
            ->set('filterAssignment', 'team_lead')
            ->assertSee($teamLeadMerchandiser->name)
            ->assertDontSee($suspended->name)
            ->set('filterAssignment', null)
            ->set('filterStatus', 'inactive')
            ->assertSee($suspended->name)
            ->assertDontSee($teamLeadMerchandiser->name);
    }

    public function test_target_filters_apply_to_scope_and_target_holder_state(): void
    {
        $this->createTarget(SalesTargetScope::National, amount: 11_111);
        $this->createTarget(SalesTargetScope::State, stateId: $this->lagos->id, amount: 22_222);
        $this->createTarget(SalesTargetScope::Csr, userId: $this->csr->id, amount: 33_333);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('setTab', 'targets')
            ->set('filterScopeType', 'state')
            ->assertSeeHtml('₦22,222.00</td>')
            ->assertDontSeeHtml('₦11,111.00</td>')
            ->assertDontSeeHtml('₦33,333.00</td>')
            ->set('filterScopeType', null)
            ->set('filterStateId', $this->lagos->id)
            ->assertSeeHtml('₦22,222.00</td>')
            ->assertSeeHtml('₦33,333.00</td>')
            ->assertDontSeeHtml('₦11,111.00</td>');
    }

    public function test_regional_manager_filter_options_stay_inside_the_region(): void
    {
        $northCsr = User::factory()->communitySalesRepresentative()->create([
            'name' => 'Kogi CSR',
            'state_id' => $this->kogi->id,
        ]);

        $this->actingAs($this->regionalManager);

        $component = Livewire::test(SalesCommand::class)
            ->call('setTab', 'csrs')
            ->assertSee('Lagos')
            ->assertDontSee('Kogi')
            ->assertDontSee('North')
            ->set('filterStateId', $this->kogi->id)
            ->assertSet('filterStateId', null)
            ->assertDontSee($northCsr->name);

        $this->assertSame([], $component->instance()->filterRegionOptions());
    }

    public function test_breakdown_filters_narrow_the_target_scope_options(): void
    {
        $this->createTarget(SalesTargetScope::State, stateId: $this->lagos->id, amount: 22_222);
        $this->createTarget(SalesTargetScope::State, stateId: $this->kogi->id, amount: 44_444);
        $this->createTarget(SalesTargetScope::Csr, userId: $this->csr->id, amount: 33_333);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('setTab', 'breakdown')
            ->assertSee('State: Lagos')
            ->assertSee('State: Kogi')
            ->assertSee('CSR: '.$this->csr->name)
            ->set('filterStateId', $this->lagos->id)
            ->assertSee('State: Lagos')
            ->assertSee('CSR: '.$this->csr->name)
            ->assertDontSee('State: Kogi')
            ->set('filterScopeType', 'state')
            ->assertSee('State: Lagos')
            ->assertDontSee('CSR: '.$this->csr->name);
    }

    public function test_clearing_filters_restores_all_rows(): void
    {
        $northCsr = User::factory()->communitySalesRepresentative()->create([
            'name' => 'Kogi CSR',
            'state_id' => $this->kogi->id,
        ]);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('setTab', 'csrs')
            ->set('filterStateId', $this->lagos->id)
            ->assertDontSee($northCsr->name)
            ->call('resetFilters')
            ->assertSet('filterStateId', null)
            ->assertSet('filterSearch', '')
            ->assertSee($this->csr->name)
            ->assertSee($northCsr->name);
    }

    private function createTarget(
        SalesTargetScope $scope,
        ?int $regionId = null,
        ?int $stateId = null,
        ?int $userId = null,
        float $amount = 100_000,
        ?User $actor = null,
    ): SalesTarget {
        return SalesTargetService::create([
            'scope_type' => $scope->value,
            'sales_region_id' => $regionId,
            'state_id' => $stateId,
            'user_id' => $userId,
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_amount' => $amount,
        ], $actor ?? $this->manager);
    }

    private function createSale(User $agent, float $amount): SalesRecord
    {
        return SalesRecord::factory()->approved()->create([
            'agent_id' => $agent->id,
            'total_value' => $amount,
            'created_at' => now(),
        ]);
    }
}
