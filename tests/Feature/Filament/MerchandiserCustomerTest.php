<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Models\Region;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MerchandiserCustomerTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchandiser_can_add_a_customer_to_their_own_portfolio(): void
    {
        $region = Region::create(['name' => 'Test Region', 'code' => 'TR']);
        $state = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
        ]);

        $merchandiser = User::factory()->merchandiser()->create(['state_id' => $state->id]);

        $this->actingAs($merchandiser);

        Livewire::test(CreateCustomer::class)
            ->fillForm([
                'customer_name' => 'Merch Customer',
                'phone_number' => '08012345678',
                'city' => 'Ikeja',
                'address' => '12 Test Street',
                'priority' => 'medium',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('customers', [
            'customer_name' => 'Merch Customer',
            'agent_id' => $merchandiser->id,
            'state_id' => $state->id,
        ]);
    }
}
