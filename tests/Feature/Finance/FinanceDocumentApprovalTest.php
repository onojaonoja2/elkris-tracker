<?php

namespace Tests\Feature\Finance;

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
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
use App\Models\User;
use App\Services\AccountingService;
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

    public function test_accountant_created_documents_wait_for_approval(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $this->createJournalEntryThroughForm();

        $this->assertDatabaseHas('journal_entries', [
            'description' => 'Approval journal',
            'status' => JournalEntryStatus::Draft->value,
            'posted_by' => null,
        ]);

        $this->createInvoiceThroughForm();

        $this->assertDatabaseHas('invoices', [
            'customer_id' => $this->customer->id,
            'status' => InvoiceStatus::Draft->value,
            'posted_by' => null,
        ]);

        $this->createCreditNoteThroughForm();

        $this->assertDatabaseHas('credit_notes', [
            'customer_id' => $this->customer->id,
            'status' => DocumentStatus::Draft->value,
            'posted_by' => null,
        ]);

        $this->createVoucherThroughForm();

        $this->assertDatabaseHas('payment_vouchers', [
            'party_id' => $this->customer->id,
            'status' => VoucherStatus::Draft->value,
            'posted_by' => null,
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

    public function test_only_approvers_can_approve_pending_documents(): void
    {
        $accountant = User::factory()->accountant()->create();
        $manager = User::factory()->manager()->create();
        $generalManager = User::factory()->generalManager()->create();

        $invoice = $this->pendingInvoice($accountant);

        foreach ([$accountant, $manager, $generalManager] as $blockedActor) {
            try {
                FinanceDocumentService::approve($invoice->fresh(), $blockedActor);
                $this->fail('A non-approver should not approve a finance document.');
            } catch (ValidationException) {
                $this->assertSame(InvoiceStatus::Draft, $invoice->fresh()->status);
            }
        }

        foreach ([
            User::factory()->generalAccountant()->create(),
            User::factory()->auditor()->create(),
            User::factory()->admin()->create(),
        ] as $approver) {
            $pending = $this->pendingInvoice($accountant);
            $approved = FinanceDocumentService::approve($pending->fresh(), $approver);

            $this->assertSame(InvoiceStatus::Posted, $approved->status);
            $this->assertSame($approver->id, $approved->posted_by);
        }
    }

    public function test_approval_is_visible_only_to_general_accountant_auditor_and_admin(): void
    {
        $invoice = $this->pendingInvoice(User::factory()->accountant()->create());

        $this->actingAs(User::factory()->accountant()->create());
        Livewire::test(ListInvoices::class)->assertTableActionHidden('approve', $invoice);

        $this->actingAs(User::factory()->manager()->create());
        Livewire::test(ListInvoices::class)->assertTableActionHidden('approve', $invoice);

        foreach ([
            User::factory()->generalAccountant()->create(),
            User::factory()->auditor()->create(),
            User::factory()->admin()->create(),
        ] as $approver) {
            $this->actingAs($approver);
            Livewire::test(ListInvoices::class)->assertTableActionVisible('approve', $invoice);
        }
    }

    public function test_accountant_can_edit_pending_documents_until_approval(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $journal = FinanceDocumentService::createJournalEntry([
            'entry_date' => now()->toDateString(),
            'description' => 'Editable journal',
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

        $creditNote = $this->pendingCreditNote($accountant);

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
        $this->assertSame(150.0, (float) $creditNote->fresh()->total);

        $invoice = $this->pendingInvoice($accountant);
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

        $voucher = $this->pendingVoucher($accountant);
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
    }

    public function test_approved_documents_are_locked(): void
    {
        $accountant = User::factory()->accountant()->create();
        $approver = User::factory()->generalAccountant()->create();

        $journal = FinanceDocumentService::createJournalEntry([
            'entry_date' => now()->toDateString(),
            'description' => 'Locked journal',
            'lines' => $this->journalLines(100),
        ], $accountant);

        FinanceDocumentService::approve($journal, $approver);

        $this->expectException(ValidationException::class);

        AccountingService::updateEntry($journal->fresh(), [
            'entry_date' => now()->toDateString(),
            'description' => 'Should fail',
            'lines' => $this->journalLines(100),
        ], $accountant);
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

    private function pendingInvoice(User $accountant): Invoice
    {
        return FinanceDocumentService::createInvoice([
            'type' => 'sales',
            'customer_id' => $this->customer->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Pending invoice line',
                'quantity' => 1,
                'unit_price' => 100,
                'discount' => 0,
                'tax_rate' => 0,
            ]],
        ], $accountant);
    }

    private function pendingCreditNote(User $accountant): CreditNote
    {
        return FinanceDocumentService::createCreditNote([
            'customer_id' => $this->customer->id,
            'credit_note_date' => now()->toDateString(),
            'reason' => 'Pending credit note',
            'lines' => [[
                'description' => 'Pending line',
                'quantity' => 1,
                'unit_price' => 100,
                'tax_rate' => 0,
            ]],
        ], $accountant);
    }

    private function pendingVoucher(User $accountant): PaymentVoucher
    {
        return FinanceDocumentService::createPaymentVoucher([
            'type' => VoucherType::Receipt->value,
            'voucher_date' => now()->toDateString(),
            'party_type' => Customer::class,
            'party_id' => $this->customer->id,
            'party_name' => $this->customer->customer_name,
            'amount' => 150,
            'bank_account_id' => AccountingService::accountFor('bank')->id,
        ], $accountant);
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
