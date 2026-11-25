<?php

namespace App\Services;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsrReconciliationExporter
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function xlsx(array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows): void {
            $path = tempnam(sys_get_temp_dir(), 'csr_reconciliation_').'.xlsx';
            $writer = new Writer;
            $writer->openToFile($path);

            $writer->addRow(Row::fromValues(['Elkris Bio-Health Foods Nig Ltd']));
            $writer->addRow(Row::fromValues(['CSR Stock Reconciliation']));
            $writer->addRow(Row::fromValues(['Generated At', now()->format('d/m/Y H:i')]));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues([
                'CSR',
                'State',
                'Issued',
                'In Transit',
                'Sold',
                'Returned',
                'Expected Stock',
                'Actual Stock',
                'Variance',
            ]));

            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues([
                    $row['csr']->name,
                    $row['csr']->state?->name ?? 'N/A',
                    $row['issued'],
                    $row['in_transit'],
                    $row['sold'],
                    $row['returned'],
                    $row['expected'],
                    $row['actual'],
                    $row['variance'],
                ]));
            }

            $writer->close();

            readfile($path);
            unlink($path);
        }, 'csr-reconciliation-'.now()->format('Ymd_His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
