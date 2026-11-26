<?php

namespace App\Services;

use App\Models\PayrollItem;
use App\Models\PayrollRun;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class PayrollDocumentExporter
{
    public static function payslip(PayrollItem $item): Response
    {
        $item->loadMissing(['payrollRun', 'employee']);

        return Pdf::loadView('pdf.payslip', [
            'item' => $item,
            'run' => $item->payrollRun,
            'generatedAt' => now(),
        ])
            ->setPaper('a4')
            ->download('payslip-'.$item->employee_number.'-'.($item->payrollRun?->reference ?? $item->payroll_run_id).'.pdf');
    }

    public static function payrollSummary(PayrollRun $run): Response
    {
        $run->loadMissing(['items', 'creator', 'approver']);

        return Pdf::loadView('pdf.payroll-summary', [
            'run' => $run,
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'landscape')
            ->download('payroll-'.$run->reference.'.pdf');
    }
}
