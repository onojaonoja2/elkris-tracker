<?php

namespace Tests\Feature\Sales;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Region;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SalesHierarchyTest extends TestCase
{
    use RefreshDatabase;

    private SalesRegion $south;

    private State $lagos;

    private User $regionalManager;

    private User $asm;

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
    }

    public function test_regional_manager_can_create_an_asm_in_their_region(): void
    {
        $this->actingAs($this->regionalManager);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'New ASM',
                'email' => 'new-asm@example.com',
                'password' => 'secret-password',
                'role' => 'area_sales_manager',
                'assignedStates' => [$this->lagos->id],
            ])
            ->assertSet('data.assignedStates', [$this->lagos->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'new-asm@example.com',
            'role' => 'area_sales_manager',
            'regional_manager_id' => $this->regionalManager->id,
            'sales_region_id' => $this->south->id,
        ]);

        $this->assertDatabaseHas('area_sales_manager_states', [
            'state_id' => $this->lagos->id,
        ]);
    }

    public function test_asm_can_create_a_csr_in_an_assigned_state(): void
    {
        $this->asm = User::factory()->areaSalesManager()->create([
            'regional_manager_id' => $this->regionalManager->id,
            'sales_region_id' => $this->south->id,
        ]);
        $this->asm->assignedStates()->attach($this->lagos);

        $this->actingAs($this->asm);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'New CSR',
                'email' => 'new-csr@example.com',
                'password' => 'secret-password',
                'role' => 'community_sales_representative',
                'state_id' => $this->lagos->id,
                'assigned_cities' => ['Lagos'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'new-csr@example.com',
            'role' => 'community_sales_representative',
            'state_id' => $this->lagos->id,
            'area_sales_manager_id' => $this->asm->id,
            'sales_region_id' => $this->south->id,
        ]);
    }

    public function test_regional_manager_can_reassign_a_csr_between_their_asms(): void
    {
        $this->asm = User::factory()->areaSalesManager()->create([
            'regional_manager_id' => $this->regionalManager->id,
            'sales_region_id' => $this->south->id,
        ]);
        $this->asm->assignedStates()->attach($this->lagos);

        $csr = User::factory()->communitySalesRepresentative()->create([
            'state_id' => $this->lagos->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);

        $this->actingAs($this->regionalManager);

        Livewire::test(EditUser::class, ['record' => $csr->id])
            ->fillForm([
                'name' => $csr->name,
                'email' => $csr->email,
                'password' => 'secret-password',
                'role' => 'community_sales_representative',
                'state_id' => $this->lagos->id,
                'area_sales_manager_id' => $this->asm->id,
                'assigned_cities' => ['Lagos'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', [
            'id' => $csr->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);
    }

    public function test_state_supervisor_can_create_a_csr_in_their_state(): void
    {
        $this->asm = User::factory()->areaSalesManager()->create([
            'regional_manager_id' => $this->regionalManager->id,
            'sales_region_id' => $this->south->id,
        ]);
        $this->asm->assignedStates()->attach($this->lagos);

        $supervisor = User::factory()->stateSupervisor()->create([
            'state_id' => $this->lagos->id,
        ]);

        $this->actingAs($supervisor);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Supervisor CSR',
                'email' => 'supervisor-csr@example.com',
                'password' => 'secret-password',
                'role' => 'community_sales_representative',
                'state_id' => $this->lagos->id,
                'area_sales_manager_id' => $this->asm->id,
                'assigned_cities' => ['Lagos'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'supervisor-csr@example.com',
            'role' => 'community_sales_representative',
            'state_id' => $this->lagos->id,
            'area_sales_manager_id' => $this->asm->id,
        ]);
    }
}
