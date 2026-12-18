<?php

namespace Tests\Feature\Finance;

use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Filament\Resources\JournalEntries\Pages\ListJournalEntries;
use App\Filament\Resources\PaymentVouchers\Pages\ListPaymentVouchers;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\FinanceDocumentReviewService;
use App\Services\FinanceDocumentService;
use App\Services\InvoiceService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class FinanceDocumentReviewFlagTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->customer = Customer::factory()->create(['customer_name' => 'Review Customer']);
    }

    public function test_invoice_can_be_flagged_and_resolved_by_any_finance_user(): void
    {
        $accountant = User::factory()->accountant()->create();
        $manager = User::factory()->manager()->create();

        $invoice = $this->postedInvoice($accountant);

        $flagged = FinanceDocumentReviewService::flag($invoice, $accountant, 'Check invoice amount');

        $this->assertTrue($flagged->isFlagged());
        $this->assertSame('Check invoice amount', $flagged->flag_reason);
        $this->assertSame($accountant->id, $flagged->flagged_by);

        $resolved = FinanceDocumentReviewService::resolveFlag($flagged, $manager, 'Verified');

        $this->assertFalse($resolved->isFlagged());
        $this->assertSame($manager->id, $resolved->flag_resolved_by);
        $this->assertSame('Verified', $resolved->flag_resolution_notes);
    }

    public function test_posted_receipt_voucher_can_be_flagged_and_resolved(): void
    {
        $accountant = User::factory()->accountant()->create();
        $generalAccountant = User::factory()->generalAccountant()->create();

        $voucher = $this->postedVoucher($accountant);

        $flagged = FinanceDocumentReviewService::flag($voucher, $accountant, 'Confirm bank credit');

        $this->assertTrue($flagged->isFlagged());
        $this->assertSame('Confirm bank credit', $flagged->flag_reason);

        $resolved = FinanceDocumentReviewService::resolveFlag($flagged, $generalAccountant, 'Bank credit confirmed');

        $this->assertFalse($resolved->isFlagged());
        $this->assertSame($generalAccountant->id, $resolved->flag_resolved_by);
        $this->assertSame('Bank credit confirmed', $resolved->flag_resolution_notes);
    }

    public function test_posted_journal_entry_can_be_flagged_without_unlocking_accounting_fields(): void
    {
        $accountant = User::factory()->accountant()->create();
        $auditor = User::factory()->auditor()->create();

        $journal = $this->postedJournal($accountant);

        $flagged = FinanceDocumentReviewService::flag($journal, $accountant, 'Review journal description');

        $this->assertTrue($flagged->isFlagged());
        $this->assertSame('Review journal description', $flagged->flag_reason);

        $resolved = FinanceDocumentReviewService::resolveFlag($flagged, $auditor, 'Reviewed');

        $this->assertFalse($resolved->isFlagged());
        $this->assertSame($auditor->id, $resolved->flag_resolved_by);

        $this->expectException(ValidationException::class);

        AccountingService::updateEntry($resolved, [
            'entry_date' => now()->toDateString(),
            'description' => 'Attempted edit',
            'lines' => $this->journalLines(100),
        ], $accountant);
    }

    public function test_non_finance_users_cannot_flag_or_resolve_documents(): void
    {
        $accountant = User::factory()->accountant()->create();
        $warehouseManager = User::factory()->warehouseManager()->create();

        $voucher = $this->postedVoucher($accountant);

        try {
            FinanceDocumentReviewService::flag($voucher, $warehouseManager, 'Not allowed');
            $this->fail('Warehouse manager should not be able to flag finance documents.');
        } catch (ValidationException) {
            $this->assertFalse($voucher->fresh()->isFlagged());
        }

        $flagged = FinanceDocumentReviewService::flag($voucher, $accountant, 'Allowed');

        try {
            FinanceDocumentReviewService::resolveFlag($flagged, $warehouseManager, 'Not allowed');
            $this->fail('Warehouse manager should not be able to resolve finance flags.');
        } catch (ValidationException) {
            $this->assertTrue($flagged->fresh()->isFlagged());
        }
    }

    public function test_void_reversed_and_cancelled_documents_cannot_be_flagged(): void
    {
        $admin = User::factory()->admin()->create();
        $accountant = User::factory()->accountant()->create();

        $voidInvoice = $this->postedInvoice($accountant);
        InvoiceService::void($voidInvoice, $admin, 'Test void');

        try {
            FinanceDocumentReviewService::flag($voidInvoice->fresh(), $accountant, 'Cannot flag');
            $this->fail('Void invoice should not be flaggable.');
        } catch (ValidationException) {
            $this->assertFalse($voidInvoice->fresh()->isFlagged());
        }

        $journal = $this->postedJournal($accountant);
        AccountingService::reverse($journal, $admin, 'Test reversal');

        try {
            FinanceDocumentReviewService::flag($journal->fresh(), $accountant, 'Cannot flag');
            $this->fail('Reversed journal should not be flaggable.');
        } catch (ValidationException) {
            $this->assertFalse($journal->fresh()->isFlagged());
        }

        $voucher = $this->postedVoucher($accountant);
        $voucher->update(['status' => VoucherStatus::Cancelled]);

        try {
            FinanceDocumentReviewService::flag($voucher->fresh(), $accountant, 'Cannot flag');
            $this->fail('Cancelled voucher should not be flaggable.');
        } catch (ValidationException) {
            $this->assertFalse($voucher->fresh()->isFlagged());
        }
    }

    public function test_voucher_and_journal_tables_expose_flag_and_resolve_actions_to_finance_users(): void
    {
        $accountant = User::factory()->accountant()->create();
        $voucher = $this->postedVoucher($accountant);
        $journal = $this->postedJournal($accountant);

        $this->actingAs($accountant);

        Livewire::test(ListPaymentVouchers::class)
            ->assertTableActionVisible('flag', $voucher)
            ->assertTableActionHidden('resolveFlag', $voucher);

        Livewire::test(ListJournalEntries::class)
            ->assertTableActionVisible('flag', $journal)
            ->assertTableActionHidden('resolveFlag', $journal);

        FinanceDocumentReviewService::flag($voucher, $accountant, 'Review voucher');
        FinanceDocumentReviewService::flag($journal, $accountant, 'Review journal');

        Livewire::test(ListPaymentVouchers::class)
            ->assertTableActionHidden('flag', $voucher->fresh())
            ->assertTableActionVisible('resolveFlag', $voucher->fresh());

        Livewire::test(ListJournalEntries::class)
            ->assertTableActionHidden('flag', $journal->fresh())
            ->assertTableActionVisible('resolveFlag', $journal->fresh());
    }

    private function postedInvoice(User $actor): Invoice
    {
        return FinanceDocumentService::createInvoice([
            'type' => 'sales',
            'customer_id' => $this->customer->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Flag test line',
                'quantity' => 1,
                'unit_price' => 100,
                'discount' => 0,
                'tax_rate' => 0,
            ]],
        ], $actor);
    }

    private function postedVoucher(User $actor): PaymentVoucher
    {
        return FinanceDocumentService::createPaymentVoucher([
            'type' => VoucherType::Receipt->value,
            'voucher_date' => now()->toDateString(),
            'party_type' => Customer::class,
            'party_id' => $this->customer->id,
            'party_name' => $this->customer->customer_name,
            'amount' => 200,
            'bank_account_id' => AccountingService::accountFor('bank')?->id,
        ], $actor);
    }

    private function postedJournal(User $actor): JournalEntry
    {
        return FinanceDocumentService::createJournalEntry([
            'entry_date' => now()->toDateString(),
            'description' => 'Flag test journal',
            'lines' => $this->journalLines(100),
        ], $actor);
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
