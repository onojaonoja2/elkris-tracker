<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\AddAgent;
use App\Filament\Pages\ManagerDashboard;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Models\Region;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UserCreationFormTest extends TestCase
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

    public function test_create_user_form_includes_phone_and_sms_toggle(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        ['state' => $state, 'asm' => $asm] = $this->makeStateAndAsm();

        Livewire::test(CreateUser::class)
            ->assertFormFieldVisible('phone')
            ->assertFormFieldVisible('sms_notifications')
            ->fillForm([
                'name' => 'New Agent',
                'email' => 'new-agent@example.com',
                'phone' => '08012345678',
                'sms_notifications' => true,
                'password' => 'secret-password',
                'role' => 'community_sales_representative',
                'state_id' => $state->id,
                'area_sales_manager_id' => $asm->id,
                'assigned_cities' => ['Lagos'],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('User successfully created');

        $this->assertDatabaseHas('users', [
            'email' => 'new-agent@example.com',
            'phone' => '08012345678',
            'sms_notifications' => true,
            'state_id' => $state->id,
            'area_sales_manager_id' => $asm->id,
        ]);
    }

    public function test_create_user_form_rejects_a_phone_number_that_is_not_eleven_digits(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        ['state' => $state, 'asm' => $asm] = $this->makeStateAndAsm();

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Invalid Phone Agent',
                'email' => 'invalid-phone@example.com',
                'phone' => '0801234567',
                'password' => 'secret-password',
                'role' => 'community_sales_representative',
                'state_id' => $state->id,
                'area_sales_manager_id' => $asm->id,
                'assigned_cities' => ['Lagos'],
            ])
            ->call('create')
            ->assertHasFormErrors(['phone'])
            ->assertNotified('User could not be created');

        $this->assertDatabaseMissing('users', [
            'email' => 'invalid-phone@example.com',
        ]);
    }

    public function test_create_user_form_succeeds_without_phone(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        ['state' => $state, 'asm' => $asm] = $this->makeStateAndAsm();

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'No Phone Agent',
                'email' => 'no-phone@example.com',
                'password' => 'secret-password',
                'role' => 'community_sales_representative',
                'state_id' => $state->id,
                'area_sales_manager_id' => $asm->id,
                'assigned_cities' => ['Lagos'],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('User successfully created');

        $this->assertDatabaseHas('users', [
            'email' => 'no-phone@example.com',
            'phone' => null,
        ]);
    }

    public function test_csr_can_be_created_without_assigned_cities(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        ['state' => $state, 'asm' => $asm] = $this->makeStateAndAsm();

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'No Cities Agent',
                'email' => 'no-cities@example.com',
                'password' => 'secret-password',
                'role' => 'community_sales_representative',
                'state_id' => $state->id,
                'area_sales_manager_id' => $asm->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('User successfully created');

        $agent = User::where('email', 'no-cities@example.com')->firstOrFail();

        $this->assertSame([], $agent->assigned_cities);
    }

    public function test_csr_can_be_assigned_free_text_cities(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        ['state' => $state, 'asm' => $asm] = $this->makeStateAndAsm();

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Free Text Cities Agent',
                'email' => 'free-text-cities@example.com',
                'password' => 'secret-password',
                'role' => 'community_sales_representative',
                'state_id' => $state->id,
                'area_sales_manager_id' => $asm->id,
                'assigned_cities' => ['Ikorodu', 'Badagry'],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('User successfully created');

        $agent = User::where('email', 'free-text-cities@example.com')->firstOrFail();

        $this->assertSame(['Ikorodu', 'Badagry'], $agent->assigned_cities);
    }

    public function test_edit_user_form_still_includes_phone_and_sms_toggle(): void
    {
        $admin = User::factory()->admin()->create();
        $agent = User::factory()->communitySalesRepresentative()->create();
        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $agent->id])
            ->assertFormFieldVisible('phone')
            ->assertFormFieldVisible('sms_notifications');
    }

    public function test_admin_can_allow_receipt_resubmission_from_the_users_table(): void
    {
        $admin = User::factory()->admin()->create();
        $agent = User::factory()->communitySalesRepresentative()->create([
            'can_resubmit_receipts' => false,
        ]);
        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('allowReceiptResubmission')->table($agent))
            ->assertNotified('Receipt re-upload allowed');

        $this->assertTrue($agent->fresh()->can_resubmit_receipts);
    }

    public function test_non_admin_cannot_see_the_receipt_resubmission_toggle(): void
    {
        $manager = User::factory()->manager()->create();
        $agent = User::factory()->communitySalesRepresentative()->create();
        $this->actingAs($manager);

        Livewire::test(EditUser::class, ['record' => $agent->id])
            ->assertFormFieldHidden('can_resubmit_receipts');
    }

    public function test_manager_dashboard_links_to_agent_creation(): void
    {
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager);

        Livewire::test(ManagerDashboard::class)
            ->assertActionExists('addAgent')
            ->assertActionDoesNotExist('create_user')
            ->assertActionHasUrl('addAgent', AddAgent::getUrl());
    }

    public function test_manager_can_assign_csr_role(): void
    {
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager);

        $this->assertArrayHasKey('community_sales_representative', UserForm::getRoleOptions());
    }
}
