<?php

namespace Tests\Feature\Statements;

use App\Models\CreditCollection;
use App\Models\Customer;
use App\Models\SalesRecord;
use App\Models\User;
use App\Services\CustomerStatementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CustomerStatementServiceTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->agent = User::factory()->accountant()->create();
        $this->customer = Customer::factory()->create([
            'customer_name' => 'Statement Customer',
            'phone_number' => '08012345678',
        ]);
    }

    public function test_it_builds_opening_balance_period_lines_and_closing_balance(): void
    {
        $openingSale = $this->creditSale(
            total: 1000,
            createdAt: '2025-12-01 10:00:00',
            dueAt: '2026-01-15',
        );

        CreditCollection::factory()->create([
            'sales_record_id' => $openingSale->id,
            'collected_amount' => 400,
            'collected_at' => '2026-01-10 10:00:00',
        ]);

        $periodSale = $this->creditSale(
            total: 500,
            createdAt: '2026-11-05 10:00:00',
            dueAt: '2026-12-05',
        );

        CreditCollection::factory()->create([
            'sales_record_id' => $openingSale->id,
            'collected_amount' => 100,
            'collected_at' => '2026-11-10 10:00:00',
        ]);

        $this->creditSale(
            total: 700,
            createdAt: '2026-11-06 10:00:00',
            dueAt: '2026-12-06',
            status: 'rejected',
        );

        $statement = CustomerStatementService::build(
            $this->customer,
            Carbon::parse('2026-11-01'),
            Carbon::parse('2026-11-25'),
        );

        $this->assertSame(600.0, $statement['opening_balance']);
        $this->assertSame(500.0, $statement['total_debits']);
        $this->assertSame(100.0, $statement['total_credits']);
        $this->assertSame(1000.0, $statement['closing_balance']);
        $this->assertCount(2, $statement['lines']);

        $this->assertSame('sale', $statement['lines'][0]['type']);
        $this->assertSame('SR-'.$periodSale->id, $statement['lines'][0]['reference']);
        $this->assertSame(1100.0, $statement['lines'][0]['balance']);

        $this->assertSame('collection', $statement['lines'][1]['type']);
        $this->assertSame(1000.0, $statement['lines'][1]['balance']);

        $this->assertSame(500.0, $statement['ageing']['days_90_plus']);
        $this->assertSame(500.0, $statement['ageing']['current']);
        $this->assertSame(1000.0, $statement['ageing']['total']);
        $this->assertSame(2, $statement['ageing']['count']);
    }

    public function test_it_ignores_other_customers_transactions(): void
    {
        $other = Customer::factory()->create();

        $this->creditSale(total: 400, createdAt: '2026-11-02 10:00:00', dueAt: '2026-12-02');
        $this->creditSale(
            total: 900,
            createdAt: '2026-11-03 10:00:00',
            dueAt: '2026-12-03',
            customer: $other,
        );

        $statement = CustomerStatementService::build(
            $this->customer,
            Carbon::parse('2026-11-01'),
            Carbon::parse('2026-11-25'),
        );

        $this->assertSame(400.0, $statement['closing_balance']);
        $this->assertSame(400.0, $statement['ageing']['current']);
    }

    public function test_it_returns_an_empty_statement_when_there_are_no_transactions(): void
    {
        $statement = CustomerStatementService::build(
            $this->customer,
            Carbon::parse('2026-11-01'),
            Carbon::parse('2026-11-25'),
        );

        $this->assertSame(0.0, $statement['opening_balance']);
        $this->assertSame(0.0, $statement['closing_balance']);
        $this->assertSame([], $statement['lines']);
        $this->assertSame(0.0, $statement['ageing']['total']);
    }

    public function test_it_describes_a_credit_sale_with_its_products(): void
    {
        $this->creditSale(
            total: 250,
            createdAt: '2026-11-02 10:00:00',
            dueAt: '2026-12-02',
            products: [
                ['product_name' => 'Test Flour', 'grammage' => 1000, 'quantity' => 2, 'price' => 125],
            ],
        );

        $statement = CustomerStatementService::build(
            $this->customer,
            Carbon::parse('2026-11-01'),
            Carbon::parse('2026-11-25'),
        );

        $this->assertSame('Credit sale - 2x Test Flour', $statement['lines'][0]['description']);
    }

    private function creditSale(
        float $total,
        string $createdAt,
        ?string $dueAt = null,
        string $status = 'approved',
        ?Customer $customer = null,
        array $products = [],
    ): SalesRecord {
        return SalesRecord::factory()->create([
            'customer_id' => ($customer ?? $this->customer)->id,
            'agent_id' => $this->agent->id,
            'is_credit' => true,
            'status' => $status,
            'credit_status' => $status === 'approved' ? 'pending_payment' : null,
            'total_value' => $total,
            'expected_collection_date' => $dueAt,
            'products' => $products !== [] ? $products : [
                ['product_name' => 'Test Product', 'grammage' => 100, 'quantity' => 1, 'price' => $total],
            ],
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
