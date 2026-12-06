<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslip - {{ $item->employee_name }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 12px; }
        .header { border-bottom: 2px solid #0891b2; padding-bottom: 12px; margin-bottom: 18px; }
        .company { font-size: 20px; font-weight: bold; color: #0e7490; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { padding: 7px 9px; border-bottom: 1px solid #e5e7eb; text-align: left; }
        th { background: #f3f4f6; font-size: 11px; text-transform: uppercase; }
        .right { text-align: right; }
        .total { font-weight: bold; font-size: 14px; background: #ecfeff; }
        .grid { width: 100%; margin-bottom: 10px; }
        .grid td { border: none; padding: 3px 0; }
        .label { color: #6b7280; width: 35%; }
    </style>
</head>
<body>
    <div class="header">
        <div class="company">Elkris</div>
        <div class="muted">Payslip for {{ $run?->period_start?->format('d/m/Y') }} - {{ $run?->period_end?->format('d/m/Y') }}</div>
    </div>

    <table class="grid">
        <tr><td class="label">Employee</td><td><strong>{{ $item->employee_name }}</strong></td><td class="label">Employee No.</td><td>{{ $item->employee_number }}</td></tr>
        <tr><td class="label">Department</td><td>{{ $item->department ?? '-' }}</td><td class="label">Payroll Reference</td><td>{{ $run?->reference }}</td></tr>
        <tr><td class="label">Pay Date</td><td>{{ $run?->pay_date?->format('d/m/Y') ?? '-' }}</td><td class="label">Generated</td><td>{{ $generatedAt->format('d/m/Y H:i') }}</td></tr>
    </table>

    <table>
        <thead><tr><th>Earnings</th><th class="right">Amount (₦)</th><th>Deductions</th><th class="right">Amount (₦)</th></tr></thead>
        <tbody>
            <tr><td>Basic Salary</td><td class="right">{{ number_format((float) $item->basic_salary, 2) }}</td><td>PAYE</td><td class="right">{{ number_format((float) $item->paye, 2) }}</td></tr>
            <tr><td>Housing Allowance</td><td class="right">{{ number_format((float) $item->housing_allowance, 2) }}</td><td>Pension (Employee)</td><td class="right">{{ number_format((float) $item->pension_employee, 2) }}</td></tr>
            <tr><td>Transport Allowance</td><td class="right">{{ number_format((float) $item->transport_allowance, 2) }}</td><td>NHF</td><td class="right">{{ number_format((float) $item->nhf, 2) }}</td></tr>
            <tr><td>Other Allowances</td><td class="right">{{ number_format((float) $item->other_allowances, 2) }}</td><td>Other Deductions</td><td class="right">{{ number_format((float) $item->other_deductions, 2) }}</td></tr>
            <tr><td><strong>Gross Salary</strong></td><td class="right"><strong>{{ number_format((float) $item->gross_salary, 2) }}</strong></td><td><strong>Total Deductions</strong></td><td class="right"><strong>{{ number_format((float) $item->gross_salary - (float) $item->net_pay, 2) }}</strong></td></tr>
            <tr class="total"><td colspan="3">Net Pay</td><td class="right">₦{{ number_format((float) $item->net_pay, 2) }}</td></tr>
        </tbody>
    </table>

    <p class="muted" style="margin-top: 18px;">Employer contributions: Pension ₦{{ number_format((float) $item->pension_employer, 2) }}, NSITF ₦{{ number_format((float) $item->nsitf, 2) }}, ITF ₦{{ number_format((float) $item->itf, 2) }}.</p>
</body>
</html>
