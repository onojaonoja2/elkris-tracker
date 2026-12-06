<?php

namespace Tests\Feature\Filament;

use App\Filament\Widgets\LeadMerchandiserWidget;
use App\Models\Distributor;
use App\Models\Region;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LeadMerchandiserWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_lead_sees_their_merchandisers_and_unassigned_merchandisers_in_their_state(): void
    {
        $region = Region::create(['name' => 'Test Region', 'code' => 'TR']);
        $lagos = State::create(['name' => 'Lagos', 'code' => 'NG-LA', 'region_id' => $region->id]);
        $kano = State::create(['name' => 'Kano', 'code' => 'NG-KN', 'region_id' => $region->id]);

        $lead = User::factory()->lead()->create(['state_id' => $lagos->id]);
        $assignedToLead = User::factory()->merchandiser()->create([
            'state_id' => $lagos->id,
            'merchandiser_team_lead_id' => $lead->id,
        ]);
        $unassigned = User::factory()->merchandiser()->create(['state_id' => $lagos->id]);
        $assignedToDistributor = User::factory()->merchandiser()->create([
            'state_id' => $lagos->id,
            'distributor_id' => Distributor::factory()->create()->id,
        ]);
        $otherState = User::factory()->merchandiser()->create(['state_id' => $kano->id]);

        $this->actingAs($lead);

        Livewire::test(LeadMerchandiserWidget::class)
            ->assertCanSeeTableRecords([$assignedToLead, $unassigned])
            ->assertCanNotSeeTableRecords([$assignedToDistributor, $otherState]);
    }

    public function test_lead_can_assign_an_unassigned_merchandiser_to_themselves(): void
    {
        $region = Region::create(['name' => 'Test Region', 'code' => 'TR']);
        $lagos = State::create(['name' => 'Lagos', 'code' => 'NG-LA', 'region_id' => $region->id]);
        $lead = User::factory()->lead()->create(['state_id' => $lagos->id]);
        $merchandiser = User::factory()->merchandiser()->create(['state_id' => $lagos->id]);

        $this->actingAs($lead);

        Livewire::test(LeadMerchandiserWidget::class)
            ->callTableAction('assignToMe', $merchandiser->id)
            ->assertNotified();

        $this->assertSame($lead->id, $merchandiser->fresh()->merchandiser_team_lead_id);
    }
}
