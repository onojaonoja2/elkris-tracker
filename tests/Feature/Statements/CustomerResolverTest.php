<?php

namespace Tests\Feature\Statements;

use App\Filament\Resources\SalesRecords\Pages\CreateSalesRecord;
use App\Models\AgentStock;
use App\Models\Customer;
use App\Models\ProductType;
use App\Models\Region;
use App\Models\SalesRecord;
use App\Models\State;
use App\Models\User;
use App\Services\CustomerResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_resolves_an_existing_customer_by_normalised_phone(): void
    {
        $customer = Customer::factory()->create([
            'customer_name' => 'Existing Phone Customer',
            'phone_number' => '08012345678',
        ]);

        $resolved = CustomerResolver::resolveForCreditSale(
            null,
            'Different Name',
            '8012345678',
        );

        $this->assertSame($customer->id, $resolved?->id);
    }

    public function test_it_resolves_an_existing_customer_by_name_when_phone_is_missing(): void
    {
        $customer = Customer::factory()->create([
            'customer_name' => 'Existing Name Customer',
            'phone_number' => null,
        ]);

        $resolved = CustomerResolver::resolveForCreditSale(
            null,
            'Existing Name Customer',
            null,
        );

        $this->assertSame($customer->id, $resolved?->id);
    }

    public function test_it_creates_a_customer_when_no_match_exists(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();

        $customer = CustomerResolver::resolveForCreditSale(
            null,
            'New Credit Customer',
            '08099999999',
            $agent->id,
        );

        $this->assertNotNull($customer);
        $this->assertSame('New Credit Customer', $customer->customer_name);
        $this->assertSame('08099999999', $customer->phone_number);
        $this->assertSame($agent->id, $customer->agent_id);
    }

    public function test_it_creates_a_customer_with_a_state_reference(): void
    {
        $region = Region::create(['name' => 'South West', 'code' => 'SW']);
        $state = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
        ]);

        $customer = CustomerResolver::resolveForCreditSale(
            null,
            'State Credit Customer',
            '08099999998',
            null,
            $state->id,
        );

        $this->assertNotNull($customer);
        $this->assertSame($state->id, $customer->state_id);
        $this->assertSame('Lagos', $customer->state);
    }

    public function test_it_returns_null_when_there_is_nothing_to_match_or_create(): void
    {
        $this->assertNull(CustomerResolver::resolveForCreditSale(null, null, null));
    }

    public function test_a_credit_sale_created_through_the_form_links_or_creates_a_customer(): void
    {
        Storage::fake('s3');

        $csr = User::factory()->communitySalesRepresentative()->create();

        $productType = ProductType::factory()->create([
            'name' => 'Credit Link Flour',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 20],
            ],
        ]);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 50,
        ]);

        $this->actingAs($csr);

        $region = Region::create(['name' => 'South West', 'code' => 'SW']);
        $state = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
        ]);

        Livewire::test(CreateSalesRecord::class)
            ->fillForm([
                'is_credit' => true,
                'stock_source' => 'held',
                'customer_name' => 'Linked Credit Customer',
                'customer_phone' => '08011112222',
                'customer_state_id' => $state->id,
                'expected_collection_date' => now()->addDays(7)->toDateString(),
                'credit_authorization_path' => UploadedFile::fake()->image('credit-authorization.png'),
                'products' => [[
                    'product_name' => $productType->name,
                    'grammage' => '100',
                    'cartons' => 0,
                    'pieces' => 2,
                    'quantity' => 2,
                    'price' => 1000,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $customer = Customer::where('phone_number', '08011112222')->firstOrFail();
        $record = SalesRecord::where('agent_id', $csr->id)->firstOrFail();

        $this->assertSame($customer->id, $record->customer_id);
        $this->assertSame('Linked Credit Customer', $record->customer_name);
    }
}
