<?php

namespace Tests\Feature\Csr;

use App\Filament\Widgets\CsrReconciliationWidget;
use App\Models\AgentStock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CsrReconciliationPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_and_supervisors_can_access_the_reconciliation_page(): void
    {
        $this->actingAs(User::factory()->accountant()->create())
            ->get('/admin/csr-reconciliation')
            ->assertOk();

        $this->actingAs(User::factory()->manager()->create())
            ->get('/admin/csr-reconciliation')
            ->assertOk();

        $this->actingAs(User::factory()->supervisor()->create())
            ->get('/admin/csr-reconciliation')
            ->assertOk();
    }

    public function test_sales_users_cannot_access_the_reconciliation_page(): void
    {
        $this->actingAs(User::factory()->sales()->create())
            ->get('/admin/csr-reconciliation')
            ->assertForbidden();

        $this->actingAs(User::factory()->communitySalesRepresentative()->create())
            ->get('/admin/csr-reconciliation')
            ->assertForbidden();
    }

    public function test_the_widget_lists_csrs_with_their_stock_balances(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $csr = User::factory()->communitySalesRepresentative()->create(['name' => 'Reconciled CSR']);
        AgentStock::factory()->create(['user_id' => $csr->id, 'quantity' => 15]);

        Livewire::test(CsrReconciliationWidget::class)
            ->assertCanSeeTableRecords([$csr]);
    }
}
