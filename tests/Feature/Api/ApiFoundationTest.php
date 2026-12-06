<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Order;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_active_user_can_request_an_api_token(): void
    {
        $user = User::factory()->communitySalesRepresentative()->create([
            'email' => 'csr@example.com',
        ]);

        $response = $this->postJson('/api/v1/auth/token', [
            'email' => 'csr@example.com',
            'password' => 'password',
            'device_name' => 'phpunit',
        ]);

        $response
            ->assertCreated()
            ->assertJsonStructure([
                'token',
                'token_type',
                'user' => ['id', 'email', 'role', 'permissions'],
            ])
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', 'csr@example.com');
    }

    public function test_inactive_users_cannot_request_a_token(): void
    {
        User::factory()->create([
            'email' => 'suspended@example.com',
            'is_active' => false,
        ]);

        $this->postJson('/api/v1/auth/token', [
            'email' => 'suspended@example.com',
            'password' => 'password',
        ])->assertForbidden();
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        User::factory()->create(['email' => 'user@example.com']);

        $this->postJson('/api/v1/auth/token', [
            'email' => 'user@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable();
    }

    public function test_unauthenticated_api_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/orders')->assertUnauthorized();
    }

    public function test_an_inactive_users_token_is_rejected(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $token = $user->createToken('phpunit')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertForbidden();
    }

    public function test_a_token_can_access_the_profile_endpoint(): void
    {
        $user = User::factory()->accountant()->create();
        $token = $user->createToken('phpunit')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.permissions.finance_viewer', true);
    }

    public function test_a_token_can_be_revoked(): void
    {
        $user = User::factory()->accountant()->create();
        $token = $user->createToken('phpunit')->plainTextToken;

        $this->withToken($token)->deleteJson('/api/v1/auth/token')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_a_csr_only_sees_their_own_or_assigned_orders(): void
    {
        $csr = User::factory()->communitySalesRepresentative()->create();
        $otherUser = User::factory()->sales()->create();

        $ownOrder = Order::factory()->create(['user_id' => $csr->id]);
        $assignedOrder = Order::factory()->create([
            'user_id' => $otherUser->id,
            'assigned_to' => $csr->id,
        ]);
        Order::factory()->create(['user_id' => $otherUser->id]);

        $token = $csr->createToken('phpunit')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/v1/orders');

        $response->assertOk()->assertJsonCount(2, 'data');
        $this->assertEqualsCanonicalizing(
            [$ownOrder->id, $assignedOrder->id],
            collect($response->json('data'))->pluck('id')->all(),
        );
    }

    public function test_finance_users_see_all_orders(): void
    {
        $accountant = User::factory()->accountant()->create();
        $otherUser = User::factory()->sales()->create();

        Order::factory()->count(2)->create(['user_id' => $otherUser->id]);

        $token = $accountant->createToken('phpunit')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_a_csr_cannot_view_another_users_order(): void
    {
        $csr = User::factory()->communitySalesRepresentative()->create();
        $order = Order::factory()->create([
            'user_id' => User::factory()->sales()->create()->id,
        ]);

        $token = $csr->createToken('phpunit')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/orders/'.$order->id)
            ->assertForbidden();
    }

    public function test_the_product_endpoint_exposes_retail_prices_to_csrs(): void
    {
        $csr = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create([
            'name' => 'Aaa Herbal Mix',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 10, 'visibility' => 'all'],
            ],
        ]);

        $priceList = PriceList::factory()->default()->create();

        PriceListItem::factory()->create([
            'price_list_id' => $priceList->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'unit_price' => 500,
            'carton_price' => 4500,
        ]);

        $token = $csr->createToken('phpunit')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('data.0.variants.0.grammage', 100)
            ->assertJsonPath('data.0.variants.0.unit_price', 500)
            ->assertJsonPath('data.0.variants.0.carton_price', 4500);
    }

    public function test_csrs_cannot_view_customer_statements(): void
    {
        $customer = Customer::factory()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();

        $this->withToken($csr->createToken('phpunit')->plainTextToken)
            ->getJson('/api/v1/customers/'.$customer->id.'/statement')
            ->assertForbidden();
    }

    public function test_finance_can_view_customer_statements(): void
    {
        $customer = Customer::factory()->create();
        $accountant = User::factory()->accountant()->create();

        SalesRecord::factory()->create([
            'customer_id' => $customer->id,
            'agent_id' => $accountant->id,
            'is_credit' => true,
            'status' => 'approved',
            'credit_status' => 'pending_payment',
            'total_value' => 500,
        ]);

        $this->withToken($accountant->createToken('phpunit')->plainTextToken)
            ->getJson('/api/v1/customers/'.$customer->id.'/statement')
            ->assertOk()
            ->assertJsonPath('data.closing_balance', 500)
            ->assertJsonStructure([
                'data' => [
                    'customer',
                    'period',
                    'opening_balance',
                    'lines',
                    'closing_balance',
                    'ageing',
                ],
            ]);
    }

    public function test_the_debtor_ageing_endpoint_is_available_to_finance(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();

        SalesRecord::factory()->create([
            'customer_id' => $customer->id,
            'agent_id' => $accountant->id,
            'is_credit' => true,
            'status' => 'approved',
            'credit_status' => 'pending_payment',
            'total_value' => 250,
            'expected_collection_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->withToken($accountant->createToken('phpunit')->plainTextToken)
            ->getJson('/api/v1/debtor-ageing')
            ->assertOk()
            ->assertJsonPath('data.totals.total', 250)
            ->assertJsonCount(1, 'data.rows');
    }
}
