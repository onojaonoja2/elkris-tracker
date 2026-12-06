<?php

namespace Tests\Feature\Finance;

use App\Filament\Pages\FinanceSubledgers;
use App\Filament\Pages\FinancialReports;
use App\Models\User;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FinancePagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
    }

    public function test_finance_users_can_open_the_finance_screens(): void
    {
        $this->actingAs(User::factory()->accountant()->create());

        foreach ([
            '/admin/chart-of-accounts',
            '/admin/journal-entries',
            '/admin/invoices',
            '/admin/credit-notes',
            '/admin/payment-vouchers',
            '/admin/accounting-periods',
            '/admin/bank-statement-lines',
            '/admin/financial-reports',
            '/admin/finance-subledgers',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_finance_users_can_open_the_create_forms(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ([
            '/admin/chart-of-accounts/create',
            '/admin/journal-entries/create',
            '/admin/invoices/create',
            '/admin/credit-notes/create',
            '/admin/payment-vouchers/create',
            '/admin/accounting-periods/create',
            '/admin/bank-statement-lines/create',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_non_finance_users_cannot_open_finance_screens(): void
    {
        $this->actingAs(User::factory()->sales()->create());

        $this->get('/admin/financial-reports')->assertForbidden();
        $this->get('/admin/chart-of-accounts')->assertForbidden();
        $this->get('/admin/invoices')->assertForbidden();
    }

    public function test_the_financial_reports_page_can_switch_between_reports(): void
    {
        $this->actingAs(User::factory()->accountant()->create());

        Livewire::test(FinancialReports::class)
            ->assertOk()
            ->call('setTab', 'profit_and_loss')
            ->assertSet('tab', 'profit_and_loss')
            ->call('setTab', 'balance_sheet')
            ->assertSet('tab', 'balance_sheet')
            ->call('setTab', 'cash_flow')
            ->assertSet('tab', 'cash_flow')
            ->call('setTab', 'general_ledger')
            ->assertSet('tab', 'general_ledger');
    }

    public function test_the_subledger_page_can_switch_between_receivables_and_payables(): void
    {
        $this->actingAs(User::factory()->accountant()->create());

        Livewire::test(FinanceSubledgers::class)
            ->assertOk()
            ->call('setTab', 'payables')
            ->assertSet('tab', 'payables');
    }
}
