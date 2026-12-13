<?php

namespace Tests\Feature\Sales;

use App\Enums\SalesTargetScope;
use App\Filament\Pages\SalesCommand;
use App\Models\Region;
use App\Models\SalesRecord;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\User;
use App\Services\SalesTargetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SalesTargetProgressTest extends TestCase
{
    use RefreshDatabase;

    private SalesRegion $salesRegion;

    private State $state;

    private User $manager;

    private User $regionalManager;

    private User $asm;

    private User $csr;

    private User $merchandiser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->salesRegion = SalesRegion::query()->where('code', 'SOUTH')->firstOrFail();
        $region = Region::create(['name' => 'Progress Region', 'code' => 'PR']);

        $this->state = State::create([
            'name' => 'Progress State',
            'code' => 'NG-PS',
            'region_id' => $region->id,
            'sales_region_id' => $this->salesRegion->id,
        ]);

        $this->manager = User::factory()->manager()->create();
        $this->regionalManager = User::factory()->regionalManager()->create([
            'sales_region_id' => $this->salesRegion->id,
        ]);
        $this->asm = User::factory()->areaSalesManager()->create([
            'regional_manager_id' => $this->regionalManager->id,
            'sales_region_id' => $this->salesRegion->id,
        ]);
        $this->asm->assignedStates()->attach($this->state);
        $this->csr = User::factory()->communitySalesRepresentative()->create([
            'state_id' => $this->state->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);
        $this->merchandiser = User::factory()->merchandiser()->create([
            'state_id' => $this->state->id,
        ]);
    }

    public function test_sales_command_rows_include_daily_weekly_and_monthly_target_progress(): void
    {
        $this->createCurrentMonthTargets(310000);
        $this->recordSale($this->csr, 10000);
        $this->recordSale($this->merchandiser, 5000);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)->assertOk();

        $page = Livewire::test(SalesCommand::class)->instance();

        $region = $page->regionRows()->firstWhere('name', $this->salesRegion->name);
        $state = $page->stateRows()->firstWhere('name', $this->state->name);
        $asm = $page->asmRows()->firstWhere('name', $this->asm->name);
        $csr = $page->csrRows()->firstWhere('name', $this->csr->name);
        $merchandiser = $page->merchandiserRows()->firstWhere('name', $this->merchandiser->name);

        foreach ([$region, $state, $asm, $csr, $merchandiser] as $row) {
            $this->assertNotNull($row, 'A progress row was not returned.');
            $this->assertArrayHasKey('daily', $row->progress);
            $this->assertArrayHasKey('weekly', $row->progress);
            $this->assertArrayHasKey('monthly', $row->progress);
            $this->assertNotNull($row->progress['daily']->target);
            $this->assertNotNull($row->progress['weekly']->target);
            $this->assertNotNull($row->progress['monthly']->target);
        }

        $this->assertSame(10000.0, $csr->progress['daily']->actual);
        $this->assertSame(5000.0, $merchandiser->progress['daily']->actual);
        $this->assertNotNull($csr->progress['monthly']->percentage);

        $targetProgress = $page->targetProgressRows();
        $this->assertNotEmpty($targetProgress);
        $this->assertNotNull($targetProgress->first()->progress['monthly']->target);
    }

    public function test_sales_command_progress_tabs_render_without_errors(): void
    {
        $this->createCurrentMonthTargets(310000);
        $this->recordSale($this->csr, 10000);

        $this->actingAs($this->manager);

        $component = Livewire::test(SalesCommand::class)->assertOk();

        foreach (['regions', 'states', 'asms', 'csrs', 'merchandisers', 'compliance', 'stock', 'targets', 'breakdown'] as $tab) {
            $component->call('setTab', $tab)->assertOk();
        }

        $component->call('setTab', 'targets')
            ->assertSee('Targets')
            ->assertSee('Daily')
            ->assertSee('Weekly')
            ->assertSee('Monthly');
    }

    public function test_below_fifty_percent_monthly_csr_is_flagged_as_non_performing(): void
    {
        $belowTarget = User::factory()->communitySalesRepresentative()->create([
            'name' => 'Below Target CSR',
            'state_id' => $this->state->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);
        $noTarget = User::factory()->communitySalesRepresentative()->create([
            'name' => 'No Target CSR',
            'state_id' => $this->state->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);
        $onTrack = User::factory()->communitySalesRepresentative()->create([
            'name' => 'On Track CSR',
            'state_id' => $this->state->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);

        SalesTargetService::create($this->targetData(SalesTargetScope::Csr, null, $belowTarget->id, 1000000), $this->manager);
        SalesTargetService::create($this->targetData(SalesTargetScope::Csr, null, $onTrack->id, 10000), $this->manager);

        $this->recordSale($belowTarget, 10000);
        $this->recordSale($onTrack, 20000);

        $this->actingAs($this->manager);

        $page = Livewire::test(SalesCommand::class)->instance();
        $rows = $page->csrRows()->keyBy('name');

        $this->assertTrue($rows->get('Below Target CSR')->is_non_performing);
        $this->assertFalse($rows->get('No Target CSR')->is_non_performing);
        $this->assertFalse($rows->get('On Track CSR')->is_non_performing);
        $this->assertSame(
            ['Below Target CSR'],
            $page->nonPerformingCsrRows()->pluck('name')->all(),
        );
    }

    public function test_hr_rm_asm_and_supervisor_can_set_merchandiser_targets(): void
    {
        $hr = User::factory()->hr()->create();
        $stateSupervisor = User::factory()->stateSupervisor()->create([
            'state_id' => $this->state->id,
        ]);

        $merchandisers = collect(range(1, 4))->map(fn (int $index): User => User::factory()->merchandiser()->create([
            'name' => 'Merchandiser '.$index,
            'state_id' => $this->state->id,
        ]));

        foreach ([
            [$hr, $merchandisers[0]],
            [$this->regionalManager, $merchandisers[1]],
            [$this->asm, $merchandisers[2]],
            [$stateSupervisor, $merchandisers[3]],
        ] as [$actor, $merchandiser]) {
            SalesTargetService::create(
                $this->targetData(SalesTargetScope::Merchandiser, null, $merchandiser->id, 20000),
                $actor,
            );
        }

        foreach ($merchandisers as $merchandiser) {
            $this->assertDatabaseHas('sales_targets', [
                'scope_type' => SalesTargetScope::Merchandiser->value,
                'user_id' => $merchandiser->id,
                'target_amount' => 20000,
            ]);
        }
    }

    private function createCurrentMonthTargets(float $amount): void
    {
        foreach ([
            [SalesTargetScope::National, null, null],
            [SalesTargetScope::Region, $this->salesRegion->id, null],
            [SalesTargetScope::State, null, $this->state->id],
            [SalesTargetScope::Asm, null, $this->asm->id],
            [SalesTargetScope::Csr, null, $this->csr->id],
            [SalesTargetScope::Merchandiser, null, $this->merchandiser->id],
        ] as [$scope, $regionId, $userId]) {
            SalesTargetService::create([
                'scope_type' => $scope->value,
                'sales_region_id' => $regionId,
                'state_id' => $scope === SalesTargetScope::State ? $this->state->id : null,
                'user_id' => $userId,
                'period_type' => 'monthly',
                'period_start' => now()->startOfMonth()->toDateString(),
                'period_end' => now()->endOfMonth()->toDateString(),
                'target_amount' => $amount,
            ], $this->manager);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function targetData(SalesTargetScope $scope, ?int $regionId, ?int $userId, float $amount): array
    {
        return [
            'scope_type' => $scope->value,
            'sales_region_id' => $regionId,
            'state_id' => $scope === SalesTargetScope::State ? $this->state->id : null,
            'user_id' => $userId,
            'period_type' => 'monthly',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'target_amount' => $amount,
        ];
    }

    private function recordSale(User $agent, float $amount): SalesRecord
    {
        return SalesRecord::factory()->approved()->create([
            'agent_id' => $agent->id,
            'total_value' => $amount,
            'created_at' => now(),
        ]);
    }
}
