<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Widgets\LeadAgentSubmissionsWidget;
use App\Filament\Widgets\LeadCsrAssignmentWidget;
use App\Filament\Widgets\LeadCsrSubmissionsWidget;
use App\Filament\Widgets\LeadPortfolioWidget;
use App\Filament\Widgets\LeadStatsWidget;
use App\Filament\Widgets\RepPortfolioWidget;
use App\Filament\Widgets\SupervisorCsrListWidget;
use App\Models\Customer;
use App\Models\Region;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\User;
use App\Notifications\NewSubmissionNotification;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class CsrDirectAssignmentTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{state: State, asm: User}
     */
    private function makeStateAndAsm(): array
    {
        $salesRegion = SalesRegion::query()->where('code', 'SOUTH')->firstOrFail();
        $region = Region::create(['name' => 'South West Test', 'code' => 'SWT']);
        $state = State::create([
            'name' => 'Lagos Test',
            'code' => 'NG-LT',
            'region_id' => $region->id,
            'sales_region_id' => $salesRegion->id,
        ]);

        $asm = User::factory()->areaSalesManager()->create([
            'state_id' => $state->id,
            'sales_region_id' => $salesRegion->id,
        ]);
        $asm->assignedStates()->attach($state);

        return ['state' => $state, 'asm' => $asm];
    }

    public function test_csr_can_create_customer_without_routing_and_notifies_both_assignees(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $lead = User::factory()->lead()->create();
        $rep = User::factory()->rep()->create(['lead_id' => $lead->id]);
        $csr = User::factory()->communitySalesRepresentative()->create([
            'lead_id' => $lead->id,
            'portfolio_agent_id' => $rep->id,
        ]);

        $this->actingAs($csr);

        Livewire::test(CreateCustomer::class)
            ->fillForm([
                'customer_name' => 'Direct CSR Buyer',
                'phone_number' => '08012345678',
                'city' => 'Lagos',
                'address' => '12 Marina Road',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $customer = Customer::where('customer_name', 'Direct CSR Buyer')->firstOrFail();

        $this->assertSame($csr->id, $customer->agent_id);
        $this->assertNull($customer->lead_id);
        $this->assertNull($customer->rep_id);
        $this->assertNull($customer->rep_acceptance_status);
        $this->assertNull($customer->submission_target_type);
        $this->assertFalse($customer->leads()->exists());
        $this->assertFalse($customer->reps()->exists());

        Notification::assertSentTo($lead, NewSubmissionNotification::class, fn (NewSubmissionNotification $notification): bool => $notification->type === 'new_csr_customer'
            && $notification->resourceId === $customer->id);
        Notification::assertSentTo($rep, NewSubmissionNotification::class, fn (NewSubmissionNotification $notification): bool => $notification->type === 'new_csr_customer'
            && $notification->resourceId === $customer->id);
        Notification::assertNotSentTo($admin, NewSubmissionNotification::class);
    }

    public function test_unassigned_csr_customer_does_not_trigger_unassigned_notifications(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();

        $this->actingAs($csr);

        Livewire::test(CreateCustomer::class)
            ->fillForm([
                'customer_name' => 'Unassigned CSR Buyer',
                'phone_number' => '08087654321',
                'city' => 'Lagos',
                'address' => '14 Marina Road',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $customer = Customer::where('customer_name', 'Unassigned CSR Buyer')->firstOrFail();

        $this->assertSame($csr->id, $customer->agent_id);
        Notification::assertNotSentTo($admin, NewSubmissionNotification::class);
    }

    public function test_lead_and_rep_visibility_include_direct_and_team_csr_customers(): void
    {
        $lead = User::factory()->lead()->create();
        $teamRep = User::factory()->rep()->create(['lead_id' => $lead->id]);
        $directCsr = User::factory()->communitySalesRepresentative()->create(['lead_id' => $lead->id]);
        $teamCsr = User::factory()->communitySalesRepresentative()->create(['portfolio_agent_id' => $teamRep->id]);
        $unrelatedCsr = User::factory()->communitySalesRepresentative()->create();

        $directCustomer = $this->createCsrCustomer($directCsr, 'Direct Lead Buyer');
        $teamCustomer = $this->createCsrCustomer($teamCsr, 'Team Rep Buyer');
        $unrelatedCustomer = $this->createCsrCustomer($unrelatedCsr, 'Unrelated Buyer');

        $this->assertTrue($lead->can('view', $directCustomer));
        $this->assertTrue($lead->can('view', $teamCustomer));
        $this->assertFalse($lead->can('view', $unrelatedCustomer));
        $this->assertTrue($teamRep->can('view', $teamCustomer));
        $this->assertFalse($teamRep->can('view', $directCustomer));

        $this->actingAs($lead);

        Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$directCustomer, $teamCustomer])
            ->assertCanNotSeeTableRecords([$unrelatedCustomer])
            ->assertActionExists('export')
            ->assertTableActionHidden('assignToLead', $directCustomer)
            ->assertTableActionHidden('assignToRep', $directCustomer);

        Livewire::test(LeadPortfolioWidget::class)
            ->assertCanSeeTableRecords([$directCustomer, $teamCustomer])
            ->assertCanNotSeeTableRecords([$unrelatedCustomer]);

        Livewire::test(LeadAgentSubmissionsWidget::class)
            ->assertCanNotSeeTableRecords([$directCustomer, $teamCustomer]);

        $stats = (new \ReflectionMethod(LeadStatsWidget::class, 'getStats'))
            ->invoke(Livewire::test(LeadStatsWidget::class)->instance());
        $byLabel = collect($stats)->keyBy(fn ($stat) => $stat->getLabel());

        $this->assertSame(2, $byLabel['Portfolio']->getValue());
        $this->assertFalse(LeadCsrSubmissionsWidget::canView());

        $this->actingAs($teamRep);

        Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$teamCustomer])
            ->assertCanNotSeeTableRecords([$directCustomer, $unrelatedCustomer]);

        Livewire::test(RepPortfolioWidget::class)
            ->assertCanSeeTableRecords([$teamCustomer])
            ->assertCanNotSeeTableRecords([$directCustomer, $unrelatedCustomer]);
    }

    public function test_supervisor_sees_csr_owned_customers(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $customer = $this->createCsrCustomer($csr, 'Supervisor Visible Buyer');

        $this->actingAs($supervisor);

        Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$customer]);
    }

    public function test_user_form_stores_team_lead_and_rep_independently(): void
    {
        $admin = User::factory()->admin()->create();
        $lead = User::factory()->lead()->create();
        $rep = User::factory()->rep()->create(['lead_id' => $lead->id]);
        ['state' => $state, 'asm' => $asm] = $this->makeStateAndAsm();

        $this->actingAs($admin);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Dual Assigned CSR',
                'email' => 'dual-csr@example.com',
                'password' => 'secret-password',
                'role' => 'community_sales_representative',
                'state_id' => $state->id,
                'area_sales_manager_id' => $asm->id,
                'lead_id' => $lead->id,
                'portfolio_agent_id' => $rep->id,
                'assigned_cities' => ['Lagos'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'dual-csr@example.com',
            'lead_id' => $lead->id,
            'portfolio_agent_id' => $rep->id,
        ]);
    }

    public function test_lead_and_supervisor_widgets_can_assign_team_lead_and_rep(): void
    {
        $lead = User::factory()->lead()->create();
        $rep = User::factory()->rep()->create(['lead_id' => $lead->id]);
        $csr = User::factory()->communitySalesRepresentative()->create();

        $this->actingAs($lead);

        Livewire::test(LeadCsrAssignmentWidget::class)
            ->callAction(TestAction::make('assignTeamLead')->table($csr))
            ->callAction(TestAction::make('assignRep')->table($csr->fresh()), [
                'rep_id' => $rep->id,
            ]);

        $csr->refresh();

        $this->assertSame($lead->id, $csr->lead_id);
        $this->assertSame($rep->id, $csr->portfolio_agent_id);

        $supervisor = User::factory()->supervisor()->create();
        $otherLead = User::factory()->lead()->create();
        $otherRep = User::factory()->rep()->create(['lead_id' => $otherLead->id]);

        $this->actingAs($supervisor);

        Livewire::test(SupervisorCsrListWidget::class)
            ->callAction(TestAction::make('assignCsr')->table($csr), [
                'lead_id' => $otherLead->id,
                'portfolio_agent_id' => $otherRep->id,
            ]);

        $csr->refresh();

        $this->assertSame($otherLead->id, $csr->lead_id);
        $this->assertSame($otherRep->id, $csr->portfolio_agent_id);
    }

    public function test_legacy_csr_lead_assignment_moves_to_lead_id(): void
    {
        $lead = User::factory()->lead()->create();
        $existingLead = User::factory()->lead()->create();
        $rep = User::factory()->rep()->create();

        $legacyCsr = User::factory()->communitySalesRepresentative()->create([
            'portfolio_agent_id' => $lead->id,
        ]);
        $csrWithExistingLead = User::factory()->communitySalesRepresentative()->create([
            'lead_id' => $existingLead->id,
            'portfolio_agent_id' => $lead->id,
        ]);
        $repCsr = User::factory()->communitySalesRepresentative()->create([
            'portfolio_agent_id' => $rep->id,
        ]);

        $migration = require database_path('migrations/2026_11_12_100154_move_legacy_csr_lead_assignments_to_lead_id.php');
        $migration->up();

        $this->assertSame($lead->id, $legacyCsr->fresh()->lead_id);
        $this->assertNull($legacyCsr->fresh()->portfolio_agent_id);
        $this->assertSame($existingLead->id, $csrWithExistingLead->fresh()->lead_id);
        $this->assertNull($csrWithExistingLead->fresh()->portfolio_agent_id);
        $this->assertSame($rep->id, $repCsr->fresh()->portfolio_agent_id);
        $this->assertNull($repCsr->fresh()->lead_id);
    }

    private function createCsrCustomer(User $csr, string $name): Customer
    {
        return Customer::factory()->create([
            'customer_name' => $name,
            'agent_id' => $csr->id,
            'lead_id' => null,
            'rep_id' => null,
            'rep_acceptance_status' => null,
            'submission_target_type' => null,
        ]);
    }
}
