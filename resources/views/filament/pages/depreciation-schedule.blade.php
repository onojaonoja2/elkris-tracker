<x-filament-panels::page>
    <?php $summary = $this->summary(); ?>

    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid gap-4 md:grid-cols-3">
                <label class="block text-sm font-medium text-gray-700">From
                    <input type="date" wire:model.live="from" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                </label>
                <label class="block text-sm font-medium text-gray-700">To
                    <input type="date" wire:model.live="to" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                </label>
                <div class="flex items-end text-sm text-gray-500">Run monthly depreciation from the header action.</div>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-4">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Assets</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($summary['assets']) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Depreciation Charge</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($summary['total'], 2) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Posted</p>
                <p class="mt-1 text-2xl font-bold text-success-600">{{ number_format($summary['posted']) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Pending Posting</p>
                <p class="mt-1 text-2xl font-bold text-warning-600">{{ number_format($summary['pending']) }}</p>
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Asset</th>
                        <th class="px-4 py-3">Period</th>
                        <th class="px-4 py-3 text-right">Depreciation</th>
                        <th class="px-4 py-3 text-right">Accumulated</th>
                        <th class="px-4 py-3">Journal</th>
                        <th class="px-4 py-3">Posted</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($this->rows() as $row)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="font-medium text-gray-900">{{ $row->asset?->code }}</div>
                                <div class="text-xs text-gray-500">{{ $row->asset?->name }}</div>
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ $row->period_start?->format('d/m/Y') }} - {{ $row->period_end?->format('d/m/Y') }}</td>
                            <td class="px-4 py-3 text-right font-semibold">₦{{ number_format((float) $row->amount, 2) }}</td>
                            <td class="px-4 py-3 text-right">₦{{ number_format((float) $row->accumulated_after, 2) }}</td>
                            <td class="px-4 py-3">{{ $row->journalEntry?->reference ?? '—' }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $row->posted_at?->format('d/m/Y H:i') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No depreciation has been posted for this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
