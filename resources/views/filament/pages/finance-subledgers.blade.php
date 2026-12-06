<x-filament-panels::page>
    <div class="space-y-6">
        <div class="flex gap-2">
            <button
                type="button"
                wire:click="setTab('receivables')"
                class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === 'receivables' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700' }}"
            >
                Accounts Receivable
            </button>
            <button
                type="button"
                wire:click="setTab('payables')"
                class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === 'payables' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700' }}"
            >
                Accounts Payable
            </button>
        </div>

        @php
            $invoices = $tab === 'receivables' ? $this->receivables() : $this->payables();
            $totals = $this->totals($invoices);
        @endphp

        <div class="grid gap-4 md:grid-cols-3">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Outstanding Balance</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">₦{{ number_format($totals['total'], 2) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Overdue Balance</p>
                <p class="mt-1 text-2xl font-bold text-danger-600">₦{{ number_format($totals['overdue'], 2) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Open Documents</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $totals['count'] }}</p>
                <p class="text-xs text-gray-500">{{ $totals['overdue_count'] }} overdue</p>
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Document</th>
                        <th class="px-4 py-3">{{ $tab === 'receivables' ? 'Customer' : 'Supplier' }}</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Due</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3 text-right">Balance</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $invoice->number }}</td>
                            <td class="px-4 py-3 text-gray-700">
                                {{ $tab === 'receivables' ? ($invoice->customer?->customer_name ?? '—') : ($invoice->vendor_name ?? '—') }}
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ $invoice->invoice_date?->format('d/m/Y') }}</td>
                            <td class="px-4 py-3 {{ $invoice->due_date?->isBefore(today()) ? 'font-semibold text-danger-600' : 'text-gray-600' }}">
                                {{ $invoice->due_date?->format('d/m/Y') ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-right text-gray-700">₦{{ number_format((float) $invoice->total, 2) }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-gray-900">₦{{ number_format((float) $invoice->balance, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-gray-500">
                                No open {{ $tab === 'receivables' ? 'receivable' : 'payable' }} documents.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
