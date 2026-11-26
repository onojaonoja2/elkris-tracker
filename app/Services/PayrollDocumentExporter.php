<?php

namespace App\Services;

use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Support\PdfDownload;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollDocumentExporter
{
    public static function payslip(PayrollItem $item): StreamedResponse
    {
        $item->loadMissing(['payrollRun', 'employee']);

        $pdf = Pdf::loadView('pdf.payslip', [
            'item' => $item,
            'run' => $item->payrollRun,
            'generatedAt' => now(),
        ])->setPaper('a4');

        return PdfDownload::stream(
            $pdf,
            'payslip-'.$item->employee_number.'-'.($item->payrollRun?->reference ?? $item->payroll_run_id).'.pdf',
        );
    }

    public static function payrollSummary(PayrollRun $run): StreamedResponse
    {
        $run->loadMissing(['items', 'creator', 'approver']);

        $pdf = Pdf::loadView('pdf.payroll-summary', [
            'run' => $run,
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape');

        return PdfDownload::stream($pdf, 'payroll-'.$run->reference.'.pdf');
    }
}
