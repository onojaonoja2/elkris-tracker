<?php

namespace Tests\Feature\Finance;

use App\Filament\Resources\CreditNotes\Pages\CreateCreditNote;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\JournalEntries\Pages\CreateJournalEntry;
use App\Filament\Resources\PaymentVouchers\Pages\CreatePaymentVoucher;
use App\Models\Customer;
use App\Models\User;
use App\Services\AccountingService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FinanceResourceFormsTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actor = User::factory()->admin()->create();
        $this->customer = Customer::factory()->create();
        $this->actingAs($this->actor);
    }

    public function test_a_journal_entry_can_be_created_through_the_form(): void
    {
        $receivable = AccountingService::accountFor('accounts_receivable');
        $revenue = AccountingService::accountFor('sales_revenue');

        Livewire::test(CreateJournalEntry::class)
            ->fillForm([
                'entry_date' => now()->toDateString(),
                'description' => 'Form journal entry',
                'post_immediately' => true,
                'lines' => [
                    [
                        'account_id' => $receivable->id,
                        'debit' => 750,
                        'credit' => 0,
                    ],
                    [
                        'account_id' => $revenue->id,
                        'debit' => 0,
                        'credit' => 750,
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('journal_entries', [
            'description' => 'Form journal entry',
            'status' => 'posted',
        ]);
        $this->assertDatabaseCount('journal_lines', 2);
    }

    public function test_a_sales_invoice_can_be_created_through_the_form(): void
    {
        Livewire::test(CreateInvoice::class)
            ->fillForm([
                'type' => 'sales',
                'customer_id' => $this->customer->id,
                'invoice_date' => now()->toDateString(),
                'lines' => [[
                    'description' => 'Form invoice line',
                    'quantity' => 2,
                    'unit_price' => 250,
                    'discount' => 0,
                    'tax_rate' => 0,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('invoices', [
            'customer_id' => $this->customer->id,
            'type' => 'sales',
            'status' => 'draft',
            'total' => 500,
        ]);
    }

    public function test_a_credit_note_can_be_created_through_the_form(): void
    {
        Livewire::test(CreateCreditNote::class)
            ->fillForm([
                'customer_id' => $this->customer->id,
                'credit_note_date' => now()->toDateString(),
                'reason' => 'Form credit note',
                'lines' => [[
                    'description' => 'Credit line',
                    'quantity' => 1,
                    'unit_price' => 300,
                    'tax_rate' => 0,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('credit_notes', [
            'customer_id' => $this->customer->id,
            'reason' => 'Form credit note',
            'status' => 'draft',
            'total' => 300,
        ]);
    }

    public function test_a_receipt_voucher_can_be_created_through_the_form(): void
    {
        $bank = AccountingService::accountFor('bank');

        Livewire::test(CreatePaymentVoucher::class)
            ->fillForm([
                'type' => 'receipt',
                'voucher_date' => now()->toDateString(),
                'customer_id' => $this->customer->id,
                'amount' => 450,
                'bank_account_id' => $bank->id,
                'payment_method' => 'bank_transfer',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('payment_vouchers', [
            'type' => 'receipt',
            'party_id' => $this->customer->id,
            'party_name' => $this->customer->customer_name,
            'amount' => 450,
            'status' => 'draft',
        ]);
    }
}
