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
use App\Services\SalesTargetBreakdownService;
use App\Services\SalesTargetService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SalesTargetBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private User $csr;

    private SalesTarget $target;

    private State $lagos;

    protected function setUp(): void
    {
        parent::setUp();

        $south = SalesRegion::query()->where('code', 'SOUTH')->firstOrFail();
        $region = Region::create(['name' => 'South West', 'code' => 'SW']);
        $this->lagos = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
            'sales_region_id' => $south->id,
        ]);

        $this->csr = User::factory()->communitySalesRepresentative()->create([
            'state_id' => $this->lagos->id,
        ]);

        $manager = User::factory()->manager()->create();

        $this->target = SalesTargetService::create([
            'scope_type' => SalesTargetScope::Csr->value,
            'user_id' => $this->csr->id,
            'period_type' => 'monthly',
            'period_start' => '2026-04-01',
            'period_end' => '2026-04-30',
            'target_amount' => 300000,
        ], $manager);

        $this->sale('2026-04-01', 10000);
        $this->sale('2026-04-02', 25000);
        $this->sale('2026-04-15', 50000);
        $this->sale('2026-04-30', 15000);
        $this->sale('2026-04-03', 99999, 'rejected');
    }

    public function test_daily_weekly_and_monthly_buckets_are_prorated_from_the_monthly_target(): void
    {
        $breakdown = SalesTargetBreakdownService::breakdown(
            $this->target,
            Carbon::parse('2026-04-01'),
            Carbon::parse('2026-04-30'),
            $this->salesQuery(),
        );

        $this->assertCount(30, $breakdown['daily']);
        $this->assertCount(1, $breakdown['monthly']);

        $firstDay = $breakdown['daily']->first();
        $this->assertEqualsWithDelta(10000, $firstDay->target, 0.01);
        $this->assertEqualsWithDelta(10000, $firstDay->actual, 0.01);
        $this->assertEqualsWithDelta(100, $firstDay->attainment, 0.1);

        $month = $breakdown['monthly']->first();
        $this->assertEqualsWithDelta(300000, $month->target, 0.01);
        $this->assertEqualsWithDelta(100000, $month->actual, 0.01);

        $weeklyTargetTotal = $breakdown['weekly']->sum(fn (object $row): float => (float) $row->target);
        $this->assertEqualsWithDelta(300000, $weeklyTargetTotal, 0.01);
    }

    public function test_partial_date_range_only_counts_the_overlapping_days(): void
    {
        $breakdown = SalesTargetBreakdownService::breakdown(
            $this->target,
            Carbon::parse('2026-04-10'),
            Carbon::parse('2026-04-15'),
            $this->salesQuery(),
        );

        $this->assertCount(6, $breakdown['daily']);
        $this->assertEqualsWithDelta(10000, $breakdown['daily']->first()->target, 0.01);
        $this->assertEqualsWithDelta(50000, $breakdown['daily']->last()->actual, 0.01);
    }

    public function test_asm_can_open_the_breakdown_for_their_target_and_state_scope(): void
    {
        $asm = User::factory()->areaSalesManager()->create([
            'sales_region_id' => $this->lagos->sales_region_id,
        ]);
        $asm->assignedStates()->attach($this->lagos);
        $manager = User::factory()->manager()->create();

        SalesTargetService::create([
            'scope_type' => SalesTargetScope::Asm->value,
            'user_id' => $asm->id,
            'period_type' => 'monthly',
            'period_start' => '2026-04-01',
            'period_end' => '2026-04-30',
            'target_amount' => 200000,
        ], $manager);

        SalesTargetService::create([
            'scope_type' => SalesTargetScope::State->value,
            'state_id' => $this->lagos->id,
            'period_type' => 'monthly',
            'period_start' => '2026-04-01',
            'period_end' => '2026-04-30',
            'target_amount' => 400000,
        ], $manager);

        $this->actingAs($asm);

        Livewire::test(SalesCommand::class)
            ->set('tab', 'breakdown')
            ->assertSee('Target Breakdown')
            ->assertSee('Daily Breakdown')
            ->assertSee('Weekly Breakdown')
            ->assertSee('Monthly Breakdown')
            ->set('targetContext', 'state-'.$this->lagos->id)
            ->assertSee('State: Lagos');
    }

    public function test_state_supervisor_gets_the_breakdown_for_their_state(): void
    {
        $supervisor = User::factory()->stateSupervisor()->create([
            'state_id' => $this->lagos->id,
        ]);

        $this->actingAs($supervisor);

        Livewire::test(SalesCommand::class)
            ->assertSee('State Overview')
            ->assertSee('Target Breakdown')
            ->assertSee('Targets')
            ->set('tab', 'breakdown')
            ->assertSee('Daily Breakdown');
    }

    public function test_missing_target_still_returns_actuals(): void
    {
        $breakdown = SalesTargetBreakdownService::breakdown(
            null,
            Carbon::parse('2026-04-01'),
            Carbon::parse('2026-04-30'),
            $this->salesQuery(),
        );

        $this->assertNull($breakdown['monthly']->first()->target);
        $this->assertEqualsWithDelta(100000, $breakdown['monthly']->first()->actual, 0.01);
    }

    private function sale(string $date, float $value, string $status = 'approved'): void
    {
        SalesRecord::factory()->create([
            'agent_id' => $this->csr->id,
            'status' => $status,
            'total_value' => $value,
            'created_at' => Carbon::parse($date.' 10:00:00'),
        ]);
    }

    private function salesQuery(): Builder
    {
        return SalesRecord::query()
            ->where('agent_id', $this->csr->id)
            ->where('status', '!=', 'rejected');
    }
}
