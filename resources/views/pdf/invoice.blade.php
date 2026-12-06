<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; padding: 32px; }
        h1 { color: #166534; border-bottom: 2px solid #166534; padding-bottom: 8px; margin-bottom: 4px; }
        .muted { color: #6b7280; }
        .header { margin-bottom: 24px; }
        .summary { width: 100%; border-collapse: collapse; margin: 16px 0 24px; }
        .summary td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; }
        .summary td:first-child { color: #6b7280; width: 150px; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.items th { background: #166534; color: #fff; padding: 8px; text-align: left; font-size: 10px; }
        table.items td { padding: 7px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        table.items tr:nth-child(even) { background: #f0fdf4; }
        .right { text-align: right; }
        .total-row td { font-weight: bold; border-top: 2px solid #166534; }
        .footer { margin-top: 28px; border-top: 1px solid #d1d5db; padding-top: 12px; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Elkris Bio-Health Foods Nig Ltd</h1>
        <div class="muted">{{ $invoice->type->getLabel() }} · {{ $invoice->number }}</div>
    </div>

    <table class="summary">
        <tr>
            <td>Customer / Supplier</td>
            <td><strong>{{ $invoice->customer?->customer_name ?? $invoice->vendor_name ?? '—' }}</strong></td>
            <td>Status</td>
            <td>{{ $invoice->status->getLabel() }}</td>
        </tr>
        <tr>
            <td>Invoice Date</td>
            <td>{{ $invoice->invoice_date?->format('d/m/Y') }}</td>
            <td>Due Date</td>
            <td>{{ $invoice->due_date?->format('d/m/Y') ?? '—' }}</td>
        </tr>
        <tr>
            <td>Currency</td>
            <td>{{ $invoice->currency }}</td>
            <td>Generated</td>
            <td>{{ $generatedAt->format('d/m/Y H:i') }}</td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Description</th>
                <th class="right">Qty</th>
                <th class="right">Unit Price</th>
                <th class="right">Discount</th>
                <th class="right">Tax</th>
                <th class="right">Line Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->lines as $line)
                <tr>
                    <td>{{ $line->description }}</td>
                    <td class="right">{{ number_format((float) $line->quantity, 2) }}</td>
                    <td class="right">&#8358;{{ number_format((float) $line->unit_price, 2) }}</td>
                    <td class="right">&#8358;{{ number_format((float) $line->discount, 2) }}</td>
                    <td class="right">&#8358;{{ number_format((float) $line->tax_amount, 2) }}</td>
                    <td class="right">&#8358;{{ number_format((float) $line->line_total, 2) }}</td>
                </tr>
            @endforeach
            <tr class="total-row">
                <td colspan="5" class="right">Subtotal</td>
                <td class="right">&#8358;{{ number_format((float) $invoice->subtotal, 2) }}</td>
            </tr>
            <tr>
                <td colspan="5" class="right">Discount</td>
                <td class="right">&#8358;{{ number_format((float) $invoice->discount_total, 2) }}</td>
            </tr>
            <tr>
                <td colspan="5" class="right">Tax</td>
                <td class="right">&#8358;{{ number_format((float) $invoice->tax_total, 2) }}</td>
            </tr>
            @if ((float) $invoice->wht_amount > 0)
                <tr>
                    <td colspan="5" class="right">Withholding Tax ({{ number_format((float) $invoice->wht_rate, 2) }}%, deducted at payment)</td>
                    <td class="right">&#8358;{{ number_format((float) $invoice->wht_amount, 2) }}</td>
                </tr>
            @endif
            <tr class="total-row">
                <td colspan="5" class="right">Total</td>
                <td class="right">&#8358;{{ number_format((float) $invoice->total, 2) }}</td>
            </tr>
            <tr>
                <td colspan="5" class="right">Amount Paid</td>
                <td class="right">&#8358;{{ number_format((float) $invoice->amount_paid, 2) }}</td>
            </tr>
            <tr>
                <td colspan="5" class="right">Credited</td>
                <td class="right">&#8358;{{ number_format((float) $invoice->amount_credited, 2) }}</td>
            </tr>
            <tr class="total-row">
                <td colspan="5" class="right">Balance Due</td>
                <td class="right">&#8358;{{ number_format((float) $invoice->balance, 2) }}</td>
            </tr>
        </tbody>
    </table>

    @if ($invoice->notes)
        <p><strong>Notes:</strong> {{ $invoice->notes }}</p>
    @endif

    <div class="footer">
        This document was generated by Elkris DFAS on {{ $generatedAt->format('d/m/Y H:i') }}.
    </div>
</body>
</html>
