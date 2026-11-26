<?php

namespace Tests\Feature\Finance;

use App\Enums\VoucherType;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Services\CreditNoteService;
use App\Services\FinanceDocumentExporter;
use App\Services\InvoiceService;
use App\Services\PaymentVoucherService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class FinanceDocumentExporterTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actor = User::factory()->admin()->create();
        $this->customer = Customer::factory()->create(['customer_name' => 'PDF Customer']);
    }

    public function test_an_invoice_can_be_downloaded_as_pdf(): void
    {
        $invoice = InvoiceService::post($this->invoice(), $this->actor);

        $response = FinanceDocumentExporter::invoice($invoice);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $this->streamedContent($response));
    }

    public function test_an_invoice_pdf_can_be_downloaded_from_the_view_page(): void
    {
        $invoice = InvoiceService::post($this->invoice(), $this->actor);

        $this->actingAs($this->actor);

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
            ->callAction('pdf')
            ->assertFileDownloaded('invoice-'.$invoice->number.'.pdf', null, 'application/pdf');
    }

    public function test_a_credit_note_can_be_downloaded_as_pdf(): void
    {
        $invoice = InvoiceService::post($this->invoice(), $this->actor);

        $creditNote = CreditNoteService::post(CreditNoteService::create([
            'customer_id' => $this->customer->id,
            'invoice_id' => $invoice->id,
            'credit_note_date' => now()->toDateString(),
            'reason' => 'PDF test',
            'lines' => [[
                'description' => 'Adjustment',
                'quantity' => 1,
                'unit_price' => 100,
            ]],
        ], $this->actor), $this->actor);

        $response = FinanceDocumentExporter::creditNote($creditNote);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('%PDF', $this->streamedContent($response));
    }

    public function test_a_payment_voucher_can_be_downloaded_as_pdf(): void
    {
        $invoice = InvoiceService::post($this->invoice(), $this->actor);

        $voucher = PaymentVoucherService::post(PaymentVoucherService::create([
            'type' => VoucherType::Receipt->value,
            'voucher_date' => now()->toDateString(),
            'party_name' => $this->customer->customer_name,
            'amount' => 100,
            'allocations' => [[
                'invoice_id' => $invoice->id,
                'amount' => 100,
            ]],
        ], $this->actor), $this->actor);

        $response = FinanceDocumentExporter::voucher($voucher);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('%PDF', $this->streamedContent($response));
    }

    private function streamedContent(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        return is_string($content) ? $content : '';
    }

    private function invoice(): Invoice
    {
        return InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $this->customer->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'PDF item',
                'quantity' => 1,
                'unit_price' => 500,
            ]],
        ], $this->actor);
    }
}
