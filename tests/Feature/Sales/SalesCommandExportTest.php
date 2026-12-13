<?php

namespace Tests\Feature\Sales;

use App\Enums\SalesTargetScope;
use App\Filament\Pages\SalesCommand;
use App\Models\Region;
use App\Models\SalesRegion;
use App\Models\SalesTarget;
use App\Models\State;
use App\Models\User;
use App\Services\SalesCommandExportService;
use App\Services\SalesTargetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SalesCommandExportTest extends TestCase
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
    }

    public function test_filtered_csr_view_downloads_as_csv_and_xlsx(): void
    {
        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('setTab', 'csrs')
            ->set('filterStateId', $this->lagos->id)
            ->call('exportCurrentView', 'csv')
            ->assertFileDownloaded();

        Livewire::test(SalesCommand::class)
            ->call('setTab', 'csrs')
            ->set('filterStateId', $this->lagos->id)
            ->call('exportCurrentView', 'xlsx')
            ->assertFileDownloaded();
    }

    public function test_csr_export_section_uses_filtered_rows_and_progress_columns(): void
    {
        User::factory()->communitySalesRepresentative()->create([
            'name' => 'Kogi CSR',
            'state_id' => $this->kogi->id,
        ]);

        $this->actingAs($this->manager);

        $component = Livewire::test(SalesCommand::class)
            ->call('setTab', 'csrs')
            ->set('filterStateId', $this->lagos->id);

        $section = SalesCommandExportService::csrSection($component->instance()->csrRows());

        $this->assertContains('Daily Target (NGN)', $section['headers']);
        $this->assertContains('Weekly %', $section['headers']);
        $this->assertContains('Monthly Actual (NGN)', $section['headers']);
        $this->assertCount(1, $section['rows']);
        $this->assertSame('Lagos CSR', $section['rows'][0][0]);
    }

    public function test_target_export_section_includes_progress_columns(): void
    {
        $this->createTarget(SalesTargetScope::Csr, userId: $this->csr->id, amount: 150_000);

        $this->actingAs($this->manager);

        $component = Livewire::test(SalesCommand::class)->call('setTab', 'targets');

        $section = SalesCommandExportService::targetSection($component->instance()->targetProgressRows());

        $this->assertContains('Scope', $section['headers']);
        $this->assertContains('Daily Target (NGN)', $section['headers']);
        $this->assertContains('Monthly %', $section['headers']);
        $this->assertCount(1, $section['rows']);
        $this->assertSame('CSR', $section['rows'][0][0]);
        $this->assertSame('150000.00', $section['rows'][0][3]);
    }

    public function test_pending_target_export_section_uses_pending_targets(): void
    {
        $this->createTarget(SalesTargetScope::State, stateId: $this->lagos->id, amount: 100_000);
        $pending = $this->createTarget(
            SalesTargetScope::State,
            stateId: $this->lagos->id,
            amount: 120_000,
            actor: $this->regionalManager,
        );

        $this->assertSame('pending_approval', $pending->status->value);

        $this->actingAs($this->manager);

        $component = Livewire::test(SalesCommand::class)->call('setTab', 'targets');
        $pendingTargets = $component->instance()->pendingTargets();

        $this->assertNotEmpty($pendingTargets);

        $section = SalesCommandExportService::pendingTargetSection($pendingTargets);

        $this->assertContains('Pending Master Approval', [$section['title']]);
        $this->assertCount(1, $section['rows']);
        $this->assertSame('120000.00', $section['rows'][0][3]);
    }

    public function test_breakdown_export_section_contains_all_periods(): void
    {
        $this->createTarget(SalesTargetScope::State, stateId: $this->lagos->id, amount: 90_000);

        $this->actingAs($this->manager);

        $component = Livewire::test(SalesCommand::class)->call('setTab', 'breakdown');
        $sections = SalesCommandExportService::breakdownSections($component->instance()->targetBreakdown());

        $this->assertSame(
            ['Daily Breakdown', 'Weekly Breakdown', 'Monthly Breakdown'],
            array_column($sections, 'title'),
        );
        $this->assertContains('Attainment', $sections[0]['headers']);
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
}
