<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $voucher->type->getLabel() }} {{ $voucher->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; padding: 28px; }
        h1 { color: #166534; border-bottom: 2px solid #166534; padding-bottom: 8px; margin-bottom: 4px; }
        .muted { color: #6b7280; }
        .summary { width: 100%; border-collapse: collapse; margin: 16px 0 24px; }
        .summary td { padding: 8px; border-bottom: 1px solid #e5e7eb; }
        .summary td:first-child { color: #6b7280; width: 140px; }
        .amount { font-size: 20px; font-weight: bold; color: #166534; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.items th { background: #166534; color: #fff; padding: 7px; text-align: left; font-size: 10px; }
        table.items td { padding: 7px; border-bottom: 1px solid #e5e7eb; }
        .right { text-align: right; }
        .footer { margin-top: 28px; border-top: 1px solid #d1d5db; padding-top: 12px; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
    <div>
        <h1>Elkris Bio-Health Foods Nig Ltd</h1>
        <div class="muted">{{ $voucher->type->getLabel() }} · {{ $voucher->number }}</div>
    </div>

    <table class="summary">
        <tr>
            <td>Date</td>
            <td>{{ $voucher->voucher_date?->format('d/m/Y') }}</td>
            <td>Status</td>
            <td>{{ $voucher->status->getLabel() }}</td>
        </tr>
        <tr>
            <td>Party</td>
            <td>{{ $voucher->party_name ?? '—' }}</td>
            <td>Method</td>
            <td>{{ $voucher->payment_method ?? '—' }}</td>
        </tr>
        <tr>
            <td>Bank / Cash</td>
            <td>{{ $voucher->bankAccount?->name ?? '—' }}</td>
            <td>Reference</td>
            <td>{{ $voucher->reference ?? '—' }}</td>
        </tr>
        <tr>
            <td>Gross Amount</td>
            <td colspan="3" class="amount">&#8358;{{ number_format((float) $voucher->amount, 2) }}</td>
        </tr>
        @if ((float) $voucher->wht_amount > 0)
            <tr>
                <td>WHT Withheld ({{ number_format((float) $voucher->wht_rate, 2) }}%)</td>
                <td colspan="3">&#8358;{{ number_format((float) $voucher->wht_amount, 2) }}</td>
            </tr>
            <tr>
                <td>Net Cash Paid</td>
                <td colspan="3"><strong>&#8358;{{ number_format((float) $voucher->amount - (float) $voucher->wht_amount, 2) }}</strong></td>
            </tr>
        @endif
    </table>

    @if ($voucher->allocations->isNotEmpty())
        <table class="items">
            <thead>
                <tr>
                    <th>Invoice</th>
                    <th class="right">Allocated Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($voucher->allocations as $allocation)
                    <tr>
                        <td>{{ $allocation->invoice?->number ?? '—' }}</td>
                        <td class="right">&#8358;{{ number_format((float) $allocation->amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($voucher->notes)
        <p><strong>Notes:</strong> {{ $voucher->notes }}</p>
    @endif

    <div class="footer">
        Prepared by {{ $voucher->creator?->name ?? 'Finance' }} · Generated {{ $generatedAt->format('d/m/Y H:i') }}
    </div>
</body>
</html>
