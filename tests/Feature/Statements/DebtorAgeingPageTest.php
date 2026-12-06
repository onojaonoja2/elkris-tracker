<?php

namespace Tests\Feature\Statements;

use App\Filament\Widgets\DebtorAgeingWidget;
use App\Models\Customer;
use App\Models\SalesRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DebtorAgeingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_roles_can_access_the_debtor_ageing_page(): void
    {
        $this->actingAs(User::factory()->accountant()->create())
            ->get('/admin/debtor-ageing')
            ->assertOk();

        $this->actingAs(User::factory()->manager()->create())
            ->get('/admin/debtor-ageing')
            ->assertOk();
    }

    public function test_sales_cannot_access_the_debtor_ageing_page(): void
    {
        $this->actingAs(User::factory()->sales()->create())
            ->get('/admin/debtor-ageing')
            ->assertForbidden();
    }

    public function test_the_widget_lists_customers_with_outstanding_credit(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $customer = Customer::factory()->create([
            'customer_name' => 'Ageing Page Customer',
            'phone_number' => '08033334444',
        ]);

        SalesRecord::factory()->create([
            'customer_id' => $customer->id,
            'agent_id' => $accountant->id,
            'is_credit' => true,
            'status' => 'approved',
            'credit_status' => 'pending_payment',
            'total_value' => 500,
            'expected_collection_date' => now()->subDays(10)->toDateString(),
        ]);

        $settledCustomer = Customer::factory()->create([
            'customer_name' => 'Settled Page Customer',
        ]);

        $settledSale = SalesRecord::factory()->create([
            'customer_id' => $settledCustomer->id,
            'agent_id' => $accountant->id,
            'is_credit' => true,
            'status' => 'approved',
            'credit_status' => 'collected',
            'total_value' => 400,
            'expected_collection_date' => now()->subDays(20)->toDateString(),
        ]);

        Livewire::test(DebtorAgeingWidget::class)
            ->assertCanSeeTableRecords([$customer])
            ->assertCanNotSeeTableRecords([$settledCustomer])
            ->assertTableActionVisible('statement', $customer->id);

        $this->assertNotNull($settledSale);
    }
}
