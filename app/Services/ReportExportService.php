<?php

namespace App\Services;

use App\Enums\ReportFormat;
use App\Enums\ReportType;
use Carbon\CarbonInterface;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportService
{
    public static function download(
        ReportType $type,
        CarbonInterface $from,
        CarbonInterface $to,
        ReportFormat $format = ReportFormat::Csv,
    ): StreamedResponse {
        $data = ReportDataService::build($type, $from, $to);
        $filename = $type->slug().'-'.now()->format('Ymd_His').'.'.$format->extension();

        if ($format === ReportFormat::Xlsx) {
            return response()->streamDownload(function () use ($data): void {
                $path = tempnam(sys_get_temp_dir(), 'report_').'.xlsx';
                $writer = new Writer;
                $writer->openToFile($path);
                $writer->addRow(Row::fromValues([$data['title']]));
                $writer->addRow(Row::fromValues(['Generated', now()->format('d/m/Y H:i')]));
                $writer->addRow(Row::fromValues([]));
                $writer->addRow(Row::fromValues($data['headers']));

                foreach ($data['rows'] as $row) {
                    $writer->addRow(Row::fromValues($row));
                }

                $writer->close();
                readfile($path);
                unlink($path);
            }, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $data['headers']);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
