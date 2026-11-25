<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Customer Statement - {{ $customer->customer_name }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; padding: 32px; }
        h1 { color: #166534; border-bottom: 2px solid #166534; padding-bottom: 8px; margin-bottom: 4px; }
        h2 { color: #166534; font-size: 14px; margin: 24px 0 8px; }
        .muted { color: #6b7280; }
        .header { margin-bottom: 24px; }
        .summary { width: 100%; border-collapse: collapse; margin: 16px 0 24px; }
        .summary td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; }
        .summary td:first-child { color: #6b7280; width: 160px; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.items th { background: #166534; color: #fff; padding: 8px; text-align: left; font-size: 10px; }
        table.items td { padding: 7px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        table.items tr:nth-child(even) { background: #f0fdf4; }
        .right { text-align: right; }
        .total-row td { font-weight: bold; border-top: 2px solid #166534; }
        .box { background: #f9fafb; border: 1px solid #e5e7eb; padding: 12px; margin-top: 16px; }
        .ageing { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .ageing th, .ageing td { border: 1px solid #d1d5db; padding: 8px; }
        .ageing th { background: #f3f4f6; }
        .footer { margin-top: 28px; border-top: 1px solid #d1d5db; padding-top: 12px; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Elkris Bio-Health Foods Nig Ltd</h1>
        <div class="muted">Customer Statement</div>
    </div>

    <table class="summary">
        <tr>
            <td>Customer</td>
            <td><strong>{{ $customer->customer_name }}</strong></td>
            <td>Phone</td>
            <td>{{ $customer->phone_number ?? 'N/A' }}</td>
        </tr>
        <tr>
            <td>Statement Period</td>
            <td>{{ $from->format('d/m/Y') }} - {{ $to->format('d/m/Y') }}</td>
            <td>Generated</td>
            <td>{{ $generated_at->format('d/m/Y H:i') }}</td>
        </tr>
        <tr>
            <td>Opening Balance</td>
            <td colspan="3"><strong>&#8358;{{ number_format($opening_balance, 2) }}</strong></td>
        </tr>
    </table>

    <h2>Transactions</h2>

    @if (count($lines) === 0)
        <p class="muted">No credit sale or collection transactions in this period.</p>
    @else
        <table class="items">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Reference</th>
                    <th>Description</th>
                    <th class="right">Debit</th>
                    <th class="right">Credit</th>
                    <th class="right">Balance</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr>
                        <td>{{ $line['date']->format('d/m/Y') }}</td>
                        <td>{{ $line['reference'] }}</td>
                        <td>{{ $line['description'] }}</td>
                        <td class="right">{{ $line['debit'] > 0 ? '&#8358;'.number_format($line['debit'], 2) : '-' }}</td>
                        <td class="right">{{ $line['credit'] > 0 ? '&#8358;'.number_format($line['credit'], 2) : '-' }}</td>
                        <td class="right">{{ '&#8358;'.number_format($line['balance'], 2) }}</td>
                    </tr>
                @endforeach
                <tr class="total-row">
                    <td colspan="3">Period Totals</td>
                    <td class="right">&#8358;{{ number_format($total_debits, 2) }}</td>
                    <td class="right">&#8358;{{ number_format($total_credits, 2) }}</td>
                    <td class="right">&#8358;{{ number_format($closing_balance, 2) }}</td>
                </tr>
            </tbody>
        </table>
    @endif

    <div class="box">
        <h2>Ageing Summary (as at {{ $to->format('d/m/Y') }})</h2>
        <table class="ageing">
            <thead>
                <tr>
                    <th>Current</th>
                    <th>0-30 Days</th>
                    <th>31-60 Days</th>
                    <th>61-90 Days</th>
                    <th>90+ Days</th>
                    <th>Total Outstanding</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="right">&#8358;{{ number_format($ageing['current'], 2) }}</td>
                    <td class="right">&#8358;{{ number_format($ageing['days_0_30'], 2) }}</td>
                    <td class="right">&#8358;{{ number_format($ageing['days_31_60'], 2) }}</td>
                    <td class="right">&#8358;{{ number_format($ageing['days_61_90'], 2) }}</td>
                    <td class="right">&#8358;{{ number_format($ageing['days_90_plus'], 2) }}</td>
                    <td class="right"><strong>&#8358;{{ number_format($ageing['total'], 2) }}</strong></td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="footer">
        <p>This statement is generated from credit sales and recorded collections. Please report any discrepancy to the accounts team.</p>
        <p>Elkris Bio-Health Foods Nig Ltd &middot; Customer Statement &middot; {{ $generated_at->format('d/m/Y H:i') }}</p>
    </div>
</body>
</html>
