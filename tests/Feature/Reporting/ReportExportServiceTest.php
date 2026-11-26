<?php

namespace Tests\Feature\Reporting;

use App\Enums\ReportFormat;
use App\Enums\ReportType;
use App\Services\ReportExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class ReportExportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_can_be_exported_as_csv_and_xlsx(): void
    {
        $from = now()->startOfMonth();
        $to = now();

        $csv = ReportExportService::download(ReportType::OpenPurchaseOrders, $from, $to, ReportFormat::Csv);
        $xlsx = ReportExportService::download(ReportType::OpenPurchaseOrders, $from, $to, ReportFormat::Xlsx);

        $this->assertSame(200, $csv->getStatusCode());
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));
        $this->assertStringContainsString('PO Number', $this->streamedContent($csv));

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
