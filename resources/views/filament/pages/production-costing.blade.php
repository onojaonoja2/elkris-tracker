<x-filament-panels::page>
    <?php $summary = $this->summary(); ?>

    <div class="space-y-6">
        <div class="grid gap-4 md:grid-cols-4">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><p class="text-sm text-gray-500">Runs</p><p class="mt-1 text-2xl font-bold">{{ $summary['runs'] }}</p></div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><p class="text-sm text-gray-500">Standard Cost</p><p class="mt-1 text-2xl font-bold">₦{{ number_format($summary['standard'], 2) }}</p></div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><p class="text-sm text-gray-500">Actual Cost</p><p class="mt-1 text-2xl font-bold">₦{{ number_format($summary['actual'], 2) }}</p></div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><p class="text-sm text-gray-500">Variance</p><p class="mt-1 text-2xl font-bold {{ $summary['variance'] > 0 ? 'text-danger-600' : 'text-success-600' }}">₦{{ number_format($summary['variance'], 2) }}</p></div>
        </div>

        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="setTab('variance')" class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === 'variance' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700' }}">Variance Analysis</button>
            <button type="button" wire:click="setTab('boms')" class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === 'boms' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700' }}">BOM Standards</button>
        </div>

        @if ($tab === 'variance')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Work Order</th><th class="px-4 py-3">Output</th><th class="px-4 py-3">BOM</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Standard</th><th class="px-4 py-3 text-right">Material</th><th class="px-4 py-3 text-right">Labour</th><th class="px-4 py-3 text-right">Overhead</th><th class="px-4 py-3 text-right">Actual</th><th class="px-4 py-3 text-right">Variance</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->runs() as $run)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $run->work_order_number ?? '#'.$run->id }}</td>
                                <td class="px-4 py-3">{{ $run->output_name }}</td>
                                <td class="px-4 py-3">{{ $run->billOfMaterial?->name ?? '—' }}</td>
                                <td class="px-4 py-3">{{ $run->status }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->standard_cost, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->actual_material_cost, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->labor_cost, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $run->overhead_cost, 2) }}</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format((float) $run->total_cost, 2) }}</td>
                                <td class="px-4 py-3 text-right font-semibold {{ (float) $run->variance > 0 ? 'text-danger-600' : 'text-success-600' }}">₦{{ number_format((float) $run->variance, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'boms')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">BOM</th><th class="px-4 py-3">Output</th><th class="px-4 py-3">Batch</th><th class="px-4 py-3 text-right">Material</th><th class="px-4 py-3 text-right">Labour</th><th class="px-4 py-3 text-right">Overhead</th><th class="px-4 py-3 text-right">Standard Total</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->boms() as $bom)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $bom->code }} - {{ $bom->name }}</td>
                                <td class="px-4 py-3">{{ $bom->productType?->name }} {{ $bom->grammage }}g</td>
                                <td class="px-4 py-3">{{ $bom->output_quantity }} {{ $bom->output_unit }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format($bom->standardMaterialCost(), 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $bom->labor_cost, 2) }}</td>
                                <td class="px-4 py-3 text-right">₦{{ number_format((float) $bom->overhead_cost, 2) }}</td>
                                <td class="px-4 py-3 text-right font-semibold">₦{{ number_format($bom->standardTotalCost(), 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
