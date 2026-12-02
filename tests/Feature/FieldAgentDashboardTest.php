<?php

namespace Tests\Feature;

use App\Filament\Widgets\FieldAgentDailySubmissionsWidget;
use App\Filament\Widgets\FieldAgentReplaceCustomersWidget;
use App\Models\City;
use App\Models\Customer;
use App\Models\Lga;
use App\Models\Region;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FieldAgentDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_field_agent_can_access_dashboard(): void
    {
        $agent = User::factory()->fieldAgent()->create([
            'name' => 'Test Agent',
            'my_id' => '123456',
        ]);

        $this->actingAs($agent);

        $response = $this->get('/admin/field-agent-dashboard');
        $response->assertStatus(200);
    }

    public function test_field_agent_sees_daily_submissions_widget(): void
    {
        $agent = User::factory()->fieldAgent()->create([
            'name' => 'Test Agent',
            'my_id' => '234567',
        ]);

        Customer::factory()->agentId($agent)->create([
            'created_at' => today(),
        ]);

        $this->actingAs($agent);

        // Test the widget directly using Livewire
        Livewire::test(FieldAgentDailySubmissionsWidget::class)
            ->assertSee('Customers Submitted Today');
    }

    public function test_replace_customer_phone_validation(): void
    {
        $agent = User::factory()->fieldAgent()->create([
            'name' => 'Test Agent',
            'my_id' => '345678',
        ]);

        $customer = Customer::factory()->agentId($agent)->create([
            'needs_replacement' => true,
        ]);

        $this->actingAs($agent);

        // Test with phone number less than 11 digits (should fail)
        Livewire::test(FieldAgentReplaceCustomersWidget::class)
            ->callTableAction('replaceWithNew', $customer->id, [
                'customer_name' => 'New Customer',
                'phone_number' => '1234567890', // 10 digits
                'address' => 'New Address',
                'priority' => 'high',
            ])
            ->assertHasTableActionErrors(['phone_number']);

        // Test with phone number more than 11 digits (should fail)
        Livewire::test(FieldAgentReplaceCustomersWidget::class)
            ->callTableAction('replaceWithNew', $customer->id, [
                'customer_name' => 'New Customer',
                'phone_number' => '123456789012', // 12 digits
                'address' => 'New Address',
                'priority' => 'high',
            ])
            ->assertHasTableActionErrors(['phone_number']);

        // Test with exactly 11 digits (should pass)
        Livewire::test(FieldAgentReplaceCustomersWidget::class)
            ->callTableAction('replaceWithNew', $customer->id, [
                'customer_name' => 'New Customer',
                'phone_number' => '12345678901', // 11 digits
                'address' => 'New Address',
                'priority' => 'high',
            ])
            ->assertHasNoTableActionErrors();
    }

    public function test_replacement_customer_copies_location_references(): void
    {
        $agent = User::factory()->fieldAgent()->create([
            'name' => 'Location Agent',
            'my_id' => '456789',
        ]);

        $region = Region::create(['name' => 'South West', 'code' => 'SW']);
        $state = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
        ]);
        $lga = Lga::create(['name' => 'Ikeja', 'state_id' => $state->id]);
        $city = City::create([
            'name' => 'Ikeja',
            'state_id' => $state->id,
            'lga_id' => $lga->id,
        ]);

        $customer = Customer::factory()->agentId($agent)->create([
            'needs_replacement' => true,
            'state_id' => $state->id,
            'lga_id' => $lga->id,
            'city_id' => $city->id,
            'state' => 'Lagos',
            'city' => 'Ikeja',
        ]);

        $this->actingAs($agent);

        Livewire::test(FieldAgentReplaceCustomersWidget::class)
            ->callTableAction('replaceWithNew', $customer->id, [
                'customer_name' => 'Replacement Customer',
                'phone_number' => '12345678902',
                'address' => 'New Address',
                'priority' => 'high',
            ])
            ->assertHasNoTableActionErrors();

        $replacement = Customer::where('phone_number', '12345678902')->firstOrFail();

        $this->assertSame($state->id, $replacement->state_id);
        $this->assertSame($lga->id, $replacement->lga_id);
        $this->assertSame($city->id, $replacement->city_id);
    }
}
