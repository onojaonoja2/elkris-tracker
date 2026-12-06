<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Debtor Ageing - {{ $asOf->format('d/m/Y') }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; padding: 28px; }
        h1 { color: #166534; border-bottom: 2px solid #166534; padding-bottom: 8px; margin-bottom: 4px; }
        .muted { color: #6b7280; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #166534; color: #fff; padding: 7px; text-align: left; }
        td { padding: 6px 7px; border-bottom: 1px solid #e5e7eb; }
        tr:nth-child(even) td { background: #f0fdf4; }
        .right { text-align: right; }
        .total td { font-weight: bold; border-top: 2px solid #166534; background: #f9fafb; }
        .footer { margin-top: 24px; border-top: 1px solid #d1d5db; padding-top: 10px; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
    <h1>Elkris Bio-Health Foods Nig Ltd</h1>
    <div class="muted">Debtor Ageing Report &middot; As at {{ $asOf->format('d/m/Y') }}</div>

    <table>
        <thead>
            <tr>
                <th>Customer</th>
                <th>Phone</th>
                <th class="right">Current</th>
                <th class="right">0-30 Days</th>
                <th class="right">31-60 Days</th>
                <th class="right">61-90 Days</th>
                <th class="right">90+ Days</th>
                <th class="right">Total</th>
                <th class="right">Items</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row['customer']->customer_name }}</td>
                    <td>{{ $row['customer']->phone_number ?? 'N/A' }}</td>
                    <td class="right">{{ number_format($row['current'], 2) }}</td>
                    <td class="right">{{ number_format($row['days_0_30'], 2) }}</td>
                    <td class="right">{{ number_format($row['days_31_60'], 2) }}</td>
                    <td class="right">{{ number_format($row['days_61_90'], 2) }}</td>
                    <td class="right">{{ number_format($row['days_90_plus'], 2) }}</td>
                    <td class="right">{{ number_format($row['total'], 2) }}</td>
                    <td class="right">{{ $row['count'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9">No outstanding credit balances.</td>
                </tr>
            @endforelse
            <tr class="total">
                <td colspan="2">Total</td>
                <td class="right">{{ number_format($totals['current'], 2) }}</td>
                <td class="right">{{ number_format($totals['days_0_30'], 2) }}</td>
                <td class="right">{{ number_format($totals['days_31_60'], 2) }}</td>
                <td class="right">{{ number_format($totals['days_61_90'], 2) }}</td>
                <td class="right">{{ number_format($totals['days_90_plus'], 2) }}</td>
                <td class="right">{{ number_format($totals['total'], 2) }}</td>
                <td class="right">{{ $totals['count'] }}</td>
            </tr>
        </tbody>
    </table>

    <div class="footer">
        Generated on {{ $generatedAt->format('d/m/Y H:i') }}. Amounts are in Nigerian Naira (NGN).
    </div>
</body>
</html>
