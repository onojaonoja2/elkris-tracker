<div class="space-y-4">
    <div>
        <h3 class="text-base font-semibold text-gray-900">{{ $distributor->name }}</h3>
        <p class="text-sm text-gray-500">{{ $distributor->state?->name ?? 'No state assigned' }}</p>
    </div>

    <div class="overflow-hidden rounded-xl border border-gray-200">
        <table class="w-full text-left text-sm">
            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Weight</th>
                    <th class="px-4 py-3 text-right">Quantity</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($rows as $row)
                    <tr>
                        <td class="px-4 py-3">{{ $row->productType?->name ?? 'Unknown' }}</td>
                        <td class="px-4 py-3">{{ $row->grammage }}g</td>
                        <td class="px-4 py-3 text-right">{{ number_format($row->quantity) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-4 py-8 text-center text-gray-500">No approved inventory yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
