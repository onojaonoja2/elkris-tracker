<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Distributors\DistributorResource;
use App\Filament\Resources\Distributors\Pages\CreateDistributor;
use App\Models\Distributor;
use App\Models\Region;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DistributorResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_allowed_roles_can_create_distributors(): void
    {
        foreach ([
            User::factory()->admin()->create(),
            User::factory()->manager()->create(),
            User::factory()->generalManager()->create(),
            User::factory()->nationalSupervisor()->create(),
        ] as $user) {
            $this->actingAs($user);
            $this->assertTrue(DistributorResource::canCreate());
        }
    }

    public function test_state_supervisors_and_area_sales_managers_cannot_create_distributors(): void
    {
        foreach ([
            User::factory()->stateSupervisor()->create(),
            User::factory()->areaSalesManager()->create(),
            User::factory()->regionalManager()->create(),
        ] as $user) {
            $this->actingAs($user);
            $this->assertFalse(DistributorResource::canCreate());
        }
    }

    public function test_admin_can_create_a_distributor(): void
    {
        $admin = User::factory()->admin()->create();
        $region = Region::create(['name' => 'South West Test', 'code' => 'SWT']);
        $state = State::create([
            'name' => 'Lagos Test',
            'code' => 'NG-LT',
            'region_id' => $region->id,
        ]);

        $this->actingAs($admin);

        Livewire::test(CreateDistributor::class)
            ->fillForm([
                'name' => 'Test Distributor',
                'contact_person' => 'Distributor Contact',
                'phone' => '08012345678',
                'email' => 'distributor@example.com',
                'state_id' => $state->id,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $distributor = Distributor::where('name', 'Test Distributor')->firstOrFail();

        $this->assertSame($admin->id, $distributor->created_by);
        $this->assertSame($state->id, $distributor->state_id);
        $this->assertTrue($distributor->is_active);
    }
}
