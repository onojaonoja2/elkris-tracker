<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; padding: 32px; }
        h1 { color: #166534; border-bottom: 2px solid #166534; padding-bottom: 8px; margin-bottom: 4px; font-size: 18px; }
        .muted { color: #6b7280; }
        .header { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .header td { vertical-align: top; padding: 0; }
        .logo-cell { width: 110px; padding-right: 14px !important; }
        .logo { max-width: 100px; max-height: 80px; }
        .office { margin-top: 4px; font-size: 10px; color: #374151; }
        .contacts { margin-top: 4px; font-size: 10px; color: #374151; }
        .meta { text-align: right; font-size: 10px; color: #374151; }
        .summary { width: 100%; border-collapse: collapse; margin: 12px 0 20px; }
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
    @php
        $lines = $invoice->lines ?? collect();
        $branding = $branding ?? [];
        $logo = $branding['logo'] ?? null;
        $office = $branding['office'] ?? null;
        $defaultNumber = $branding['defaultNumber'] ?? null;
        $agentNumber = filled($invoice->agent_number) ? $invoice->agent_number : null;
        $officeName = $office['name'] ?? null;
        $officeAddress = $office['address'] ?? null;
        $showDiscount = (float) $invoice->discount_total > 0
            || $lines->contains(fn ($line): bool => (float) ($line->discount ?? 0) > 0);
        $showTax = (float) $invoice->tax_total > 0
            || $lines->contains(fn ($line): bool => (float) ($line->tax_amount ?? 0) > 0 || (float) ($line->tax_rate ?? 0) > 0);
        $showWht = (float) $invoice->wht_amount > 0;
        $showPaid = (float) $invoice->amount_paid > 0;
        $showCredited = (float) $invoice->amount_credited > 0;
        $showDueDate = $invoice->due_date !== null;
        $totalsColspan = 3 + ($showDiscount ? 1 : 0) + ($showTax ? 1 : 0);
    @endphp

    <table class="header">
        <tr>
            @if ($logo)
                <td class="logo-cell">
                    <img src="{{ $logo }}" class="logo" alt="Logo">
                </td>
            @endif
            <td>
                <h1>Elkris Bio-Health Foods Nig Ltd</h1>
                @if (filled($officeName) || filled($officeAddress))
                    <div class="office">
                        @if (filled($officeName))
                            <strong>{{ $officeName }}</strong>
                        @endif
                        @if (filled($officeAddress))
                            <div>{!! nl2br(e($officeAddress)) !!}</div>
                        @endif
                    </div>
                @endif
                @if (filled($defaultNumber) || filled($agentNumber))
                    <div class="contacts">
                        @if (filled($defaultNumber))
                            <span>Tel: {{ $defaultNumber }}</span>
                        @endif
                        @if (filled($defaultNumber) && filled($agentNumber))
                            <span> &middot; </span>
                        @endif
                        @if (filled($agentNumber))
                            <span>Agent: {{ $agentNumber }}</span>
                        @endif
                    </div>
                @endif
            </td>
            <td class="meta">
                <div>{{ $invoice->type->getLabel() }} &middot; {{ $invoice->number }}</div>
                <div>Generated: {{ $generatedAt->format('d/m/Y H:i') }}</div>
            </td>
        </tr>
    </table>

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
            <td>Currency</td>
            <td>{{ $invoice->currency }}</td>
        </tr>
        @if ($showDueDate)
            <tr>
                <td>Due Date</td>
                <td colspan="3">{{ $invoice->due_date->format('d/m/Y') }}</td>
            </tr>
        @endif
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Description</th>
                <th class="right">Qty</th>
                <th class="right">Unit Price</th>
                @if ($showDiscount)
                    <th class="right">Discount</th>
                @endif
                @if ($showTax)
                    <th class="right">Tax</th>
                @endif
                <th class="right">Line Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>{{ $line->description }}</td>
                    <td class="right">{{ number_format((float) $line->quantity, 2) }}</td>
                    <td class="right">&#8358;{{ number_format((float) $line->unit_price, 2) }}</td>
                    @if ($showDiscount)
                        <td class="right">&#8358;{{ number_format((float) $line->discount, 2) }}</td>
                    @endif
                    @if ($showTax)
                        <td class="right">&#8358;{{ number_format((float) $line->tax_amount, 2) }}</td>
                    @endif
                    <td class="right">&#8358;{{ number_format((float) $line->line_total, 2) }}</td>
                </tr>
            @endforeach
            <tr class="total-row">
                <td colspan="{{ $totalsColspan }}" class="right">Subtotal</td>
                <td class="right">&#8358;{{ number_format((float) $invoice->subtotal, 2) }}</td>
            </tr>
            @if ($showDiscount)
                <tr>
                    <td colspan="{{ $totalsColspan }}" class="right">Discount</td>
                    <td class="right">&#8358;{{ number_format((float) $invoice->discount_total, 2) }}</td>
                </tr>
            @endif
            @if ($showTax)
                <tr>
                    <td colspan="{{ $totalsColspan }}" class="right">Tax</td>
                    <td class="right">&#8358;{{ number_format((float) $invoice->tax_total, 2) }}</td>
                </tr>
            @endif
            @if ($showWht)
                <tr>
                    <td colspan="{{ $totalsColspan }}" class="right">Withholding Tax ({{ number_format((float) $invoice->wht_rate, 2) }}%, deducted at payment)</td>
                    <td class="right">&#8358;{{ number_format((float) $invoice->wht_amount, 2) }}</td>
                </tr>
            @endif
            <tr class="total-row">
                <td colspan="{{ $totalsColspan }}" class="right">Total</td>
                <td class="right">&#8358;{{ number_format((float) $invoice->total, 2) }}</td>
            </tr>
            @if ($showPaid)
                <tr>
                    <td colspan="{{ $totalsColspan }}" class="right">Amount Paid</td>
                    <td class="right">&#8358;{{ number_format((float) $invoice->amount_paid, 2) }}</td>
                </tr>
            @endif
            @if ($showCredited)
                <tr>
                    <td colspan="{{ $totalsColspan }}" class="right">Credited</td>
                    <td class="right">&#8358;{{ number_format((float) $invoice->amount_credited, 2) }}</td>
                </tr>
            @endif
            <tr class="total-row">
                <td colspan="{{ $totalsColspan }}" class="right">Balance Due</td>
                <td class="right">&#8358;{{ number_format((float) $invoice->balance, 2) }}</td>
            </tr>
        </tbody>
    </table>

    @if (filled($invoice->notes))
        <p><strong>Notes:</strong> {{ $invoice->notes }}</p>
    @endif

    <div class="footer">
        This document was generated by Elkris DFAS on {{ $generatedAt->format('d/m/Y H:i') }}.
    </div>
</body>
</html>
