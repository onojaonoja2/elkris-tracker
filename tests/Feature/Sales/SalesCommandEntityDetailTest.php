<?php

namespace Tests\Feature\Sales;

use App\Enums\SalesTargetScope;
use App\Filament\Pages\SalesCommand;
use App\Models\AgentStock;
use App\Models\Customer;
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

class SalesCommandEntityDetailTest extends TestCase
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

    public function test_csr_detail_shows_stock_sales_target_and_progress(): void
    {
        $this->createTarget(SalesTargetScope::Csr, userId: $this->csr->id, amount: 100_000);
        $this->createSale($this->csr, 5_000);
        AgentStock::factory()->create([
            'user_id' => $this->csr->id,
            'product_name' => 'Ora herbal mix',
            'grammage' => 100,
            'quantity' => 30,
        ]);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('openEntityDetail', 'user', $this->csr->id)
            ->assertSee('Community Sales Representative')
            ->assertSee('Stock on hand')
            ->assertSee('Current Period Progress')
            ->assertSee('Recent Sales')
            ->assertSee('₦5,000.00')
            ->assertSee('Ora herbal mix');
    }

    public function test_asm_detail_aggregates_team_sales_stock_and_csrs(): void
    {
        $this->createSale($this->csr, 7_500);
        AgentStock::factory()->create([
            'user_id' => $this->csr->id,
            'quantity' => 12,
        ]);
        $this->createTarget(SalesTargetScope::Asm, userId: $this->asm->id, amount: 50_000);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('openEntityDetail', 'user', $this->asm->id)
            ->assertSee('Area Sales Manager')
            ->assertSee('Team sales (selected period)')
            ->assertSee('Team stock')
            ->assertSee('CSRs')
            ->assertSee($this->csr->name);
    }

    public function test_merchandiser_detail_shows_assignment_customers_and_stock(): void
    {
        $merchandiser = User::factory()->merchandiser()->create([
            'name' => 'Lagos Merchandiser',
            'state_id' => $this->lagos->id,
        ]);

        $this->createSale($merchandiser, 4_000);
        AgentStock::factory()->create([
            'user_id' => $merchandiser->id,
            'quantity' => 8,
        ]);
        Customer::factory()->create(['agent_id' => $merchandiser->id]);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('openEntityDetail', 'user', $merchandiser->id)
            ->assertSee('Merchandiser')
            ->assertSee('Assignment')
            ->assertSee('Customers')
            ->assertSee('Stock on hand')
            ->assertSee('₦4,000.00');
    }

    public function test_region_detail_shows_regional_manager_asms_and_totals(): void
    {
        $this->createSale($this->csr, 6_000);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('openEntityDetail', 'region', $this->south->id)
            ->assertSee($this->south->name)
            ->assertSee('Regional Manager')
            ->assertSee($this->regionalManager->name)
            ->assertSee($this->asm->name);
    }

    public function test_regional_manager_detail_shows_region_team(): void
    {
        $this->createSale($this->csr, 6_000);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('openEntityDetail', 'user', $this->regionalManager->id)
            ->assertSee('Regional Manager')
            ->assertSee($this->regionalManager->name)
            ->assertSee($this->south->name)
            ->assertSee($this->asm->name);
    }

    public function test_team_rows_can_replace_the_open_detail_modal(): void
    {
        $this->createSale($this->csr, 2_000);

        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('openEntityDetail', 'user', $this->asm->id)
            ->assertSee($this->csr->name)
            ->call('openEntityDetail', 'user', $this->csr->id)
            ->assertSee('Community Sales Representative')
            ->assertSee('Current Period Progress');
    }

    public function test_entity_detail_rejects_a_user_outside_the_viewer_scope(): void
    {
        $northCsr = User::factory()->communitySalesRepresentative()->create([
            'name' => 'Kogi CSR',
            'state_id' => $this->kogi->id,
        ]);

        $this->actingAs($this->regionalManager);

        Livewire::test(SalesCommand::class)
            ->call('openEntityDetail', 'user', $northCsr->id)
            ->assertForbidden();
    }

    public function test_entity_detail_can_be_closed(): void
    {
        $this->actingAs($this->manager);

        Livewire::test(SalesCommand::class)
            ->call('openEntityDetail', 'user', $this->csr->id)
            ->assertSee('Current Period Progress')
            ->call('closeEntityDetail')
            ->assertSet('detailType', null)
            ->assertSet('detailId', null)
            ->assertDontSee('Current Period Progress');
    }

    private function createTarget(
        SalesTargetScope $scope,
        ?int $regionId = null,
        ?int $stateId = null,
        ?int $userId = null,
        float $amount = 100_000,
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
        ], $this->manager);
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
