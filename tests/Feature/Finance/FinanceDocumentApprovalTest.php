<?php

namespace Tests\Feature\Finance;

use App\Enums\AccountingPeriodStatus;
use App\Enums\DocumentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\JournalEntryStatus;
use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Filament\Resources\CreditNotes\Pages\CreateCreditNote;
use App\Filament\Resources\CreditNotes\Pages\EditCreditNote;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\JournalEntries\Pages\CreateJournalEntry;
use App\Filament\Resources\JournalEntries\Pages\EditJournalEntry;
use App\Filament\Resources\PaymentVouchers\Pages\CreatePaymentVoucher;
use App\Models\AccountingPeriod;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\CreditNoteService;
use App\Services\FinanceDocumentService;
use App\Services\InvoiceService;
use App\Services\PaymentVoucherService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class FinanceDocumentApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->customer = Customer::factory()->create(['customer_name' => 'Approval Customer']);
    }

    public function test_accountant_created_documents_post_immediately(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $this->createJournalEntryThroughForm();

        $this->assertDatabaseHas('journal_entries', [
            'description' => 'Approval journal',
            'status' => JournalEntryStatus::Posted->value,
            'posted_by' => $accountant->id,
        ]);

        $this->createInvoiceThroughForm();

        $this->assertDatabaseHas('invoices', [
            'customer_id' => $this->customer->id,
            'status' => InvoiceStatus::Posted->value,
            'posted_by' => $accountant->id,
        ]);

        $this->createCreditNoteThroughForm();

        $this->assertDatabaseHas('credit_notes', [
            'customer_id' => $this->customer->id,
            'status' => DocumentStatus::Posted->value,
            'posted_by' => $accountant->id,
        ]);

        $this->createVoucherThroughForm();

        $this->assertDatabaseHas('payment_vouchers', [
            'party_id' => $this->customer->id,
            'status' => VoucherStatus::Posted->value,
            'posted_by' => $accountant->id,
        ]);
    }

    public function test_general_accountant_and_auditor_created_documents_post_immediately(): void
    {
        foreach ([
            User::factory()->generalAccountant()->create(),
            User::factory()->auditor()->create(),
        ] as $approver) {
            $this->actingAs($approver);

            $this->createInvoiceThroughForm();

            $this->assertDatabaseHas('invoices', [
                'customer_id' => $this->customer->id,
                'status' => InvoiceStatus::Posted->value,
                'posted_by' => $approver->id,
            ]);
        }
    }

    public function test_any_finance_viewer_can_post_draft_documents(): void
    {
        $financeRoles = [
            User::factory()->accountant()->create(),
            User::factory()->manager()->create(),
            User::factory()->generalManager()->create(),
            User::factory()->generalAccountant()->create(),
            User::factory()->auditor()->create(),
            User::factory()->admin()->create(),
        ];

        foreach ($financeRoles as $actor) {
            $draft = InvoiceService::create([
                'type' => 'sales',
                'customer_id' => $this->customer->id,
                'invoice_date' => now()->toDateString(),
                'lines' => [[
                    'description' => 'Draft invoice '.$actor->id,
                    'quantity' => 1,
                    'unit_price' => 100,
                ]],
            ], $actor);

            $this->assertSame(InvoiceStatus::Draft, $draft->status);

            $posted = FinanceDocumentService::approve($draft->fresh(), $actor);

            $this->assertSame(InvoiceStatus::Posted, $posted->status);
            $this->assertSame($actor->id, $posted->posted_by);
        }

        $nonFinance = User::factory()->rep()->create();
        $draft = InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $this->customer->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Blocked draft',
                'quantity' => 1,
                'unit_price' => 100,
            ]],
        ], $financeRoles[0]);

        try {
            FinanceDocumentService::approve($draft->fresh(), $nonFinance);
            $this->fail('Non-finance users should not be able to post finance documents.');
        } catch (ValidationException) {
            $this->assertSame(InvoiceStatus::Draft, $draft->fresh()->status);
        }
    }

    public function test_post_action_is_visible_to_finance_users_only(): void
    {
        $accountant = User::factory()->accountant()->create();
        $invoice = $this->draftInvoice($accountant);

        foreach ([
            User::factory()->accountant()->create(),
            User::factory()->manager()->create(),
            User::factory()->generalAccountant()->create(),
            User::factory()->auditor()->create(),
            User::factory()->admin()->create(),
        ] as $actor) {
            $this->actingAs($actor);
            Livewire::test(ListInvoices::class)->assertTableActionVisible('approve', $invoice);
        }

        $this->actingAs(User::factory()->supervisor()->create());
        Livewire::test(ListInvoices::class)->assertTableActionHidden('approve', $invoice);
    }

    public function test_drafts_can_be_edited_and_posted_by_finance_users(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $journal = AccountingService::createEntry([
            'entry_date' => now()->toDateString(),
            'description' => 'Draft journal',
            'post' => false,
            'lines' => $this->journalLines(100),
        ], $accountant);

        Livewire::test(EditJournalEntry::class, ['record' => $journal->id])
            ->fillForm([
                'entry_date' => now()->toDateString(),
                'description' => 'Updated journal',
                'lines' => $this->journalLines(200),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Updated journal', $journal->fresh()->description);

        $postedJournal = FinanceDocumentService::approve($journal->fresh(), $accountant);
        $this->assertSame(JournalEntryStatus::Posted, $postedJournal->status);

        $creditNote = CreditNoteService::create([
            'customer_id' => $this->customer->id,
            'credit_note_date' => now()->toDateString(),
            'reason' => 'Draft credit note',
            'lines' => [[
                'description' => 'Draft credit line',
                'quantity' => 1,
                'unit_price' => 150,
                'tax_rate' => 0,
            ]],
        ], $accountant);

        Livewire::test(EditCreditNote::class, ['record' => $creditNote->id])
            ->fillForm([
                'customer_id' => $this->customer->id,
                'credit_note_date' => now()->toDateString(),
                'reason' => 'Updated credit note',
                'lines' => [[
                    'description' => 'Updated line',
                    'quantity' => 1,
                    'unit_price' => 150,
                    'tax_rate' => 0,
                ]],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Updated credit note', $creditNote->fresh()->reason);
        $postedCreditNote = FinanceDocumentService::approve($creditNote->fresh(), $accountant);
        $this->assertSame(DocumentStatus::Posted, $postedCreditNote->status);

        $invoice = $this->draftInvoice($accountant);
        $updatedInvoice = InvoiceService::update($invoice, [
            'customer_id' => $this->customer->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Updated invoice line',
                'quantity' => 1,
                'unit_price' => 125,
            ]],
        ], $accountant);
        $this->assertSame(125.0, (float) $updatedInvoice->total);

        $postedInvoice = FinanceDocumentService::approve($updatedInvoice->fresh(), $accountant);
        $this->assertSame(InvoiceStatus::Posted, $postedInvoice->status);

        $voucher = PaymentVoucherService::create([
            'type' => VoucherType::Receipt->value,
            'voucher_date' => now()->toDateString(),
            'party_type' => Customer::class,
            'party_id' => $this->customer->id,
            'party_name' => $this->customer->customer_name,
            'amount' => 150,
            'bank_account_id' => AccountingService::accountFor('bank')->id,
        ], $accountant);

        $updatedVoucher = PaymentVoucherService::update($voucher, [
            'type' => VoucherType::Receipt->value,
            'voucher_date' => now()->toDateString(),
            'party_type' => Customer::class,
            'party_id' => $this->customer->id,
            'party_name' => $this->customer->customer_name,
            'amount' => 275,
            'bank_account_id' => AccountingService::accountFor('bank')->id,
        ], $accountant);
        $this->assertSame(275.0, (float) $updatedVoucher->amount);

        $postedVoucher = FinanceDocumentService::approve($updatedVoucher->fresh(), $accountant);
        $this->assertSame(VoucherStatus::Posted, $postedVoucher->status);
    }

    public function test_posted_documents_are_locked(): void
    {
        $accountant = User::factory()->accountant()->create();

        $journal = FinanceDocumentService::createJournalEntry([
            'entry_date' => now()->toDateString(),
            'description' => 'Locked journal',
            'lines' => $this->journalLines(100),
        ], $accountant);

        $this->expectException(ValidationException::class);

        AccountingService::updateEntry($journal->fresh(), [
            'entry_date' => now()->toDateString(),
            'description' => 'Should fail',
            'lines' => $this->journalLines(100),
        ], $accountant);
    }

    public function test_payment_vouchers_above_old_threshold_post_without_approval(): void
    {
        $accountant = User::factory()->accountant()->create();

        $voucher = FinanceDocumentService::createPaymentVoucher([
            'type' => VoucherType::Receipt->value,
            'voucher_date' => now()->toDateString(),
            'party_type' => Customer::class,
            'party_id' => $this->customer->id,
            'party_name' => $this->customer->customer_name,
            'amount' => 2_000_000,
            'bank_account_id' => AccountingService::accountFor('bank')->id,
        ], $accountant);

        $this->assertSame(VoucherStatus::Posted, $voucher->status);
        $this->assertSame($accountant->id, $voucher->posted_by);
        $this->assertNotNull($voucher->journal_entry_id);
    }

    public function test_closed_period_blocks_finance_document_creation_without_leaving_a_draft(): void
    {
        $accountant = User::factory()->accountant()->create();

        AccountingPeriod::query()
            ->forDate(now())
            ->firstOrFail()
            ->update(['status' => AccountingPeriodStatus::Closed]);

        try {
            FinanceDocumentService::createInvoice([
                'type' => 'sales',
                'customer_id' => $this->customer->id,
                'invoice_date' => now()->toDateString(),
                'lines' => [[
                    'description' => 'Should not be saved',
                    'quantity' => 1,
                    'unit_price' => 100,
                ]],
            ], $accountant);

            $this->fail('Closed accounting period should block creation.');
        } catch (ValidationException) {
            // expected
        }

        $this->assertSame(0, Invoice::query()->count());
    }

    private function draftInvoice(User $actor): Invoice
    {
        return InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $this->customer->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Draft invoice line',
                'quantity' => 1,
                'unit_price' => 100,
                'discount' => 0,
                'tax_rate' => 0,
            ]],
        ], $actor);
    }

    private function createJournalEntryThroughForm(): void
    {
        Livewire::test(CreateJournalEntry::class)
            ->fillForm([
                'entry_date' => now()->toDateString(),
                'description' => 'Approval journal',
                'lines' => $this->journalLines(100),
            ])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    private function createInvoiceThroughForm(): void
    {
        Livewire::test(CreateInvoice::class)
            ->fillForm([
                'type' => 'sales',
                'customer_id' => $this->customer->id,
                'invoice_date' => now()->toDateString(),
                'lines' => [[
                    'description' => 'Approval invoice line',
                    'quantity' => 1,
                    'unit_price' => 100,
                    'discount' => 0,
                    'tax_rate' => 0,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    private function createCreditNoteThroughForm(): void
    {
        Livewire::test(CreateCreditNote::class)
            ->fillForm([
                'customer_id' => $this->customer->id,
                'credit_note_date' => now()->toDateString(),
                'reason' => 'Approval credit note',
                'lines' => [[
                    'description' => 'Approval credit line',
                    'quantity' => 1,
                    'unit_price' => 100,
                    'tax_rate' => 0,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    private function createVoucherThroughForm(): void
    {
        Livewire::test(CreatePaymentVoucher::class)
            ->fillForm([
                'type' => VoucherType::Receipt->value,
                'voucher_date' => now()->toDateString(),
                'customer_id' => $this->customer->id,
                'amount' => 150,
                'bank_account_id' => AccountingService::accountFor('bank')->id,
                'payment_method' => 'bank_transfer',
            ])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function journalLines(float $amount): array
    {
        return [
            [
                'account_id' => AccountingService::accountFor('accounts_receivable')->id,
                'debit' => $amount,
                'credit' => 0,
            ],
            [
                'account_id' => AccountingService::accountFor('sales_revenue')->id,
                'debit' => 0,
                'credit' => $amount,
            ],
        ];
    }
}
