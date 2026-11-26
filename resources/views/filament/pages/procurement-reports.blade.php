<x-filament-panels::page>
    <?php $summary = $this->summary(); ?>

    <div class="space-y-6">
        <div class="grid gap-4 md:grid-cols-4">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Open PO Value</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['open_value'], 2) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Pending Approvals</p>
                <p class="mt-1 text-2xl font-bold text-warning-600">{{ $summary['pending_approvals'] }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">GRNs This Month</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $summary['received_this_month'] }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Landed Costs This Month</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['landed_this_month'], 2) }}</p>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach ([
                'open_orders' => 'Open Purchase Orders',
                'grn_register' => 'GRN Register',
                'supplier_spend' => 'Supplier Spend',
                'landed_costs' => 'Landed Costs',
            ] as $key => $label)
                <button
                    type="button"
                    wire:click="setTab('{{ $key }}')"
                    class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @if ($tab === 'open_orders')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-3">PO Number</th>
                            <th class="px-4 py-3">Supplier</th>
                            <th class="px-4 py-3">Order Date</th>
                            <th class="px-4 py-3">Expected</th>
                            <th class="px-4 py-3">Received</th>
                            <th class="px-4 py-3 text-right">Total</th>
                            <th class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php $openOrders = $this->openOrders(); ?>
                        @if ($openOrders->isEmpty())
                            <tr><td colspan="7" class="px-4 py-10 text-center text-gray-500">No open purchase orders.</td></tr>
                        @else
                            @foreach ($openOrders as $order)
                                <?php
                                    $ordered = (float) $order->items->sum('quantity_ordered');
                                    $received = (float) $order->items->sum('quantity_received');
                                    $percent = $ordered > 0 ? round($received / $ordered * 100) : 0;
                                ?>
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-900">{{ $order->number }}</td>
                                    <td class="px-4 py-3 text-gray-700">{{ $order->supplier?->name }}</td>
                                    <td class="px-4 py-3 text-gray-600">{{ $order->order_date?->format('d/m/Y') }}</td>
                                    <td class="px-4 py-3 {{ $order->expected_delivery_date?->isBefore(today()) ? 'font-semibold text-danger-600' : 'text-gray-600' }}">
                                        {{ $order->expected_delivery_date?->format('d/m/Y') ?? '—' }}
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">{{ $percent }}%</td>
                                    <td class="px-4 py-3 text-right text-gray-700">₦{{ number_format((float) $order->total, 2) }}</td>
                                    <td class="px-4 py-3">{{ $order->status->getLabel() }}</td>
                                </tr>
                            @endforeach
                        @endif
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'grn_register')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-3">GRN</th>
                            <th class="px-4 py-3">Purchase Order</th>
                            <th class="px-4 py-3">Supplier</th>
                            <th class="px-4 py-3">Warehouse</th>
                            <th class="px-4 py-3">Received</th>
                            <th class="px-4 py-3 text-right">Value</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php $receipts = $this->grnRegister(); ?>
                        @if ($receipts->isEmpty())
                            <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No posted goods receipts.</td></tr>
                        @else
                            @foreach ($receipts as $receipt)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-900">{{ $receipt->number }}</td>
                                    <td class="px-4 py-3 text-gray-700">{{ $receipt->purchaseOrder?->number }}</td>
                                    <td class="px-4 py-3 text-gray-700">{{ $receipt->supplier?->name }}</td>
                                    <td class="px-4 py-3 text-gray-700">{{ $receipt->warehouse?->name }}</td>
                                    <td class="px-4 py-3 text-gray-600">{{ $receipt->received_date?->format('d/m/Y') }}</td>
                                    <td class="px-4 py-3 text-right text-gray-700">₦{{ number_format($receipt->totalReceivedValue(), 2) }}</td>
                                </tr>
                            @endforeach
                        @endif
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'supplier_spend')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Supplier</th>
                            <th class="px-4 py-3 text-right">PO Spend</th>
                            <th class="px-4 py-3 text-right">Invoiced</th>
                            <th class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->supplierSpend() as $supplier)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $supplier->name }}</td>
                                <td class="px-4 py-3 text-right text-gray-700">₦{{ number_format((float) $supplier->spend, 2) }}</td>
                                <td class="px-4 py-3 text-right text-gray-700">₦{{ number_format((float) $supplier->invoiced, 2) }}</td>
                                <td class="px-4 py-3">{{ $supplier->is_active ? 'Active' : 'Inactive' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'landed_costs')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Number</th>
                            <th class="px-4 py-3">PO</th>
                            <th class="px-4 py-3">Type</th>
                            <th class="px-4 py-3">Method</th>
                            <th class="px-4 py-3 text-right">Amount</th>
                            <th class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php $landedCosts = $this->landedCosts(); ?>
                        @if ($landedCosts->isEmpty())
                            <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No landed costs recorded.</td></tr>
                        @else
                            @foreach ($landedCosts as $cost)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-900">{{ $cost->number }}</td>
                                    <td class="px-4 py-3 text-gray-700">{{ $cost->purchaseOrder?->number ?? '—' }}</td>
                                    <td class="px-4 py-3 text-gray-700">{{ ucfirst($cost->cost_type) }}</td>
                                    <td class="px-4 py-3 text-gray-600">{{ $cost->allocation_method->getLabel() }}</td>
                                    <td class="px-4 py-3 text-right text-gray-700">₦{{ number_format((float) $cost->amount, 2) }}</td>
                                    <td class="px-4 py-3">{{ $cost->status->getLabel() }}</td>
                                </tr>
                            @endforeach
                        @endif
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>

