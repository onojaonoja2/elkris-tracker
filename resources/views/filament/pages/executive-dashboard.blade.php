<x-filament-panels::page>
    <?php $summary = $this->summary(); ?>

    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid gap-4 md:grid-cols-4">
                <label class="block text-sm font-medium text-gray-700">From
                    <input type="date" wire:model.live="from" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                </label>
                <label class="block text-sm font-medium text-gray-700">To
                    <input type="date" wire:model.live="to" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                </label>
                <div class="flex items-end text-sm text-gray-500 md:col-span-2">Click any KPI to drill into the underlying module transactions.</div>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-4">
            <button type="button" wire:click="setTab('sales')" class="rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:border-primary-300">
                <p class="text-sm text-gray-500">Sales Revenue</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['sales_revenue'], 2) }}</p>
                <p class="text-xs text-gray-500">Sales records in period</p>
            </button>
            <button type="button" wire:click="setTab('finance')" class="rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:border-primary-300">
                <p class="text-sm text-gray-500">Net Profit</p>
                <p class="mt-1 text-2xl font-bold {{ $summary['net_profit'] >= 0 ? 'text-success-600' : 'text-danger-600' }}">₦{{ number_format($summary['net_profit'], 2) }}</p>
                <p class="text-xs text-gray-500">Posted income less expenses</p>
            </button>
            <button type="button" wire:click="setTab('finance')" class="rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:border-primary-300">
                <p class="text-sm text-gray-500">Cash & Bank</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['cash'], 2) }}</p>
                <p class="text-xs text-gray-500">Current cash position</p>
            </button>
            <button type="button" wire:click="setTab('finance')" class="rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:border-primary-300">
                <p class="text-sm text-gray-500">Receivables</p>
                <p class="mt-1 text-2xl font-bold text-warning-600">₦{{ number_format($summary['receivables'], 2) }}</p>
                <p class="text-xs text-gray-500">Open customer invoices</p>
            </button>
            <button type="button" wire:click="setTab('finance')" class="rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:border-primary-300">
                <p class="text-sm text-gray-500">Payables</p>
                <p class="mt-1 text-2xl font-bold text-danger-600">₦{{ number_format($summary['payables'], 2) }}</p>
                <p class="text-xs text-gray-500">Open supplier invoices</p>
            </button>
            <button type="button" wire:click="setTab('inventory')" class="rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:border-primary-300">
                <p class="text-sm text-gray-500">Inventory Value</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['inventory_value'], 2) }}</p>
                <p class="text-xs text-gray-500">Batch-valued stock</p>
            </button>
            <button type="button" wire:click="setTab('procurement')" class="rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:border-primary-300">
                <p class="text-sm text-gray-500">Open Purchase Orders</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $summary['open_order_count'] }}</p>
                <p class="text-xs text-gray-500">₦{{ number_format($summary['open_order_value'], 2) }} committed</p>
            </button>
            <button type="button" wire:click="setTab('production')" class="rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:border-primary-300">
                <p class="text-sm text-gray-500">Production Variance</p>
                <p class="mt-1 text-2xl font-bold {{ $summary['production_variance'] > 0 ? 'text-danger-600' : 'text-success-600' }}">₦{{ number_format($summary['production_variance'], 2) }}</p>
                <p class="text-xs text-gray-500">Actual vs standard cost</p>
            </button>
            <button type="button" wire:click="setTab('payroll')" class="rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:border-primary-300">
                <p class="text-sm text-gray-500">Payroll Cost</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['payroll_cost'], 2) }}</p>
                <p class="text-xs text-gray-500">Approved payroll in period</p>
            </button>
            <button type="button" wire:click="setTab('payroll')" class="rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:border-primary-300">
                <p class="text-sm text-gray-500">Statutory Outstanding</p>
                <p class="mt-1 text-2xl font-bold text-warning-600">₦{{ number_format($summary['statutory_outstanding'], 2) }}</p>
                <p class="text-xs text-gray-500">PAYE, pension, NHF, NSITF, ITF, WHT</p>
            </button>
            <button type="button" wire:click="setTab('assets')" class="rounded-xl border border-gray-200 bg-white p-5 text-left shadow-sm transition hover:border-primary-300">
                <p class="text-sm text-gray-500">Fixed Asset NBV</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['fixed_asset_value'], 2) }}</p>
                <p class="text-xs text-gray-500">Non-disposed assets</p>
            </button>
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach ([
                'overview' => 'Overview',
                'sales' => 'Sales',
                'orders' => 'Orders',
                'finance' => 'Finance',
                'procurement' => 'Procurement',
                'inventory' => 'Inventory',
                'logistics' => 'Logistics',
                'production' => 'Production',
                'payroll' => 'Payroll',
                'assets' => 'Fixed Assets',
            ] as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')" class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700' }}">{{ $label }}</button>
            @endforeach
        </div>

        @if ($tab === 'overview')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Recent Business Activity</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">When</th><th class="px-4 py-3">User</th><th class="px-4 py-3">Record</th><th class="px-4 py-3">Activity</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->recentActivity() as $audit)
                            <tr>
                                <td class="px-4 py-3 text-gray-600">{{ $audit->created_at?->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $audit->user?->name ?? 'System' }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ \App\Services\CommercialActivityService::modelLabel($audit->auditable_type) }} #{{ $audit->auditable_id }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ \App\Services\CommercialActivityService::summary($audit) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'sales')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Date</th><th class="px-4 py-3">Reference</th><th class="px-4 py-3">Agent</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3 text-right">Value</th><th class="px-4 py-3">Payment</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->sales() as $sale)
                            <tr>
                                <td class="px-4 py-3 text-gray-600">{{ $sale->created_at?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 font-medium">SR-{{ $sale->id }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $sale->agent?->name ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $sale->customer?->customer_name ?? $sale->customer_name ?? '—' }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $sale->total_value, 2) }}</td>
                                <td class="px-4 py-3">{{ $sale->is_credit ? 'Credit' : 'Cash' }}</td>
                                <td class="px-4 py-3">{{ $sale->status }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'orders')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Date</th><th class="px-4 py-3">Order</th><th class="px-4 py-3">Customer</th><th class="px-4 py-3 text-right">Value</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->orders() as $order)
                            <tr>
                                <td class="px-4 py-3 text-gray-600">{{ $order->created_at?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 font-medium">ORD-{{ str_pad((string) $order->id, 6, '0', STR_PAD_LEFT) }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $order->customer?->customer_name ?? '—' }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $order->total_price, 2) }}</td>
                                <td class="px-4 py-3">{{ $order->status?->getLabel() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'finance')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Invoice</th><th class="px-4 py-3">Type</th><th class="px-4 py-3">Party</th><th class="px-4 py-3">Date</th><th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3 text-right">Balance</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->financeInvoices() as $invoice)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $invoice->number }}</td>
                                <td class="px-4 py-3">{{ $invoice->type->getLabel() }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $invoice->customer?->customer_name ?? $invoice->supplier?->name ?? $invoice->vendor_name ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $invoice->invoice_date?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $invoice->total, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $invoice->balance, 2) }}</td>
                                <td class="px-4 py-3">{{ $invoice->status->getLabel() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'procurement')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">PO</th><th class="px-4 py-3">Supplier</th><th class="px-4 py-3">Expected</th><th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->purchaseOrders() as $order)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $order->number }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $order->supplier?->name }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $order->expected_delivery_date?->format('d/m/Y') ?? '—' }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $order->total, 2) }}</td>
                                <td class="px-4 py-3">{{ $order->status->getLabel() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'inventory')
            <div class="grid gap-6 lg:grid-cols-2">
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Value by Warehouse</div>
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Warehouse</th><th class="px-4 py-3 text-right">Quantity</th><th class="px-4 py-3 text-right">Value</th></tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($this->inventoryRows() as $row)
                                <tr><td class="px-4 py-3">{{ $row['product'] }} {{ $row['grammage'] }}g</td><td class="px-4 py-3 text-right">{{ number_format($row['quantity'], 2) }}</td><td class="px-4 py-3 text-right font-semibold">₦{{ number_format($row['value'], 2) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <h3 class="font-semibold text-gray-900">Inventory Controls</h3>
                    <p class="mt-2 text-sm text-gray-600">Open the valuation workspace for warehouse breakdowns, reconciliation, expired stock, and FEFO picking.</p>
                    <a href="{{ \App\Filament\Pages\InventoryValuation::getUrl() }}" class="mt-4 inline-block rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white">Open Inventory Valuation</a>
                </div>
            </div>
        @endif

        @if ($tab === 'logistics')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Run</th><th class="px-4 py-3">Date</th><th class="px-4 py-3">Driver</th><th class="px-4 py-3">Vehicle</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Stops</th><th class="px-4 py-3 text-right">Completed</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->deliveryRuns() as $run)
                            <tr>
                                <td class="px-4 py-3 font-medium">DR-{{ $run->id }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $run->run_date?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $run->driver?->name ?? '—' }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $run->vehicle?->plate_number ?? '—' }}</td>
                                <td class="px-4 py-3">{{ $run->status->getLabel() }}</td>
                                <td class="px-4 py-3 text-right">{{ $run->stops->count() }}</td>
                                <td class="px-4 py-3 text-right">{{ $run->stops->filter(fn ($stop) => $stop->isDelivered())->count() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'payroll')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Run</th><th class="px-4 py-3">Period</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Employees</th><th class="px-4 py-3 text-right">Gross</th><th class="px-4 py-3 text-right">PAYE</th><th class="px-4 py-3 text-right">Statutory</th><th class="px-4 py-3 text-right">Net Pay</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($this->payrollRuns() as $run)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $run->reference }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $run->period_start?->format('d/m/Y') }} - {{ $run->period_end?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3">{{ $run->status->getLabel() }}</td>
                                <td class="px-4 py-3 text-right">{{ $run->items_count }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->gross_total, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->paye_total, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->pension_employee_total + (float) $run->pension_employer_total + (float) $run->nhf_total + (float) $run->nsitf_total + (float) $run->itf_total, 2) }}</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format((float) $run->net_total, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-10 text-center text-gray-500">No payroll runs in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'assets')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Code</th><th class="px-4 py-3">Asset</th><th class="px-4 py-3">Category</th><th class="px-4 py-3 text-right">Cost</th><th class="px-4 py-3 text-right">Accumulated</th><th class="px-4 py-3 text-right">NBV</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Custodian</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($this->fixedAssets() as $asset)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $asset->code }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $asset->name }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $asset->category ?? '—' }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $asset->cost, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $asset->accumulated_depreciation, 2) }}</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format($asset->netBookValue(), 2) }}</td>
                                <td class="px-4 py-3">{{ $asset->status->getLabel() }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $asset->custodian?->name ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-10 text-center text-gray-500">No fixed assets registered.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'production')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Work Order</th><th class="px-4 py-3">Output</th><th class="px-4 py-3">BOM</th><th class="px-4 py-3 text-right">Standard</th><th class="px-4 py-3 text-right">Actual</th><th class="px-4 py-3 text-right">Variance</th><th class="px-4 py-3">Status</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->productionRuns() as $run)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $run->work_order_number ?? '#'.$run->id }}</td>
                                <td class="px-4 py-3">{{ $run->output_name }}</td>
                                <td class="px-4 py-3">{{ $run->billOfMaterial?->name ?? '—' }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->standard_cost, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->total_cost, 2) }}</td>
                                <td class="px-4 py-3 text-right font-semibold {{ (float) $run->variance > 0 ? 'text-danger-600' : 'text-success-600' }}">₦{{ number_format((float) $run->variance, 2) }}</td>
                                <td class="px-4 py-3">{{ $run->status }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
