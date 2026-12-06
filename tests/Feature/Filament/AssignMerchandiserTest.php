<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Merchandisers\MerchandiserAssignmentResource;
use App\Filament\Resources\Merchandisers\Pages\ListMerchandiserAssignments;
use App\Models\Distributor;
use App\Models\Region;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AssignMerchandiserTest extends TestCase
{
    use RefreshDatabase;

    private State $lagos;

    private State $kano;

    protected function setUp(): void
    {
        parent::setUp();

        $region = Region::create(['name' => 'Test Region', 'code' => 'TR']);

        $this->lagos = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
        ]);

        $this->kano = State::create([
            'name' => 'Kano',
            'code' => 'NG-KN',
            'region_id' => $region->id,
        ]);
    }

    public function test_authorized_roles_can_open_the_assignment_page(): void
    {
        foreach ([
            User::factory()->admin()->create(),
            User::factory()->manager()->create(),
            User::factory()->nationalSupervisor()->create(),
        ] as $user) {
            $this->actingAs($user);
            $this->assertTrue(MerchandiserAssignmentResource::canViewAny());
        }

        $this->actingAs(User::factory()->communitySalesRepresentative()->create());
        $this->assertFalse(MerchandiserAssignmentResource::canViewAny());
    }

    public function test_admin_can_assign_a_merchandiser_to_a_distributor(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::factory()->create(['state_id' => $this->lagos->id]);
        $merchandiser = User::factory()->merchandiser()->create(['state_id' => $this->lagos->id]);

        $this->actingAs($admin);

        Livewire::test(ListMerchandiserAssignments::class)
            ->assertCanSeeTableRecords([$merchandiser])
            ->callTableAction('assign', $merchandiser->id, data: [
                'assignment_type' => 'distributor',
                'distributor_id' => $distributor->id,
            ])
            ->assertNotified();

        $merchandiser->refresh();

        $this->assertSame($distributor->id, $merchandiser->distributor_id);
        $this->assertNull($merchandiser->merchandiser_team_lead_id);
    }

    public function test_admin_can_assign_a_merchandiser_to_a_team_lead(): void
    {
        $admin = User::factory()->admin()->create();
        $lead = User::factory()->lead()->create(['state_id' => $this->lagos->id]);
        $merchandiser = User::factory()->merchandiser()->create(['state_id' => $this->lagos->id]);

        $this->actingAs($admin);

        Livewire::test(ListMerchandiserAssignments::class)
            ->callTableAction('assign', $merchandiser->id, data: [
                'assignment_type' => 'team_lead',
                'team_lead_id' => $lead->id,
            ])
            ->assertNotified();

        $merchandiser->refresh();

        $this->assertSame($lead->id, $merchandiser->merchandiser_team_lead_id);
        $this->assertNull($merchandiser->distributor_id);
    }

    public function test_reassigning_clears_the_previous_assignment(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::factory()->create(['state_id' => $this->lagos->id]);
        $lead = User::factory()->lead()->create(['state_id' => $this->lagos->id]);
        $merchandiser = User::factory()->merchandiser()->create([
            'state_id' => $this->lagos->id,
            'distributor_id' => $distributor->id,
        ]);

        $this->actingAs($admin);

        Livewire::test(ListMerchandiserAssignments::class)
            ->callTableAction('assign', $merchandiser->id, data: [
                'assignment_type' => 'team_lead',
                'team_lead_id' => $lead->id,
            ])
            ->assertNotified();

        $merchandiser->refresh();

        $this->assertNull($merchandiser->distributor_id);
        $this->assertSame($lead->id, $merchandiser->merchandiser_team_lead_id);
    }

    public function test_admin_can_unassign_a_merchandiser(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::factory()->create(['state_id' => $this->lagos->id]);
        $merchandiser = User::factory()->merchandiser()->create([
            'state_id' => $this->lagos->id,
            'distributor_id' => $distributor->id,
        ]);

        $this->actingAs($admin);

        Livewire::test(ListMerchandiserAssignments::class)
            ->callTableAction('unassign', $merchandiser->id)
            ->assertNotified();

        $merchandiser->refresh();

        $this->assertNull($merchandiser->distributor_id);
        $this->assertNull($merchandiser->merchandiser_team_lead_id);
    }

    public function test_team_lead_can_assign_an_unassigned_merchandiser_to_themselves(): void
    {
        $lead = User::factory()->lead()->create(['state_id' => $this->lagos->id]);
        $merchandiser = User::factory()->merchandiser()->create(['state_id' => $this->lagos->id]);

        $this->actingAs($lead);

        Livewire::test(ListMerchandiserAssignments::class)
            ->callTableAction('assign', $merchandiser->id, data: [
                'assignment_type' => 'team_lead',
                'team_lead_id' => $lead->id,
            ])
            ->assertNotified();

        $this->assertSame($lead->id, $merchandiser->fresh()->merchandiser_team_lead_id);
    }

    public function test_team_lead_cannot_assign_a_merchandiser_to_a_distributor(): void
    {
        $lead = User::factory()->lead()->create(['state_id' => $this->lagos->id]);
        $distributor = Distributor::factory()->create(['state_id' => $this->lagos->id]);
        $merchandiser = User::factory()->merchandiser()->create(['state_id' => $this->lagos->id]);

        $this->actingAs($lead);

        Livewire::test(ListMerchandiserAssignments::class)
            ->callTableAction('assign', $merchandiser->id, data: [
                'assignment_type' => 'distributor',
                'distributor_id' => $distributor->id,
            ]);

        $this->assertNull($merchandiser->fresh()->distributor_id);
    }

    public function test_state_supervisor_only_sees_merchandisers_in_their_state(): void
    {
        $supervisor = User::factory()->stateSupervisor()->create(['state_id' => $this->lagos->id]);
        $lagosMerchandiser = User::factory()->merchandiser()->create(['state_id' => $this->lagos->id]);
        $kanoMerchandiser = User::factory()->merchandiser()->create(['state_id' => $this->kano->id]);

        $this->actingAs($supervisor);

        Livewire::test(ListMerchandiserAssignments::class)
            ->assertCanSeeTableRecords([$lagosMerchandiser])
            ->assertCanNotSeeTableRecords([$kanoMerchandiser]);
    }

    public function test_team_lead_sees_unassigned_merchandisers_in_their_state_and_their_own(): void
    {
        $lead = User::factory()->lead()->create(['state_id' => $this->lagos->id]);
        $unassigned = User::factory()->merchandiser()->create(['state_id' => $this->lagos->id]);
        $assignedToLead = User::factory()->merchandiser()->create([
            'state_id' => $this->lagos->id,
            'merchandiser_team_lead_id' => $lead->id,
        ]);
        $assignedToDistributor = User::factory()->merchandiser()->create([
            'state_id' => $this->lagos->id,
            'distributor_id' => Distributor::factory()->create()->id,
        ]);

        $this->actingAs($lead);

        Livewire::test(ListMerchandiserAssignments::class)
            ->assertCanSeeTableRecords([$unassigned, $assignedToLead])
            ->assertCanNotSeeTableRecords([$assignedToDistributor]);
    }
}
