<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\AddAgent;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Models\Region;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AddAgentTest extends TestCase
{
    use RefreshDatabase;

    private function makeState(): State
    {
        $region = Region::create(['name' => 'South West Test', 'code' => 'SWT']);

        return State::create([
            'name' => 'Lagos Test',
            'code' => 'NG-LT',
            'region_id' => $region->id,
        ]);
    }

    public function test_add_agent_page_offers_all_agent_categories(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(AddAgent::getUrl())
            ->assertOk()
            ->assertSee('Area Sales Manager (ASM)')
            ->assertSee('Community Sales Representative (CSR)')
            ->assertSee('Merchandiser');
    }

    public function test_add_agent_page_is_forbidden_to_roles_that_cannot_create_agents(): void
    {
        $this->actingAs(User::factory()->communitySalesRepresentative()->create());

        $this->get(AddAgent::getUrl())->assertForbidden();
    }

    public function test_merchandiser_can_be_created_from_the_preset_agent_role(): void
    {
        $admin = User::factory()->admin()->create();
        $state = $this->makeState();

        $this->actingAs($admin);

        Livewire::withQueryParams(['role' => 'merchandiser'])
            ->test(CreateUser::class)
            ->assertFormFieldIsDisabled('role')
            ->fillForm([
                'name' => 'Test Merchandiser',
                'email' => 'merchandiser@example.com',
                'password' => 'secret-password',
                'state_id' => $state->id,
                'assigned_cities' => ['Ikorodu'],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('User successfully created');

        $this->assertDatabaseHas('users', [
            'email' => 'merchandiser@example.com',
            'role' => 'merchandiser',
            'state_id' => $state->id,
        ]);

        $merchandiser = User::where('email', 'merchandiser@example.com')->firstOrFail();

        $this->assertSame(['Ikorodu'], $merchandiser->assigned_cities);
        $this->assertNull($merchandiser->area_sales_manager_id);
        $this->assertNull($merchandiser->lead_id);
        $this->assertNull($merchandiser->portfolio_agent_id);
    }

    public function test_csr_can_be_created_from_the_preset_agent_role(): void
    {
        $admin = User::factory()->admin()->create();
        $state = $this->makeState();
        $asm = User::factory()->areaSalesManager()->create();
        $asm->assignedStates()->attach($state);

        $this->actingAs($admin);

        Livewire::withQueryParams(['role' => 'community_sales_representative'])
            ->test(CreateUser::class)
            ->assertFormFieldIsDisabled('role')
            ->fillForm([
                'name' => 'Test CSR',
                'email' => 'preset-csr@example.com',
                'password' => 'secret-password',
                'state_id' => $state->id,
                'area_sales_manager_id' => $asm->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'preset-csr@example.com',
            'role' => 'community_sales_representative',
        ]);
    }

    public function test_requested_agent_role_only_accepts_supported_roles(): void
    {
        request()->merge(['role' => 'admin']);

        $this->assertNull(UserForm::requestedAgentRole());

        request()->merge(['role' => 'merchandiser']);

        $this->assertSame('merchandiser', UserForm::requestedAgentRole());
    }
}
