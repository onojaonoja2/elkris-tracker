<?php

namespace Tests\Feature\Statements;

use App\Models\Customer;
use App\Models\SalesRecord;
use App\Models\User;
use App\Services\CustomerStatementExporter;
use App\Services\CustomerStatementService;
use App\Services\DebtorAgeingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class CustomerStatementExporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_exports_a_customer_statement_as_pdf_and_xlsx(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create([
            'customer_name' => 'Export Customer',
            'phone_number' => '08055556666',
        ]);

        SalesRecord::factory()->create([
            'customer_id' => $customer->id,
            'agent_id' => $accountant->id,
            'is_credit' => true,
            'status' => 'approved',
            'credit_status' => 'pending_payment',
            'total_value' => 750,
            'expected_collection_date' => now()->addDays(7)->toDateString(),
            'products' => [
                ['product_name' => 'Export Product', 'grammage' => 1000, 'quantity' => 1, 'price' => 750],
            ],
        ]);

        $statement = CustomerStatementService::build($customer, Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));

        $pdf = CustomerStatementExporter::pdf($statement);

        $this->assertSame(200, $pdf->getStatusCode());
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $this->streamedContent($pdf));

        $xlsx = CustomerStatementExporter::xlsx($statement);

        $this->assertSame(200, $xlsx->getStatusCode());
        $this->assertStringStartsWith('PK', $this->streamedContent($xlsx));
    }

    public function test_the_customer_statement_template_uses_the_naira_symbol_in_transaction_lines(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create([
            'customer_name' => 'Naira Symbol Customer',
        ]);

        SalesRecord::factory()->create([
            'customer_id' => $customer->id,
            'agent_id' => $accountant->id,
            'is_credit' => true,
            'status' => 'approved',
            'credit_status' => 'pending_payment',
            'total_value' => 750,
            'expected_collection_date' => now()->addDays(7)->toDateString(),
        ]);

        $statement = CustomerStatementService::build($customer, Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));

        $html = view('pdf.customer-statement', $statement)->render();

        $this->assertStringContainsString('₦', $html);
        $this->assertStringNotContainsString('&amp;#8358;', $html);
    }

    public function test_it_exports_the_ageing_report_as_pdf_and_xlsx(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create([
            'customer_name' => 'Ageing Export Customer',
        ]);

        SalesRecord::factory()->create([
            'customer_id' => $customer->id,
            'agent_id' => $accountant->id,
            'is_credit' => true,
            'status' => 'approved',
            'credit_status' => 'pending_payment',
            'total_value' => 900,
            'expected_collection_date' => now()->subDays(45)->toDateString(),
        ]);

        $rows = DebtorAgeingService::rows(now());

        $pdf = CustomerStatementExporter::ageingPdf($rows, now());
        $this->assertSame(200, $pdf->getStatusCode());
        $this->assertStringStartsWith('%PDF', $this->streamedContent($pdf));

        $xlsx = CustomerStatementExporter::ageingXlsx($rows, now());
        $this->assertSame(200, $xlsx->getStatusCode());
        $this->assertStringStartsWith('PK', $this->streamedContent($xlsx));
    }

    private function streamedContent(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        return is_string($content) ? $content : '';
    }
}
