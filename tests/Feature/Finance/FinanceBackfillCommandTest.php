<?php

namespace Tests\Feature\Finance;

use App\Models\CreditCollection;
use App\Models\Customer;
use App\Models\SalesRecord;
use App\Models\User;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceBackfillCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_backfill_command_posts_existing_sales_and_collections(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $agent = User::factory()->rep()->create();

        $sale = SalesRecord::factory()->approved()->create([
            'agent_id' => $agent->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'is_credit' => true,
            'total_value' => 800,
            'products' => [[
                'product_name' => 'Backfill Item',
                'grammage' => 100,
                'quantity' => 1,
                'price' => 800,
            ]],
        ]);

        $collection = CreditCollection::factory()->create([
            'sales_record_id' => $sale->id,
            'collected_amount' => 800,
            'collected_at' => now(),
        ]);

        $this->artisan('finance:backfill', ['--actor' => $admin->id])
            ->assertSuccessful();

        $this->assertDatabaseHas('invoices', [
            'sales_record_id' => $sale->id,
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('payment_vouchers', [
            'credit_collection_id' => $collection->id,
            'type' => 'receipt',
            'status' => 'posted',
        ]);
    }

    public function test_the_backfill_command_supports_a_dry_run(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();

        SalesRecord::factory()->approved()->create([
            'customer_id' => $customer->id,
            'customer_name' => $customer->customer_name,
            'total_value' => 250,
            'products' => [['product_name' => 'Dry Run', 'grammage' => 100, 'quantity' => 1, 'price' => 250]],
        ]);

        $this->artisan('finance:backfill', ['--actor' => $admin->id, '--dry-run' => true])
            ->assertSuccessful();

        $this->assertDatabaseCount('invoices', 0);
    }
}
