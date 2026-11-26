<?php

namespace Tests\Feature\Finance;

use App\Enums\StatutoryRemittanceType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\InvoiceService;
use App\Services\PaymentVoucherService;
use App\Services\TaxStatutoryService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaxStatutoryTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actor = User::factory()->admin()->create();
    }

    public function test_a_purchase_invoice_records_withholding_tax(): void
    {
        $invoice = $this->purchaseInvoice(1000, 7.5, 5);

        $this->assertSame(50.0, (float) $invoice->wht_amount);
        $this->assertSame(5.0, (float) $invoice->wht_rate);
        $this->assertSame(1075.0, (float) $invoice->total);
    }

    public function test_withholding_tax_is_withheld_from_a_supplier_payment(): void
    {
        $invoice = InvoiceService::post($this->purchaseInvoice(1000, 7.5, 5), $this->actor);

        $voucher = PaymentVoucherService::create([
            'type' => 'payment',
            'voucher_date' => now()->toDateString(),
            'party_type' => Supplier::class,
            'party_id' => $invoice->supplier_id,
            'party_name' => $invoice->supplier?->name ?? 'Supplier',
            'amount' => 1075,
            'wht_base' => 1000,
            'wht_rate' => 5,
            'allocations' => [[
                'invoice_id' => $invoice->id,
                'amount' => 1075,
            ]],
        ], $this->actor);

        $this->assertSame(50.0, (float) $voucher->wht_amount);

        $voucher = PaymentVoucherService::post($voucher, $this->actor);

        $entry = $voucher->journalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(1075.0, (float) $lines['2000']->debit);
        $this->assertSame(1025.0, (float) $lines['1010']->credit);
        $this->assertSame(50.0, (float) $lines['2460']->credit);

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status->value);
    }

    public function test_the_wht_schedule_tracks_expected_withheld_and_remitted_tax(): void
    {
        $invoice = InvoiceService::post($this->purchaseInvoice(1000, 7.5, 5), $this->actor);

        $voucher = PaymentVoucherService::create([
            'type' => 'payment',
            'voucher_date' => now()->toDateString(),
            'party_type' => Supplier::class,
            'party_id' => $invoice->supplier_id,
            'party_name' => $invoice->supplier?->name ?? 'Supplier',
            'amount' => 1075,
            'wht_base' => 1000,
            'wht_rate' => 5,
            'allocations' => [['invoice_id' => $invoice->id, 'amount' => 1075]],
        ], $this->actor);

        PaymentVoucherService::post($voucher, $this->actor);

        $summary = TaxStatutoryService::whtSummary(now()->startOfMonth(), now());

        $this->assertSame(50.0, $summary['expected_wht']);
        $this->assertSame(50.0, $summary['withheld_wht']);
        $this->assertSame(0.0, $summary['remitted_wht']);
        $this->assertSame(50.0, $summary['outstanding_wht']);
    }

    public function test_a_wht_remittance_clears_the_liability_and_posts_to_the_bank(): void
    {
        $invoice = InvoiceService::post($this->purchaseInvoice(1000, 7.5, 5), $this->actor);

        $voucher = PaymentVoucherService::create([
            'type' => 'payment',
            'voucher_date' => now()->toDateString(),
            'party_type' => Supplier::class,
            'party_id' => $invoice->supplier_id,
            'party_name' => $invoice->supplier?->name ?? 'Supplier',
            'amount' => 1075,
            'wht_base' => 1000,
            'wht_rate' => 5,
            'allocations' => [['invoice_id' => $invoice->id, 'amount' => 1075]],
        ], $this->actor);
        PaymentVoucherService::post($voucher, $this->actor);

        $bank = AccountingService::accountFor('bank');
        $remittance = TaxStatutoryService::remit(
            StatutoryRemittanceType::Wht,
            50,
            now()->toDateString(),
            $bank,
            $this->actor,
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
            'WHT-001',
        );

        $this->assertSame(50.0, (float) $remittance->amount);
        $this->assertNotNull($remittance->journal_entry_id);
        $this->assertSame(0.0, TaxStatutoryService::liabilityOutstanding(StatutoryRemittanceType::Wht));

        $entry = $remittance->journalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(50.0, (float) $lines['2460']->debit);
        $this->assertSame(50.0, (float) $lines['1010']->credit);

        $this->expectException(ValidationException::class);

        TaxStatutoryService::remit(
            StatutoryRemittanceType::Wht,
            1,
            now(),
            $bank,
            $this->actor,
            now()->startOfMonth(),
            now()->endOfMonth(),
        );
    }

    public function test_the_vat_return_compares_output_and_input_vat(): void
    {
        $customer = Customer::factory()->create();
        $supplier = Supplier::factory()->create();

        $sales = InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $customer->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Sale',
                'quantity' => 1,
                'unit_price' => 1000,
                'tax_rate' => 7.5,
            ]],
        ], $this->actor);
        InvoiceService::post($sales, $this->actor);

        $purchase = InvoiceService::create([
            'type' => 'purchase',
            'supplier_id' => $supplier->id,
            'vendor_name' => $supplier->name,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Purchase',
                'quantity' => 1,
                'unit_price' => 500,
                'tax_rate' => 7.5,
            ]],
        ], $this->actor);
        InvoiceService::post($purchase, $this->actor);

        $summary = TaxStatutoryService::vatSummary(now()->startOfMonth(), now());

        $this->assertSame(75.0, $summary['output_vat']);
        $this->assertSame(37.5, $summary['input_vat']);
        $this->assertSame(37.5, $summary['net_vat']);
        $this->assertCount(1, $summary['sales']);
        $this->assertCount(1, $summary['purchases']);
    }

    private function purchaseInvoice(float $subtotal, float $taxRate, float $whtRate): Invoice
    {
        $supplier = Supplier::factory()->create();

        return InvoiceService::create([
            'type' => 'purchase',
            'supplier_id' => $supplier->id,
            'vendor_name' => $supplier->name,
            'invoice_date' => now()->toDateString(),
            'wht_rate' => $whtRate,
            'lines' => [[
                'description' => 'Packaging materials',
                'quantity' => 1,
                'unit_price' => $subtotal,
                'tax_rate' => $taxRate,
            ]],
        ], $this->actor);
    }
}
