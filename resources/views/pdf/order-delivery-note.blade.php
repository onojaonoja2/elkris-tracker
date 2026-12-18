<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Delivery Note {{ $deliveryNote->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; padding: 32px; }
        h1 { color: #1e40af; border-bottom: 2px solid #1e40af; padding-bottom: 8px; margin-bottom: 4px; }
        h2 { color: #1e40af; font-size: 14px; margin: 20px 0 8px; }
        .muted { color: #6b7280; }
        .details { width: 100%; border-collapse: collapse; margin: 16px 0 20px; }
        .details td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; }
        .details td:first-child { color: #6b7280; width: 150px; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.items th { background: #1e40af; color: #fff; padding: 7px; text-align: left; font-size: 10px; }
        table.items td { padding: 7px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        table.items tr:nth-child(even) { background: #f8fafc; }
        .signature { width: 100%; margin-top: 40px; }
        .signature td { width: 50%; padding: 20px; text-align: center; }
        .signature .line { border-top: 1px solid #333; padding-top: 6px; margin-top: 30px; }
        .footer { margin-top: 30px; border-top: 1px solid #d1d5db; padding-top: 12px; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
    <h1>Elkris Bio-Health Foods Nig Ltd</h1>
    <div class="muted">Delivery Note</div>

    @php
        $order = $deliveryNote->order;
        $customer = $order?->customer ?? $deliveryNote->customer;
    @endphp

    <table class="details">
        <tr>
            <td>Delivery Note</td>
            <td><strong>{{ $deliveryNote->number }}</strong></td>
            <td>Order #</td>
            <td>{{ $order?->id ?? 'N/A' }}</td>
        </tr>
        <tr>
            <td>Issued Date</td>
            <td>{{ $deliveryNote->issued_at?->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i') }}</td>
            <td>Source Warehouse</td>
            <td>{{ $deliveryNote->warehouse?->name ?? 'N/A' }}</td>
        </tr>
        <tr>
            <td>Customer</td>
            <td>{{ $customer?->customer_name ?? 'N/A' }}</td>
            <td>Phone</td>
            <td>{{ $customer?->phone_number ?? '—' }}</td>
        </tr>
        <tr>
            <td>Delivery Address</td>
            <td colspan="3">{{ $customer?->address ?? $order?->delivery_details ?? '—' }}</td>
        </tr>
        <tr>
            <td>Status</td>
            <td colspan="3">{{ ucfirst($deliveryNote->status) }}</td>
        </tr>
    </table>

    <h2>Items</h2>

    <table class="items">
        <thead>
            <tr>
                <th>#</th>
                <th>Product</th>
                <th>Weight</th>
                <th>Cartons / Units</th>
                <th>Quantity</th>
                <th>Free</th>
            </tr>
        </thead>
        <tbody>
            @forelse (($order?->products ?? collect()) as $index => $product)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $product->product_name }}</td>
                    <td>
                        @php($productType = \App\Models\ProductType::find($product->product_type_id))
                        {{ \App\Models\ProductType::formatGrammage($productType, (int) $product->grammage) }}
                    </td>
                    <td>
                        {{ (int) ($product->cartons ?? 0) }} {{ strtolower(\App\Models\ProductType::packagingLabel($productType, (int) $product->grammage)) }}s
                        / {{ (int) ($product->pieces ?? 0) }} units
                    </td>
                    <td>{{ (int) $product->quantity }} pcs</td>
                    <td>{{ (int) ($product->free_quantity ?? 0) }} pcs</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">No items on this delivery note.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="signature">
        <tr>
            <td>
                <div class="line">Dispatched By ({{ $deliveryNote->issuer?->name ?? 'Warehouse' }})</div>
            </td>
            <td>
                <div class="line">Received By (Customer)</div>
            </td>
        </tr>
    </table>

    <div class="footer">
        <p>Delivery Note {{ $deliveryNote->number }} &middot; Generated {{ $generatedAt->format('d/m/Y H:i') }}</p>
        <p>Elkris Bio-Health Foods Nig Ltd</p>
    </div>
</body>
</html>
