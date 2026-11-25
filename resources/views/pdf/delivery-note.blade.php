<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Delivery Note #{{ $run->id }}</title>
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

    <table class="details">
        <tr>
            <td>Run #</td>
            <td><strong>DR-{{ $run->id }}</strong></td>
            <td>Run Date</td>
            <td>{{ $run->run_date?->format('d/m/Y') }}</td>
        </tr>
        <tr>
            <td>Driver</td>
            <td>{{ $run->driver?->name ?? 'Unassigned' }}</td>
            <td>Vehicle</td>
            <td>{{ $run->vehicle?->plate_number ?? 'Unassigned' }}</td>
        </tr>
        <tr>
            <td>Route</td>
            <td>{{ $run->deliveryRoute?->name ?? 'N/A' }}</td>
            <td>Provider</td>
            <td>{{ $run->provider_name ?? 'In-house' }}</td>
        </tr>
    </table>

    <h2>Stops</h2>

    <table class="items">
        <thead>
            <tr>
                <th>#</th>
                <th>Type</th>
                <th>Destination</th>
                <th>Items</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($run->stops->sortBy('sequence') as $stop)
                @php($deliverable = $stop->deliverable)
                <tr>
                    <td>{{ $stop->sequence }}</td>
                    <td>
                        @if ($deliverable instanceof \App\Models\Order)
                            Order
                        @elseif ($deliverable instanceof \App\Models\StockTransfer)
                            Stock Transfer
                        @else
                            Delivery
                        @endif
                    </td>
                    <td>
                        @if ($deliverable instanceof \App\Models\Order)
                            {{ $deliverable->customer?->customer_name ?? 'Customer' }}
                            @if ($deliverable->customer?->phone_number)
                                <br><span class="muted">{{ $deliverable->customer->phone_number }}</span>
                            @endif
                            @if ($deliverable->customer?->address)
                                <br><span class="muted">{{ $deliverable->customer->address }}</span>
                            @endif
                        @elseif ($deliverable instanceof \App\Models\StockTransfer)
                            {{ $deliverable->fromWarehouse?->name ?? 'Warehouse' }}
                            to
                            {{ $deliverable->toWarehouse?->name ?? $deliverable->toAgent?->name ?? 'Destination' }}
                        @else
                            N/A
                        @endif
                    </td>
                    <td>
                        @if ($deliverable instanceof \App\Models\Order)
                            {{ $deliverable->products->map(fn ($product) => ($product->quantity ?? 0).'x '.($product->product_name ?? 'Product'))->implode(', ') }}
                        @elseif ($deliverable instanceof \App\Models\StockTransfer)
                            {{ $deliverable->items->map(fn ($item) => ($item->quantity ?? 0).'x '.($item->productType?->name ?? 'Product'))->implode(', ') }}
                        @else
                            N/A
                        @endif
                    </td>
                    <td>{{ $stop->status->getLabel() }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">No stops on this delivery run.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="signature">
        <tr>
            <td>
                <div class="line">Dispatched By</div>
            </td>
            <td>
                <div class="line">Received By</div>
            </td>
        </tr>
    </table>

    <div class="footer">
        <p>Delivery Note DR-{{ $run->id }} &middot; Generated {{ now()->format('d/m/Y H:i') }}</p>
        <p>Elkris Bio-Health Foods Nig Ltd</p>
    </div>
</body>
</html>
