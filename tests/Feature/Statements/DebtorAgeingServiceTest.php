<?php

namespace Tests\Feature\Statements;

use App\Models\CreditCollection;
use App\Models\Customer;
use App\Models\SalesRecord;
use App\Models\User;
use App\Services\DebtorAgeingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DebtorAgeingServiceTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->agent = User::factory()->accountant()->create();
        $this->customer = Customer::factory()->create([
            'customer_name' => 'Ageing Customer',
        ]);
    }

    public function test_it_buckets_outstanding_credit_sales_by_due_date(): void
    {
        $this->creditSale(100, '2026-11-01', '2026-12-01');
        $this->creditSale(200, '2026-10-01', '2026-11-15');
        $this->creditSale(300, '2026-09-01', '2026-10-16');
        $this->creditSale(400, '2026-08-01', '2026-09-16');
        $this->creditSale(500, '2026-07-01', '2026-07-28');

        $fullyCollected = $this->creditSale(600, '2026-01-01', '2026-02-01');
        CreditCollection::factory()->create([
            'sales_record_id' => $fullyCollected->id,
            'collected_amount' => 600,
            'collected_at' => '2026-02-10 10:00:00',
        ]);

        $this->creditSale(700, '2026-01-01', '2026-02-01', status: 'rejected');

        $ageing = DebtorAgeingService::customerAgeing($this->customer, Carbon::parse('2026-11-25'));

        $this->assertSame(100.0, $ageing['current']);
        $this->assertSame(200.0, $ageing['days_0_30']);
        $this->assertSame(300.0, $ageing['days_31_60']);
        $this->assertSame(400.0, $ageing['days_61_90']);
        $this->assertSame(500.0, $ageing['days_90_plus']);
        $this->assertSame(1500.0, $ageing['total']);
        $this->assertSame(5, $ageing['count']);
    }

    public function test_it_moves_current_balances_into_the_first_bucket_after_the_due_date(): void
    {
        $this->creditSale(100, '2026-11-01', '2026-12-01');

        $before = DebtorAgeingService::customerAgeing($this->customer, Carbon::parse('2026-11-25'));
        $after = DebtorAgeingService::customerAgeing($this->customer, Carbon::parse('2026-12-10'));

        $this->assertSame(100.0, $before['current']);
        $this->assertSame(0.0, $before['days_0_30']);

        $this->assertSame(0.0, $after['current']);
        $this->assertSame(100.0, $after['days_0_30']);
    }

    public function test_rows_returns_only_customers_with_an_outstanding_balance(): void
    {
        $this->creditSale(250, '2026-11-01', '2026-12-01');

        $settled = Customer::factory()->create(['customer_name' => 'Settled Customer']);
        $settledSale = $this->creditSale(300, '2026-10-01', '2026-11-01', customer: $settled);
        CreditCollection::factory()->create([
            'sales_record_id' => $settledSale->id,
            'collected_amount' => 300,
            'collected_at' => '2026-10-15 10:00:00',
        ]);

        $rows = DebtorAgeingService::rows(Carbon::parse('2026-11-25'));

        $this->assertCount(1, $rows);
        $this->assertSame($this->customer->id, $rows->first()['customer']->id);
        $this->assertSame(250.0, $rows->first()['total']);
    }

    private function creditSale(
        float $total,
        string $createdAt,
        ?string $dueAt = null,
        string $status = 'approved',
        ?Customer $customer = null,
    ): SalesRecord {
        return SalesRecord::factory()->create([
            'customer_id' => ($customer ?? $this->customer)->id,
            'agent_id' => $this->agent->id,
            'is_credit' => true,
            'status' => $status,
            'credit_status' => $status === 'approved' ? 'pending_payment' : null,
            'total_value' => $total,
            'expected_collection_date' => $dueAt,
            'products' => [
                ['product_name' => 'Ageing Product', 'grammage' => 100, 'quantity' => 1, 'price' => $total],
            ],
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
