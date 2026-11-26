<?php

namespace Tests\Feature\Finance;

use App\Enums\InvoiceStatus;
use App\Enums\VoucherType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\SalesRecord;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\CreditNoteService;
use App\Services\InvoiceService;
use App\Services\PaymentVoucherService;
use App\Services\SalesRecordService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InvoicingTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actor = User::factory()->admin()->create();
        $this->customer = Customer::factory()->create(['customer_name' => 'Invoice Customer']);
    }

    public function test_a_sales_invoice_posts_receivable_revenue_and_vat(): void
    {
        $invoice = $this->salesInvoice();
        $invoice = InvoiceService::post($invoice, $this->actor);

        $this->assertSame(InvoiceStatus::Posted, $invoice->status);
        $this->assertNotNull($invoice->journal_entry_id);
        $this->assertSame(1075.0, (float) $invoice->total);

        $entry = $invoice->journalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(1075.0, (float) $lines['1100']->debit);
        $this->assertSame(1000.0, (float) $lines['4000']->credit);
        $this->assertSame(75.0, (float) $lines['2100']->credit);
    }

    public function test_invoice_numbers_are_sequential(): void
    {
        $first = $this->salesInvoice();
        $second = $this->salesInvoice();

        $this->assertSame('INV-'.now()->year.'-000001', $first->number);
        $this->assertSame('INV-'.now()->year.'-000002', $second->number);
    }

    public function test_a_receipt_voucher_marks_the_invoice_as_paid(): void
    {
        $invoice = InvoiceService::post($this->salesInvoice(), $this->actor);

        $voucher = PaymentVoucherService::create([
            'type' => VoucherType::Receipt->value,
            'voucher_date' => now()->toDateString(),
            'party_type' => Customer::class,
            'party_id' => $this->customer->id,
            'party_name' => $this->customer->customer_name,
            'amount' => 1075,
            'allocations' => [[
                'invoice_id' => $invoice->id,
                'amount' => 1075,
            ]],
        ], $this->actor);

        $voucher = PaymentVoucherService::post($voucher, $this->actor);
        $invoice->refresh();

        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(1075.0, (float) $invoice->amount_paid);
        $this->assertSame(0.0, (float) $invoice->balance);

        $entry = $voucher->journalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(1075.0, (float) $lines['1010']->debit);
        $this->assertSame(1075.0, (float) $lines['1100']->credit);
    }

    public function test_a_credit_note_reduces_the_invoice_balance(): void
    {
        $invoice = InvoiceService::post($this->salesInvoice(), $this->actor);

        $creditNote = CreditNoteService::create([
            'customer_id' => $this->customer->id,
            'invoice_id' => $invoice->id,
            'credit_note_date' => now()->toDateString(),
            'reason' => 'Short delivery',
            'lines' => [[
                'description' => 'Short delivery adjustment',
                'quantity' => 1,
                'unit_price' => 400,
                'tax_rate' => 0,
            ]],
        ], $this->actor);

        $creditNote = CreditNoteService::post($creditNote, $this->actor);
        $invoice->refresh();

        $this->assertSame(400.0, (float) $invoice->amount_credited);
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->status);
        $this->assertSame(675.0, (float) $invoice->balance);

        $entry = $creditNote->journalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(400.0, (float) $lines['4000']->debit);
        $this->assertSame(400.0, (float) $lines['1100']->credit);
    }

    public function test_a_purchase_invoice_posts_to_accounts_payable(): void
    {
        $invoice = InvoiceService::create([
            'type' => 'purchase',
            'vendor_name' => 'Packaging Supplier Ltd',
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Cartons',
                'quantity' => 10,
                'unit_price' => 50,
                'tax_rate' => 0,
            ]],
        ], $this->actor);

        InvoiceService::post($invoice, $this->actor);

        $entry = $invoice->fresh()->journalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(500.0, (float) $lines['5100']->debit);
        $this->assertSame(500.0, (float) $lines['2000']->credit);
    }

    public function test_voiding_an_invoice_reverses_the_posting(): void
    {
        $invoice = InvoiceService::post($this->salesInvoice(), $this->actor);
        $invoice = InvoiceService::void($invoice, $this->actor, 'Wrong customer');

        $this->assertSame(InvoiceStatus::Void, $invoice->status);
        $this->assertSame(0.0, (float) $invoice->balance);

        $receivable = AccountingService::accountFor('accounts_receivable');
        $this->assertSame(
            0.0,
            AccountingService::accountBalance($receivable, now()),
        );
    }

    public function test_approving_a_credit_sale_posts_an_invoice_and_collection_posts_a_receipt(): void
    {
        $accountant = User::factory()->accountant()->create();
        $agent = User::factory()->rep()->create();

        $sale = SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->customer_name,
            'is_credit' => true,
            'status' => 'pending',
            'stock_source' => 'held',
            'total_value' => 1000,
            'payment_proof_path' => 'receipts/payment-proofs/sale.jpg',
            'products' => [[
                'product_name' => 'Ora Herbal Mix',
                'grammage' => 100,
                'quantity' => 2,
                'price' => 500,
            ]],
        ]);

        SalesRecordService::approve($sale, [], $accountant->id);

        $invoice = Invoice::query()->where('sales_record_id', $sale->id)->first();
        $this->assertNotNull($invoice);
        $this->assertSame(InvoiceStatus::Posted, $invoice->status);

        SalesRecordService::recordCollection($sale->fresh(), [
            'collected_amount' => 1000,
        ], $accountant->id);

        $invoice->refresh();

        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(1000.0, (float) $invoice->amount_paid);
        $this->assertDatabaseHas('payment_vouchers', [
            'type' => 'receipt',
            'amount' => 1000,
        ]);
    }

    public function test_a_receipt_cannot_allocate_more_than_the_invoice_balance(): void
    {
        $invoice = InvoiceService::post($this->salesInvoice(), $this->actor);

        $voucher = PaymentVoucherService::create([
            'type' => VoucherType::Receipt->value,
            'voucher_date' => now()->toDateString(),
            'party_type' => Customer::class,
            'party_id' => $this->customer->id,
            'party_name' => $this->customer->customer_name,
            'amount' => 2000,
            'allocations' => [[
                'invoice_id' => $invoice->id,
                'amount' => 2000,
            ]],
        ], $this->actor);

        $this->expectException(ValidationException::class);

        PaymentVoucherService::post($voucher, $this->actor);
    }

    private function salesInvoice(): Invoice
    {
        return InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $this->customer->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Ora Herbal Mix',
                'quantity' => 2,
                'unit_price' => 500,
                'discount' => 0,
                'tax_rate' => 7.5,
            ]],
        ], $this->actor);
    }
}
