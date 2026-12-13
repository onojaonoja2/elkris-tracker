<?php

namespace Tests\Feature\Sales;

use App\Filament\Resources\SalesRecords\Pages\ListSalesRecords;
use App\Models\Region;
use App\Models\SalesRecord;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SalesRecordScopeTest extends TestCase
{
    use RefreshDatabase;

    private SalesRegion $south;

    private SalesRegion $north;

    private State $lagos;

    private State $kogi;

    private User $regionalManager;

    private User $asm;

    private User $csr;

    private SalesRecord $regionalRecord;

    private SalesRecord $otherRecord;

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

        $this->regionalManager = User::factory()->regionalManager()->create([
            'sales_region_id' => $this->south->id,
        ]);
        $this->asm = User::factory()->areaSalesManager()->create([
            'regional_manager_id' => $this->regionalManager->id,
            'sales_region_id' => $this->south->id,
        ]);
        $this->asm->assignedStates()->attach($this->lagos);

        $this->csr = User::factory()->communitySalesRepresentative()->create([
            'name' => 'Scoped CSR',
            'state_id' => $this->lagos->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);

        $otherAsm = User::factory()->areaSalesManager()->create([
            'sales_region_id' => $this->north->id,
        ]);
        $otherCsr = User::factory()->communitySalesRepresentative()->create([
            'name' => 'Other CSR',
            'state_id' => $this->kogi->id,
            'area_sales_manager_id' => $otherAsm->id,
        ]);

        $this->regionalRecord = SalesRecord::factory()->approved()->create([
            'agent_id' => $this->csr->id,
            'total_value' => 10000,
        ]);
        $this->otherRecord = SalesRecord::factory()->approved()->create([
            'agent_id' => $otherCsr->id,
            'total_value' => 20000,
        ]);
    }

    public function test_regional_manager_sees_only_sales_records_in_the_region(): void
    {
        $this->actingAs($this->regionalManager);

        Livewire::test(ListSalesRecords::class)
            ->assertCanSeeTableRecords([$this->regionalRecord])
            ->assertCanNotSeeTableRecords([$this->otherRecord]);
    }

    public function test_area_sales_manager_sees_only_records_for_their_csrs(): void
    {
        $this->actingAs($this->asm);

        Livewire::test(ListSalesRecords::class)
            ->assertCanSeeTableRecords([$this->regionalRecord])
            ->assertCanNotSeeTableRecords([$this->otherRecord]);
    }

    public function test_state_supervisor_sees_only_records_in_their_state(): void
    {
        $supervisor = User::factory()->stateSupervisor()->create([
            'state_id' => $this->lagos->id,
        ]);

        $this->actingAs($supervisor);

        Livewire::test(ListSalesRecords::class)
            ->assertCanSeeTableRecords([$this->regionalRecord])
            ->assertCanNotSeeTableRecords([$this->otherRecord]);
    }

    public function test_regional_manager_can_filter_records_by_agent_role(): void
    {
        $merchandiser = User::factory()->merchandiser()->create([
            'name' => 'Scoped Merchandiser',
            'state_id' => $this->lagos->id,
        ]);
        $merchandiserRecord = SalesRecord::factory()->approved()->create([
            'agent_id' => $merchandiser->id,
            'agent_type' => 'merchandiser',
            'total_value' => 15000,
        ]);

        $this->actingAs($this->regionalManager);

        Livewire::test(ListSalesRecords::class)
            ->filterTable('agent_role', 'merchandiser')
            ->assertCanSeeTableRecords([$merchandiserRecord])
            ->assertCanNotSeeTableRecords([$this->regionalRecord]);
    }
}
