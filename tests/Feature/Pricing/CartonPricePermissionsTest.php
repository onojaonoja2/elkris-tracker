<?php

namespace Tests\Feature\Pricing;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartonPricePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_accountant_can_set_unit_and_carton_prices(): void
    {
        $accountant = User::factory()->accountant()->create();

        $this->assertTrue($accountant->canSetUnitPrice());
        $this->assertTrue($accountant->canSetSystemCartonPrice());
        $this->assertTrue($accountant->canSetTransactionCartonPrice());
    }

    public function test_general_accountant_matches_the_accountant_permissions(): void
    {
        $generalAccountant = User::factory()->state(['role' => 'general_accountant'])->create();

        $this->assertTrue($generalAccountant->canSetUnitPrice());
        $this->assertTrue($generalAccountant->canSetSystemCartonPrice());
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

    public function test_transaction_users_can_set_transaction_carton_price_but_not_unit_or_system_prices(): void
    {
        foreach ([
            User::factory()->sales()->create(),
            User::factory()->communitySalesRepresentative()->create(),
            User::factory()->rep()->create(),
            User::factory()->lead()->create(),
            User::factory()->warehouseManager()->create(),
            User::factory()->fieldAgent()->create(),
            User::factory()->merchandiser()->create(),
            User::factory()->openMarket()->create(),
            User::factory()->retailMarket()->create(),
            User::factory()->areaSalesManager()->create(),
            User::factory()->regionalManager()->create(),
            User::factory()->supervisor()->create(),
        ] as $user) {
            $this->assertTrue($user->canSetTransactionCartonPrice());
            $this->assertFalse($user->canSetUnitPrice());
            $this->assertFalse($user->canSetSystemCartonPrice());
        }
    }
}
