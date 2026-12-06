<?php

namespace Tests\Feature\Pricing;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartonPricePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_accountant_can_set_unit_and_transaction_carton_prices_but_not_system_carton_prices(): void
    {
        $accountant = User::factory()->accountant()->create();

        $this->assertTrue($accountant->canSetUnitPrice());
        $this->assertFalse($accountant->canSetSystemCartonPrice());
        $this->assertTrue($accountant->canSetTransactionCartonPrice());
    }

    public function test_general_accountant_matches_the_accountant_permissions(): void
    {
        $generalAccountant = User::factory()->state(['role' => 'general_accountant'])->create();

        $this->assertTrue($generalAccountant->canSetUnitPrice());
        $this->assertFalse($generalAccountant->canSetSystemCartonPrice());
        $this->assertTrue($generalAccountant->canSetTransactionCartonPrice());
    }

    public function test_management_and_admin_can_set_all_price_types(): void
    {
        foreach ([
            User::factory()->manager()->create(),
            User::factory()->generalManager()->create(),
            User::factory()->admin()->create(),
        ] as $user) {
            $this->assertTrue($user->canSetUnitPrice());
            $this->assertTrue($user->canSetSystemCartonPrice());
            $this->assertTrue($user->canSetTransactionCartonPrice());
        }
    }

    public function test_sales_and_csr_cannot_set_any_price_type(): void
    {
        foreach ([
            User::factory()->sales()->create(),
            User::factory()->communitySalesRepresentative()->create(),
        ] as $user) {
            $this->assertFalse($user->canSetUnitPrice());
            $this->assertFalse($user->canSetSystemCartonPrice());
            $this->assertFalse($user->canSetTransactionCartonPrice());
        }
    }
}
