<x-filament-panels::page>
    <?php $summary = $this->summary(); ?>

    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <label class="block text-sm font-medium text-gray-700">
                Warehouse filter
                <select wire:model.live="warehouseId" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                    <option value="">All warehouses</option>
                    @foreach ($this->warehouses() as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="grid gap-4 md:grid-cols-4">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Inventory Value</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['value'], 2) }}</p>
                <p class="text-xs text-gray-500">{{ number_format($summary['quantity'], 2) }} batched units</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Average Unit Cost</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['average_unit_cost'], 2) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Unbatched Stock</p>
                <p class="mt-1 text-2xl font-bold text-warning-600">{{ number_format($summary['unbatched_quantity'], 2) }}</p>
                <p class="text-xs text-gray-500">Legacy stock without batch cost</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Expired / Quarantine</p>
                <p class="mt-1 text-2xl font-bold text-danger-600">₦{{ number_format($summary['expired_value'] + $summary['quarantine_value'], 2) }}</p>
                <p class="text-xs text-gray-500">{{ number_format($summary['expired_quantity'] + $summary['quarantine_quantity'], 2) }} units</p>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach ([
                'valuation' => 'Valuation',
                'reconciliation' => 'Stock Reconciliation',
                'expired' => 'Expired & Quarantine',
                'fefo' => 'FEFO Picking',
            ] as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')" class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @if ($tab === 'valuation')
            <div class="grid gap-6 lg:grid-cols-2">
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">By Warehouse</div>
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Warehouse</th><th class="px-4 py-3 text-right">Quantity</th><th class="px-4 py-3 text-right">Value</th></tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($this->byWarehouse() as $row)
                                <tr><td class="px-4 py-3 text-gray-700">{{ $row['warehouse'] }}</td><td class="px-4 py-3 text-right">{{ number_format($row['quantity'], 2) }}</td><td class="px-4 py-3 text-right font-semibold">₦{{ number_format($row['value'], 2) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">By Product</div>
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Product</th><th class="px-4 py-3">Weight</th><th class="px-4 py-3 text-right">Quantity</th><th class="px-4 py-3 text-right">Value</th></tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($this->byProduct() as $row)
                                <tr><td class="px-4 py-3 text-gray-700">{{ $row['product'] }}</td><td class="px-4 py-3 text-gray-600">{{ $row['grammage'] }}g</td><td class="px-4 py-3 text-right">{{ number_format($row['quantity'], 2) }}</td><td class="px-4 py-3 text-right font-semibold">₦{{ number_format($row['value'], 2) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($tab === 'reconciliation')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Warehouse</th><th class="px-4 py-3">Product</th><th class="px-4 py-3">Weight</th><th class="px-4 py-3 text-right">Inventory</th><th class="px-4 py-3 text-right">Batched</th><th class="px-4 py-3 text-right">Variance</th><th class="px-4 py-3 text-right">Batch Value</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->reconciliation() as $row)
                            <tr>
                                <td class="px-4 py-3 text-gray-700">{{ $row['warehouse'] }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $row['product'] }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $row['grammage'] }}g</td>
                                <td class="px-4 py-3 text-right">{{ number_format($row['inventory_quantity'], 2) }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format($row['batch_quantity'], 2) }}</td>
                                <td class="px-4 py-3 text-right font-semibold {{ $row['variance'] == 0 ? 'text-success-600' : 'text-danger-600' }}">{{ number_format($row['variance'], 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format($row['batch_value'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'expired')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Batch</th><th class="px-4 py-3">Warehouse</th><th class="px-4 py-3">Product</th><th class="px-4 py-3">Expiry</th><th class="px-4 py-3 text-right">Quantity</th><th class="px-4 py-3 text-right">Value</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->expired() as $row)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $row['batch']->batch_number }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $row['warehouse'] }}</td>
                                <td class="px-4 py-3 text-gray-700">{{ $row['product'] }}</td>
                                <td class="px-4 py-3 text-danger-600">{{ $row['expiry_date']?->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format($row['quantity'], 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format($row['value'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'fefo')
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h3 class="font-semibold text-gray-900">First-Expired, First-Out Picking</h3>
                <p class="mt-1 text-sm text-gray-500">See which batches would be allocated for an issue before committing the movement.</p>
                <div class="mt-4 grid gap-4 md:grid-cols-4">
                    <label class="text-sm text-gray-700">Warehouse<select wire:model="warehouseId" class="mt-1 w-full rounded-lg border-gray-300"><option value="">Select</option>@foreach ($this->warehouses() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                    <label class="text-sm text-gray-700">Product<select wire:model="productTypeId" class="mt-1 w-full rounded-lg border-gray-300"><option value="">Select</option>@foreach ($this->productTypes() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                    <label class="text-sm text-gray-700">Weight (g)<input type="number" wire:model="grammage" class="mt-1 w-full rounded-lg border-gray-300" min="1"></label>
                    <label class="text-sm text-gray-700">Quantity<input type="number" wire:model="pickQuantity" class="mt-1 w-full rounded-lg border-gray-300" min="0.01" step="0.01"></label>
                </div>
                <button type="button" wire:click="runFefoPick" class="mt-4 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white">Allocate FEFO</button>

                @if ($pickMessage)
                    <p class="mt-3 text-sm text-gray-600">{{ $pickMessage }}</p>
                @endif

                @if ($pickResults !== [])
                    <div class="mt-4 overflow-hidden rounded-lg border border-gray-200">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Batch</th><th class="px-4 py-3">Expiry</th><th class="px-4 py-3 text-right">Quantity</th><th class="px-4 py-3 text-right">Unit Cost</th><th class="px-4 py-3 text-right">Cost</th></tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($pickResults as $row)
                                    <tr><td class="px-4 py-3">{{ $row['batch_number'] }}</td><td class="px-4 py-3">{{ $row['expiry_date'] ?? '—' }}</td><td class="px-4 py-3 text-right">{{ number_format($row['quantity'], 2) }}</td><td class="px-4 py-3 text-right">₦{{ number_format($row['unit_cost'], 2) }}</td><td class="px-4 py-3 text-right">₦{{ number_format($row['total_cost'], 2) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </div>
</x-filament-panels::page>
