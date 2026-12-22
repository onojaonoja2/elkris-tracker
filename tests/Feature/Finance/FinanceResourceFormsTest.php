<?php

namespace Tests\Feature\Finance;

use App\Enums\AccountingPeriodStatus;
use App\Filament\Resources\ChartOfAccounts\Pages\CreateAccount;
use App\Filament\Resources\CreditNotes\Pages\CreateCreditNote;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\JournalEntries\Pages\CreateJournalEntry;
use App\Filament\Resources\PaymentVouchers\Pages\CreatePaymentVoucher;
use App\Models\AccountingPeriod;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AccountingService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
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
            'status' => 'posted',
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
            'status' => 'posted',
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
            'status' => 'posted',
        ]);
    }

    public function test_an_accountant_can_create_a_chart_of_account_through_the_form(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        Livewire::test(CreateAccount::class)
            ->fillForm([
                'code' => '1899',
                'name' => 'Accountant Test Account',
                'type' => 'asset',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('accounts', [
            'code' => '1899',
            'name' => 'Accountant Test Account',
            'type' => 'asset',
        ]);
    }

    public function test_an_invoice_can_be_created_for_a_new_customer_entered_on_the_form(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        Livewire::test(CreateInvoice::class)
            ->fillForm([
                'type' => 'sales',
                'new_customer_name' => 'New Invoice Customer',
                'new_customer_phone' => '08012345678',
                'invoice_date' => now()->toDateString(),
                'lines' => [[
                    'description' => 'New customer invoice line',
                    'quantity' => 2,
                    'unit_price' => 150,
                    'discount' => 0,
                    'tax_rate' => 0,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $customer = Customer::query()->where('customer_name', 'New Invoice Customer')->first();

        $this->assertNotNull($customer);
        $this->assertSame('08012345678', $customer->phone_number);
        $this->assertDatabaseHas('invoices', [
            'customer_id' => $customer->id,
            'type' => 'sales',
            'status' => 'posted',
            'total' => 300,
        ]);
    }

    public function test_invoice_creation_is_blocked_when_accounting_period_is_closed(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        AccountingPeriod::query()
            ->forDate(now())
            ->firstOrFail()
            ->update(['status' => AccountingPeriodStatus::Closed]);

        try {
            Livewire::test(CreateInvoice::class)
                ->fillForm([
                    'type' => 'sales',
                    'customer_id' => $this->customer->id,
                    'invoice_date' => now()->toDateString(),
                    'lines' => [[
                        'description' => 'Blocked on closed period',
                        'quantity' => 1,
                        'unit_price' => 100,
                        'discount' => 0,
                        'tax_rate' => 0,
                    ]],
                ])
                ->call('create');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString(
                'closed',
                strtolower(collect($exception->errors())->flatten()->implode(' ')),
            );
        }

        $this->assertSame(0, Invoice::query()->count());
    }
}
