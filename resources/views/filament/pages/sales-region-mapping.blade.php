<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-gray-900">North / South Sales Region Mapping</h3>
                    <p class="mt-1 text-sm text-gray-500">Assign each state to the operating sales region used by the Sales Command dashboards. Historical sales keep their original attribution.</p>
                </div>
                <div class="flex gap-2">
                    <a href="{{ \App\Filament\Resources\SalesRegions\SalesRegionResource::getUrl('index') }}" class="rounded-lg bg-gray-100 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-200">Manage Zones</a>
                    <button type="button" wire:click="applyDefaultMapping" wire:confirm="Apply the default geopolitical mapping to every state?" class="rounded-lg bg-gray-100 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-200">Apply Default Mapping</button>
                    <button type="button" wire:click="save" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">Save Mapping</button>
                </div>
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">State</th>
                        <th class="px-4 py-3">Geopolitical Region</th>
                        <th class="px-4 py-3">Sales Region</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($this->states() as $state)
                        <tr>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $state->name }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $state->region?->name ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <select wire:model="mapping.{{ $state->id }}" class="w-full rounded-lg border-gray-300 text-sm">
                                    <option value="">Unassigned</option>
                                    @foreach ($this->salesRegions() as $salesRegion)
                                        <option value="{{ $salesRegion->id }}">{{ $salesRegion->name }}</option>
                                    @endforeach
                                </select>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
