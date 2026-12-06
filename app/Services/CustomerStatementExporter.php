<?php

namespace App\Services;

use App\Support\PdfDownload;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerStatementExporter
{
    /**
     * @param  array<string, mixed>  $statement
     */
    public static function pdf(array $statement): StreamedResponse
    {
        $customer = $statement['customer'];
        $from = $statement['from'];
        $to = $statement['to'];

        $pdf = Pdf::loadView('pdf.customer-statement', $statement)
            ->setPaper('a4');

        return PdfDownload::stream(
            $pdf,
            "customer-statement-{$customer->id}-{$from->format('Ymd')}-{$to->format('Ymd')}.pdf",
        );
    }

    /**
     * @param  array<string, mixed>  $statement
     */
    public static function xlsx(array $statement): StreamedResponse
    {
        $customer = $statement['customer'];
        $from = $statement['from'];
        $to = $statement['to'];

        return response()->streamDownload(function () use ($statement): void {
            $path = tempnam(sys_get_temp_dir(), 'customer_statement_').'.xlsx';
            $writer = new Writer;
            $writer->openToFile($path);

            $customer = $statement['customer'];
            $from = $statement['from'];
            $to = $statement['to'];

            $writer->addRow(Row::fromValues(['Elkris Bio-Health Foods Nig Ltd']));
            $writer->addRow(Row::fromValues(['Customer Statement']));
            $writer->addRow(Row::fromValues(['Customer', $customer->customer_name]));
            $writer->addRow(Row::fromValues(['Phone', $customer->phone_number ?? 'N/A']));
            $writer->addRow(Row::fromValues(['Period', $from->format('d/m/Y').' - '.$to->format('d/m/Y')]));
            $writer->addRow(Row::fromValues(['Opening Balance', $statement['opening_balance']]));
            $writer->addRow(Row::fromValues(['Generated At', $statement['generated_at']->format('d/m/Y H:i')]));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(['Date', 'Reference', 'Description', 'Debit', 'Credit', 'Balance']));

            foreach ($statement['lines'] as $line) {
                $writer->addRow(Row::fromValues([
                    $line['date']->format('d/m/Y'),
                    $line['reference'],
                    $line['description'],
                    $line['debit'],
                    $line['credit'],
                    $line['balance'],
                ]));
            }

            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(['Total Debits', $statement['total_debits']]));
            $writer->addRow(Row::fromValues(['Total Credits', $statement['total_credits']]));
            $writer->addRow(Row::fromValues(['Closing Balance', $statement['closing_balance']]));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(['Ageing Summary']));

            foreach (self::ageingLabels() as $key => $label) {
                $writer->addRow(Row::fromValues([$label, $statement['ageing'][$key]]));
            }

            $writer->addRow(Row::fromValues(['Total Outstanding', $statement['ageing']['total']]));
            $writer->close();

            readfile($path);
            unlink($path);
        }, "customer-statement-{$customer->id}-{$from->format('Ymd')}-{$to->format('Ymd')}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public static function ageingPdf(Collection $rows, CarbonInterface $asOf): StreamedResponse
    {
        $pdf = Pdf::loadView('pdf.debtor-ageing', [
            'rows' => $rows,
            'asOf' => Carbon::parse($asOf),
            'totals' => self::ageingTotals($rows),
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape');

        return PdfDownload::stream(
            $pdf,
            'debtor-ageing-'.Carbon::parse($asOf)->format('Ymd').'.pdf',
        );
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public static function ageingXlsx(Collection $rows, CarbonInterface $asOf): StreamedResponse
    {
        $asOf = Carbon::parse($asOf);

        return response()->streamDownload(function () use ($rows, $asOf): void {
            $path = tempnam(sys_get_temp_dir(), 'debtor_ageing_').'.xlsx';
            $writer = new Writer;
            $writer->openToFile($path);

            $writer->addRow(Row::fromValues(['Elkris Bio-Health Foods Nig Ltd']));
            $writer->addRow(Row::fromValues(['Debtor Ageing Report']));
            $writer->addRow(Row::fromValues(['As At', $asOf->format('d/m/Y')]));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues([
                'Customer',
                'Phone',
                'Current',
                '0-30 Days',
                '31-60 Days',
                '61-90 Days',
                '90+ Days',
                'Total Outstanding',
                'Open Items',
            ]));

            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues([
                    $row['customer']->customer_name,
                    $row['customer']->phone_number ?? 'N/A',
                    $row['current'],
                    $row['days_0_30'],
                    $row['days_31_60'],
                    $row['days_61_90'],
                    $row['days_90_plus'],
                    $row['total'],
                    $row['count'],
                ]));
            }

            $totals = self::ageingTotals($rows);

            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues([
                'TOTAL',
                '',
                $totals['current'],
                $totals['days_0_30'],
                $totals['days_31_60'],
                $totals['days_61_90'],
                $totals['days_90_plus'],
                $totals['total'],
                $totals['count'],
            ]));

            $writer->close();

            readfile($path);
            unlink($path);
        }, 'debtor-ageing-'.$asOf->format('Ymd').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function ageingLabels(): array
    {
        return [
            'current' => 'Current',
            'days_0_30' => '0-30 Days',
            'days_31_60' => '31-60 Days',
            'days_61_90' => '61-90 Days',
            'days_90_plus' => '90+ Days',
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, float|int>
     */
    public static function ageingTotals(Collection $rows): array
    {
        $totals = [
            'current' => 0.0,
            'days_0_30' => 0.0,
            'days_31_60' => 0.0,
            'days_61_90' => 0.0,
            'days_90_plus' => 0.0,
            'total' => 0.0,
            'count' => 0,
        ];

        foreach ($rows as $row) {
            foreach (['current', 'days_0_30', 'days_31_60', 'days_61_90', 'days_90_plus', 'total'] as $key) {
                $totals[$key] += (float) $row[$key];
            }

            $totals['count'] += (int) $row['count'];
        }

        return $totals;
    }
}
