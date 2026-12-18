<?php

namespace Tests\Feature\Customers;

use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentVoucher;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\CreditNoteService;
use App\Services\CustomerAccountExporter;
use App\Services\CustomerAccountService;
use App\Services\InvoiceService;
use App\Services\PaymentVoucherService;
use Carbon\CarbonInterface;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_cards_are_accurate_per_customer_and_exclude_draft_and_void_invoices(): void
    {
        $customerA = Customer::factory()->create(['customer_name' => 'Customer Alpha']);
        $customerB = Customer::factory()->create(['customer_name' => 'Customer Beta']);

        $invoiceA1 = $this->createInvoice($customerA, 1000, dueDate: now()->addDays(10));
        $this->pay($customerA, $invoiceA1, 300);

        $this->createInvoice($customerA, 500, dueDate: now()->subDays(5));

        $invoiceA3 = $this->createInvoice($customerA, 200, dueDate: now()->addDays(5));
        $this->pay($customerA, $invoiceA3, 200);

        $this->createInvoice($customerA, 700, dueDate: now()->subDay(), post: false);

        $voidCandidate = $this->createInvoice($customerA, 400, dueDate: now()->addDays(3));
        InvoiceService::void($voidCandidate, $this->admin, 'Void test');

        $this->createInvoice($customerB, 800, dueDate: now()->addDays(10));

        $summaryA = CustomerAccountService::summary($customerA);
        $summaryB = CustomerAccountService::summary($customerB);

        $this->assertSame(1700.0, $summaryA['total_invoiced']);
        $this->assertSame(500.0, $summaryA['total_paid']);
        $this->assertSame(1200.0, $summaryA['total_pending']);
        $this->assertSame(500.0, $summaryA['overdue_amount']);
        $this->assertSame(1, $summaryA['draft_invoice_count']);
        $this->assertSame(700.0, $summaryA['draft_total']);
        $this->assertSame(5, $summaryA['invoices']->count());

        $this->assertSame(800.0, $summaryB['total_invoiced']);
        $this->assertSame(0.0, $summaryB['total_paid']);
        $this->assertSame(800.0, $summaryB['total_pending']);
        $this->assertSame(0.0, $summaryB['overdue_amount']);
        $this->assertSame(0, $summaryB['draft_invoice_count']);

        $htmlA = (string) CustomerAccountService::renderSummaryHtml($customerA);
        $htmlB = (string) CustomerAccountService::renderSummaryHtml($customerB);

        $this->assertStringContainsString('1,700.00', $htmlA);
        $this->assertStringContainsString('500.00', $htmlA);
        $this->assertStringContainsString('1,200.00', $htmlA);
        $this->assertStringContainsString('text-gray-900 dark:text-gray-100', $htmlA);
        $this->assertStringContainsString('text-success-700 dark:text-success-400', $htmlA);
        $this->assertStringContainsString('text-warning-700 dark:text-warning-400', $htmlA);
        $this->assertStringContainsString('text-danger-700 dark:text-danger-400', $htmlA);
        $this->assertStringContainsString('text-gray-500 dark:text-gray-400', $htmlA);
        $this->assertStringContainsString('Draft invoices are excluded from the cards', $htmlA);
        $this->assertStringNotContainsString($invoiceA1->number, $htmlB);
        $this->assertStringContainsString('800.00', $htmlB);
    }

    public function test_credit_notes_reduce_pending_and_overdue_balances(): void
    {
        $customer = Customer::factory()->create();

        $invoice = $this->createInvoice($customer, 1000, dueDate: now()->subDays(3));

        $creditNote = CreditNoteService::create([
            'customer_id' => $customer->id,
            'invoice_id' => $invoice->id,
            'credit_note_date' => now()->toDateString(),
            'reason' => 'Short delivery',
            'lines' => [[
                'description' => 'Short delivery adjustment',
                'quantity' => 1,
                'unit_price' => 400,
                'tax_rate' => 0,
            ]],
        ], $this->admin);

        CreditNoteService::post($creditNote, $this->admin);

        $summary = CustomerAccountService::summary($customer->fresh());

        $this->assertSame(1000.0, $summary['total_invoiced']);
        $this->assertSame(0.0, $summary['total_paid']);
        $this->assertSame(400.0, $summary['total_credited']);
        $this->assertSame(600.0, $summary['total_pending']);
        $this->assertSame(600.0, $summary['overdue_amount']);
    }

    public function test_unposted_receipt_voucher_is_not_counted_as_paid(): void
    {
        $customer = Customer::factory()->create();

        $invoice = $this->createInvoice($customer, 1000);

        PaymentVoucherService::create([
            'type' => 'receipt',
            'voucher_date' => now()->toDateString(),
            'party_type' => Customer::class,
            'party_id' => $customer->id,
            'party_name' => $customer->customer_name,
            'amount' => 400,
            'bank_account_id' => AccountingService::accountFor('bank')?->id,
            'allocations' => [[
                'invoice_id' => $invoice->id,
                'amount' => 400,
            ]],
        ], $this->admin);

        $summary = CustomerAccountService::summary($customer);

        $this->assertSame(0.0, $summary['total_paid']);
        $this->assertSame(1000.0, $summary['total_pending']);
        $this->assertSame(1, $summary['payments']->count());
    }

    public function test_pdf_export_contains_customer_account_cards_and_invoice_data(): void
    {
        $customerA = Customer::factory()->create([
            'customer_name' => 'Export Alpha',
            'phone_number' => '08055556666',
        ]);
        $customerB = Customer::factory()->create(['customer_name' => 'Export Beta']);

        $invoiceA = $this->createInvoice($customerA, 1000, dueDate: now()->addDays(10));
        $this->pay($customerA, $invoiceA, 300);
        $draftA = $this->createInvoice($customerA, 250, dueDate: now()->addDays(3), post: false);

        $invoiceB = $this->createInvoice($customerB, 900, dueDate: now()->addDays(10));

        $response = CustomerAccountExporter::pdf($customerA);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString(
            "customer-account-{$customerA->id}-".now()->format('Ymd').'.pdf',
            (string) $response->headers->get('content-disposition'),
        );
        $this->assertStringStartsWith('%PDF', $this->streamedContent($response));

        $html = view('pdf.customer-account', [
            'customer' => $customerA,
            'summary' => CustomerAccountService::summary($customerA),
            'generatedAt' => now(),
        ])->render();

        $this->assertStringContainsString('Export Alpha', $html);
        $this->assertStringContainsString($invoiceA->number, $html);
        $this->assertStringContainsString($draftA->number, $html);
        $this->assertStringContainsString('1,000.00', $html);
        $this->assertStringContainsString('300.00', $html);
        $this->assertStringContainsString('700.00', $html);
        $this->assertStringContainsString('Draft', $html);
        $this->assertStringNotContainsString($invoiceB->number, $html);
        $this->assertStringNotContainsString('Export Beta', $html);
    }

    public function test_xlsx_export_contains_summary_rows_and_invoice_payment_tables(): void
    {
        $customer = Customer::factory()->create(['customer_name' => 'Excel Customer']);
        $invoice = $this->createInvoice($customer, 1000);
        $voucher = $this->pay($customer, $invoice, 300);

        $response = CustomerAccountExporter::xlsx($customer);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type'),
        );
        $this->assertStringContainsString(
            "customer-account-{$customer->id}-".now()->format('Ymd').'.xlsx',
            (string) $response->headers->get('content-disposition'),
        );

        $content = $this->streamedContent($response);
        $this->assertStringStartsWith('PK', $content);

        $allRows = $this->readXlsxRows($content);

        $this->assertStringContainsString('Excel Customer', $allRows);
        $this->assertStringContainsString('Account Summary', $allRows);
        $this->assertStringContainsString('Invoiced', $allRows);
        $this->assertStringContainsString('Paid', $allRows);
        $this->assertStringContainsString('Pending', $allRows);
        $this->assertStringContainsString('Overdue', $allRows);
        $this->assertStringContainsString($invoice->number, $allRows);
        $this->assertStringContainsString($voucher->number, $allRows);
        $this->assertStringContainsString('1000', $allRows);
        $this->assertStringContainsString('300', $allRows);
    }

    public function test_customer_edit_page_has_working_account_export_actions(): void
    {
        $customer = Customer::factory()->create(['customer_name' => 'Header Export Customer']);
        $this->createInvoice($customer, 500);

        $this->actingAs($this->admin);

        $date = now()->format('Ymd');

        Livewire::test(EditCustomer::class, ['record' => $customer->getKey()])
            ->assertSuccessful()
            ->callAction('exportCustomerAccountPdf')
            ->assertFileDownloaded("customer-account-{$customer->id}-{$date}.pdf", null, 'application/pdf')
            ->callAction('exportCustomerAccountXlsx')
            ->assertFileDownloaded(
                "customer-account-{$customer->id}-{$date}.xlsx",
                null,
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            );
    }

    public function test_customer_account_modals_expose_export_actions(): void
    {
        $customer = Customer::factory()->create(['customer_name' => 'Modal Export Customer']);
        $order = Order::factory()->create(['customer_id' => $customer->id]);

        $this->actingAs($this->admin);

        Livewire::test(ManageOrders::class)
            ->mountTableAction('customerAccount', $order->id)
            ->assertMountedActionModalSee('Export PDF')
            ->assertMountedActionModalSee('Export Excel');

        Livewire::test(ListCustomers::class)
            ->mountTableAction('accountSummary', $customer->id)
            ->assertMountedActionModalSee('Export PDF')
            ->assertMountedActionModalSee('Export Excel');
    }

    private function createInvoice(
        Customer $customer,
        float $amount,
        ?CarbonInterface $dueDate = null,
        bool $post = true,
    ): Invoice {
        $invoice = InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $customer->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => ($dueDate ?? now()->addDays(30))->toDateString(),
            'lines' => [[
                'description' => 'Account test item',
                'quantity' => 1,
                'unit_price' => $amount,
                'tax_rate' => 0,
            ]],
        ], $this->admin);

        if ($post) {
            $invoice = InvoiceService::post($invoice, $this->admin);
        }

        return $invoice;
    }

    private function pay(Customer $customer, Invoice $invoice, float $amount): PaymentVoucher
    {
        $voucher = PaymentVoucherService::create([
            'type' => 'receipt',
            'voucher_date' => now()->toDateString(),
            'party_type' => Customer::class,
            'party_id' => $customer->id,
            'party_name' => $customer->customer_name,
            'amount' => $amount,
            'bank_account_id' => AccountingService::accountFor('bank')?->id,
            'allocations' => [[
                'invoice_id' => $invoice->id,
                'amount' => $amount,
            ]],
        ], $this->admin);

        return PaymentVoucherService::post($voucher, $this->admin);
    }

    private function streamedContent(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        return is_string($content) ? $content : '';
    }

    private function readXlsxRows(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'customer_account_test_').'.xlsx';
        file_put_contents($path, $content);

        $rows = [];
        $reader = new Reader;
        $reader->open($path);

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = implode('|', array_map(
                    fn ($cell): string => (string) $cell->getValue(),
                    $row->getCells(),
                ));
            }
        }

        $reader->close();
        @unlink($path);

        return implode("\n", $rows);
    }
}
