<?php

namespace Tests\Feature\Filament;

use App\Filament\Widgets\UpcomingFollowUps;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class UpcomingFollowUpsWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_lead_sees_only_own_and_team_follow_ups(): void
    {
        $lead = User::factory()->lead()->create();
        $teamRep = User::factory()->rep()->create(['lead_id' => $lead->id]);
        $otherLead = User::factory()->lead()->create();
        $otherRep = User::factory()->rep()->create(['lead_id' => $otherLead->id]);

        $personal = $this->scheduledCustomer($lead, $lead, 'Personal Buyer');
        $team = $this->scheduledCustomer($lead, $teamRep, 'Team Buyer');
        $other = $this->scheduledCustomer($otherLead, $otherRep, 'Other Buyer');

        $this->actingAs($lead);

        Livewire::test(UpcomingFollowUps::class)
            ->assertCanSeeTableRecords([$personal, $team])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_lead_can_toggle_between_team_and_personal_follow_ups(): void
    {
        $lead = User::factory()->lead()->create();
        $teamRep = User::factory()->rep()->create(['lead_id' => $lead->id]);

        $personal = $this->scheduledCustomer($lead, $lead, 'Personal Buyer');
        $team = $this->scheduledCustomer($lead, $teamRep, 'Team Buyer');

        $this->actingAs($lead);

        Livewire::test(UpcomingFollowUps::class)
            ->assertTableActionExists('togglePersonalFollowUps')
            ->assertTableActionVisible('togglePersonalFollowUps')
            ->assertCanSeeTableRecords([$personal, $team])
            ->callTableAction('togglePersonalFollowUps')
            ->assertSee('My Personal Follow Ups 7 Days')
            ->assertCanSeeTableRecords([$personal])
            ->assertCanNotSeeTableRecords([$team])
            ->callTableAction('togglePersonalFollowUps')
            ->assertSee('Upcoming Follow Ups 7 Days')
            ->assertCanSeeTableRecords([$personal, $team]);
    }

    public function test_personal_follow_up_toggle_is_only_visible_to_team_leads(): void
    {
        $this->actingAs(User::factory()->rep()->create());

        Livewire::test(UpcomingFollowUps::class)
            ->assertTableActionHidden('togglePersonalFollowUps');

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(UpcomingFollowUps::class)
            ->assertTableActionHidden('togglePersonalFollowUps');
    }

    public function test_stale_pivot_from_another_rep_does_not_create_follow_up(): void
    {
        $lead = User::factory()->lead()->create();
        $teamRep = User::factory()->rep()->create(['lead_id' => $lead->id]);
        $otherRep = User::factory()->rep()->create();

        $customer = Customer::factory()->state([
            'lead_id' => $lead->id,
            'rep_id' => $teamRep->id,
            'rep_acceptance_status' => 'accepted',
            'follow_up_date' => null,
        ])->create();

        $customer->reps()->attach($teamRep->id);
        $customer->reps()->attach($otherRep->id);

        DB::table('customer_rep')
            ->where('customer_id', $customer->id)
            ->where('user_id', $teamRep->id)
            ->update(['created_at' => now()->subDays(10)]);

        DB::table('customer_rep')
            ->where('customer_id', $customer->id)
            ->where('user_id', $otherRep->id)
            ->update(['created_at' => now()->subDays(3)]);

        $this->actingAs($lead);

        Livewire::test(UpcomingFollowUps::class)
            ->assertCanNotSeeTableRecords([$customer]);
    }

    private function scheduledCustomer(User $lead, User $rep, string $name): Customer
    {
        return Customer::factory()->state([
            'customer_name' => $name,
            'lead_id' => $lead->id,
            'rep_id' => $rep->id,
            'rep_acceptance_status' => 'accepted',
            'follow_up_date' => now()->addDay()->toDateString(),
        ])->create();
    }
}
