<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Customer Account - {{ $customer->customer_name }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; padding: 28px; }
        h1 { color: #166534; border-bottom: 2px solid #166534; padding-bottom: 8px; margin-bottom: 4px; font-size: 18px; }
        h2 { color: #166534; font-size: 13px; margin: 20px 0 8px; }
        .muted { color: #6b7280; }
        .details { width: 100%; border-collapse: collapse; margin: 12px 0 16px; }
        .details td { padding: 5px 7px; border-bottom: 1px solid #e5e7eb; }
        .details td.label { color: #6b7280; width: 130px; }
        .cards { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 12px 0 10px; }
        .cards td { width: 25%; border: 1px solid #d1d5db; border-radius: 6px; padding: 10px; vertical-align: top; }
        .card-label { font-size: 8px; text-transform: uppercase; color: #6b7280; letter-spacing: 0.4px; }
        .card-value { font-size: 13px; font-weight: bold; margin-top: 3px; color: #111827; }
        .card-paid .card-value { color: #166534; }
        .card-pending .card-value { color: #b45309; }
        .card-overdue .card-value { color: #b91c1c; }
        .note { margin: 4px 0 10px; font-size: 9px; color: #6b7280; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.items th { background: #166534; color: #fff; padding: 6px 7px; text-align: left; font-size: 8.5px; }
        table.items td { padding: 6px 7px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        table.items tr:nth-child(even) { background: #f0fdf4; }
        .right { text-align: right; }
        .status { font-weight: bold; }
        .flagged { color: #b91c1c; font-weight: bold; font-size: 8px; }
        .footer { margin-top: 24px; border-top: 1px solid #d1d5db; padding-top: 10px; font-size: 8.5px; color: #6b7280; }
        .empty { color: #6b7280; padding: 8px 0; }
    </style>
</head>
<body>
    <div>
        <h1>Elkris Bio-Health Foods Nig Ltd</h1>
        <div class="muted">Customer Account</div>
    </div>

    <table class="details">
        <tr>
            <td class="label">Customer</td>
            <td><strong>{{ $customer->customer_name }}</strong></td>
            <td class="label">Customer ID</td>
            <td>{{ $customer->id }}</td>
        </tr>
        <tr>
            <td class="label">Phone</td>
            <td>{{ $customer->phone_number ?? 'N/A' }}</td>
            <td class="label">Generated</td>
            <td>{{ $generatedAt->format('d/m/Y H:i') }}</td>
        </tr>
        <tr>
            <td class="label">Address</td>
            <td>{{ $customer->address ?? 'N/A' }}</td>
            <td class="label">City / State</td>
            <td>{{ trim(($customer->city ?? 'N/A').' / '.($customer->state ?? 'N/A')) }}</td>
        </tr>
    </table>

    <table class="cards">
        <tr>
            <td>
                <div class="card-label">Invoiced</div>
                <div class="card-value">&#8358;{{ number_format($summary['total_invoiced'], 2) }}</div>
            </td>
            <td class="card-paid">
                <div class="card-label">Paid</div>
                <div class="card-value">&#8358;{{ number_format($summary['total_paid'], 2) }}</div>
            </td>
            <td class="card-pending">
                <div class="card-label">Pending</div>
                <div class="card-value">&#8358;{{ number_format($summary['total_pending'], 2) }}</div>
            </td>
            <td class="card-overdue">
                <div class="card-label">Overdue</div>
                <div class="card-value">&#8358;{{ number_format($summary['overdue_amount'], 2) }}</div>
            </td>
        </tr>
    </table>

    <p class="note">
        Cards use posted/issued invoices only.
        @if ($summary['draft_invoice_count'] > 0)
            {{ $summary['draft_invoice_count'] }} draft invoice(s) totaling &#8358;{{ number_format($summary['draft_total'], 2) }} are excluded from the cards.
        @endif
        @if ($summary['total_credited'] > 0)
            Credits of &#8358;{{ number_format($summary['total_credited'], 2) }} have been applied.
        @endif
    </p>

    <h2>Invoices</h2>

    @if ($summary['invoices']->isEmpty())
        <p class="empty">No invoices recorded for this customer.</p>
    @else
        <table class="items">
            <thead>
                <tr>
                    <th>Invoice</th>
                    <th>Date / Due</th>
                    <th class="right">Total</th>
                    <th class="right">Paid</th>
                    <th class="right">Pending</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($summary['invoices'] as $invoice)
                    <tr>
                        <td>
                            <strong>{{ $invoice->number }}</strong>
                            @if ($invoice->isFlagged())
                                <span class="flagged">FLAGGED</span>
                            @endif
                            @if ($invoice->order_id)
                                <br><span class="muted">Order #{{ $invoice->order_id }}</span>
                            @endif
                        </td>
                        <td>
                            {{ $invoice->invoice_date?->format('d/m/Y') ?? '-' }}
                            @if ($invoice->due_date)
                                <br><span class="muted">Due {{ $invoice->due_date->format('d/m/Y') }}</span>
                            @endif
                        </td>
                        <td class="right">&#8358;{{ number_format((float) $invoice->total, 2) }}</td>
                        <td class="right">&#8358;{{ number_format((float) $invoice->amount_paid, 2) }}</td>
                        <td class="right">&#8358;{{ number_format((float) $invoice->balance, 2) }}</td>
                        <td class="status">{{ $invoice->status->getLabel() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Payments Received</h2>

    @if ($summary['payments']->isEmpty())
        <p class="empty">No payments recorded for this customer.</p>
    @else
        <table class="items">
            <thead>
                <tr>
                    <th>Voucher #</th>
                    <th>Date</th>
                    <th>Method</th>
                    <th>Reference</th>
                    <th>Allocated Invoice(s)</th>
                    <th class="right">Amount</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($summary['payments'] as $payment)
                    <tr>
                        <td><strong>{{ $payment->number }}</strong></td>
                        <td>{{ $payment->voucher_date?->format('d/m/Y') ?? '-' }}</td>
                        <td>{{ $payment->payment_method ?? '—' }}</td>
                        <td>{{ $payment->reference ?? '—' }}</td>
                        <td>
                            {{ $payment->allocations
                                ->map(fn ($allocation): string => $allocation->invoice?->number ?? 'Invoice #'.$allocation->invoice_id)
                                ->implode(', ') ?: 'Unallocated' }}
                        </td>
                        <td class="right">&#8358;{{ number_format((float) $payment->amount, 2) }}</td>
                        <td>{{ $payment->status?->getLabel() ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Credit Notes</h2>

    @if ($summary['credit_notes']->isEmpty())
        <p class="empty">No credit notes recorded for this customer.</p>
    @else
        <table class="items">
            <thead>
                <tr>
                    <th>Credit Note #</th>
                    <th>Date</th>
                    <th>Invoice #</th>
                    <th>Reason</th>
                    <th class="right">Total</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($summary['credit_notes'] as $creditNote)
                    <tr>
                        <td><strong>{{ $creditNote->number }}</strong></td>
                        <td>{{ $creditNote->credit_note_date?->format('d/m/Y') ?? '-' }}</td>
                        <td>{{ $creditNote->invoice?->number ?? '—' }}</td>
                        <td>{{ $creditNote->reason ?? '—' }}</td>
                        <td class="right">&#8358;{{ number_format((float) $creditNote->total, 2) }}</td>
                        <td>{{ $creditNote->status?->getLabel() ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        <p>
            Draft and void invoices are listed for reference but excluded from the Invoiced, Paid, Pending and Overdue cards.
            Paid represents posted payments applied to issued invoices.
        </p>
        <p>Elkris Bio-Health Foods Nig Ltd &middot; Customer Account &middot; Generated {{ $generatedAt->format('d/m/Y H:i') }}</p>
    </div>
</body>
</html>
