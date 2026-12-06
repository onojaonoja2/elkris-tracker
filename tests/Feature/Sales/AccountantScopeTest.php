<?php

namespace Tests\Feature\Sales;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\SalesRecords\SalesRecordResource;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Region;
use App\Models\SalesRecord;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\User;
use App\Support\AccountantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountantScopeTest extends TestCase
{
    use RefreshDatabase;

    private SalesRegion $north;

    private SalesRegion $south;

    private State $lagos;

    private State $kano;

    protected function setUp(): void
    {
        parent::setUp();

        $this->north = SalesRegion::query()->where('code', 'NORTH')->firstOrFail();
        $this->south = SalesRegion::query()->where('code', 'SOUTH')->firstOrFail();
        $region = Region::create(['name' => 'Test Region', 'code' => 'TR']);

        $this->lagos = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
            'sales_region_id' => $this->south->id,
        ]);

        $this->kano = State::create([
            'name' => 'Kano',
            'code' => 'NG-KN',
            'region_id' => $region->id,
            'sales_region_id' => $this->north->id,
        ]);
    }

    public function test_scoped_accountant_only_sees_the_assigned_zone(): void
    {
        $accountant = User::factory()->state(['role' => 'accountant'])->create([
            'sales_region_id' => $this->south->id,
        ]);

        $southAgent = User::factory()->communitySalesRepresentative()->create(['state_id' => $this->lagos->id]);
        $northAgent = User::factory()->communitySalesRepresentative()->create(['state_id' => $this->kano->id]);

        $southSale = SalesRecord::factory()->create(['agent_id' => $southAgent->id, 'agent_type' => 'community_sales_representative']);
        $northSale = SalesRecord::factory()->create(['agent_id' => $northAgent->id, 'agent_type' => 'community_sales_representative']);

        $southCustomer = Customer::factory()->create(['state_id' => $this->lagos->id]);
        $northCustomer = Customer::factory()->create(['state_id' => $this->kano->id]);

        Order::factory()->create(['customer_id' => $southCustomer->id]);
        Order::factory()->create(['customer_id' => $northCustomer->id]);

        $this->actingAs($accountant);

        $scope = AccountantScope::for($accountant);

        $this->assertTrue($scope->isScoped());
        $this->assertSame([$southSale->id], $scope->applyToSalesRecords(SalesRecord::query())->pluck('id')->all());
        $this->assertSame(1, SalesRecordResource::getEloquentQuery()->count());
        $this->assertSame(1, CustomerResource::getEloquentQuery()->count());
        $this->assertSame(1, OrderResource::getEloquentQuery()->count());
    }

    public function test_unscoped_accountant_keeps_national_visibility(): void
    {
        $accountant = User::factory()->state(['role' => 'accountant'])->create(['sales_region_id' => null]);
        $agent = User::factory()->communitySalesRepresentative()->create(['state_id' => $this->kano->id]);
        SalesRecord::factory()->count(2)->create(['agent_id' => $agent->id]);

        $this->actingAs($accountant);

        $this->assertFalse(AccountantScope::for($accountant)->isScoped());
        $this->assertSame(2, SalesRecordResource::getEloquentQuery()->count());
    }
}
