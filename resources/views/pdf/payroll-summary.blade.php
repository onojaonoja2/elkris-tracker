<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payroll Summary - {{ $run->reference }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 11px; }
        .header { border-bottom: 2px solid #0891b2; padding-bottom: 12px; margin-bottom: 16px; }
        .company { font-size: 20px; font-weight: bold; color: #0e7490; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 6px 7px; border-bottom: 1px solid #e5e7eb; text-align: left; }
        th { background: #f3f4f6; font-size: 10px; text-transform: uppercase; }
        .right { text-align: right; }
        .totals td { font-weight: bold; background: #ecfeff; }
    </style>
</head>
<body>
    <div class="header">
        <div class="company">Elkris</div>
        <div class="muted">Payroll Summary {{ $run->reference }} | {{ $run->period_start?->format('d/m/Y') }} - {{ $run->period_end?->format('d/m/Y') }}</div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Employee</th><th>Department</th><th class="right">Gross</th><th class="right">PAYE</th>
                <th class="right">Pension</th><th class="right">NHF</th><th class="right">Other</th><th class="right">Net Pay</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($run->items as $item)
                <tr>
                    <td>{{ $item->employee_name }} ({{ $item->employee_number }})</td>
                    <td>{{ $item->department ?? '-' }}</td>
                    <td class="right">{{ number_format((float) $item->gross_salary, 2) }}</td>
                    <td class="right">{{ number_format((float) $item->paye, 2) }}</td>
                    <td class="right">{{ number_format((float) $item->pension_employee, 2) }}</td>
                    <td class="right">{{ number_format((float) $item->nhf, 2) }}</td>
                    <td class="right">{{ number_format((float) $item->other_deductions, 2) }}</td>
                    <td class="right">{{ number_format((float) $item->net_pay, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="totals">
                <td colspan="2">Totals ({{ $run->items->count() }} employees)</td>
                <td class="right">{{ number_format((float) $run->gross_total, 2) }}</td>
                <td class="right">{{ number_format((float) $run->paye_total, 2) }}</td>
                <td class="right">{{ number_format((float) $run->pension_employee_total, 2) }}</td>
                <td class="right">{{ number_format((float) $run->nhf_total, 2) }}</td>
                <td class="right">{{ number_format((float) $run->other_deductions_total, 2) }}</td>
                <td class="right">{{ number_format((float) $run->net_total, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    <p class="muted" style="margin-top: 14px;">Employer contributions: Pension ₦{{ number_format((float) $run->pension_employer_total, 2) }}, NSITF ₦{{ number_format((float) $run->nsitf_total, 2) }}, ITF ₦{{ number_format((float) $run->itf_total, 2) }}. Generated {{ $generatedAt->format('d/m/Y H:i') }}.</p>
</body>
</html>
