<div class="relative space-y-4">
    <div class="flex flex-col sm:flex-row gap-3">
        <input
            type="text"
            wire:model.live.debounce.300ms="search"
            placeholder="Search by agent, customer or order #..."
            class="w-full sm:w-64 px-3 py-2 text-sm border rounded-lg dark:bg-gray-800 dark:border-gray-700"
        />

        <select
            wire:model.live="statusFilter"
            class="w-full sm:w-48 px-3 py-2 text-sm border rounded-lg dark:bg-gray-800 dark:border-gray-700"
        >
            <option value="">All statuses</option>
            @foreach($this->statusOptions as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>

        @if($type === 'order')
            <select
                wire:model.live="stateFilter"
                class="w-full sm:w-48 px-3 py-2 text-sm border rounded-lg dark:bg-gray-800 dark:border-gray-700"
            >
                <option value="">All states</option>
                @foreach($this->stateOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>

            <select
                wire:model.live="agentFilter"
                class="w-full sm:w-56 px-3 py-2 text-sm border rounded-lg dark:bg-gray-800 dark:border-gray-700"
            >
                <option value="">All agents</option>
                @foreach($this->agentOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        @endif

        <button
            type="button"
            wire:click="exportCsv"
            class="whitespace-nowrap inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700"
        >
            Export
        </button>
    </div>

    <div class="overflow-auto max-h-[60vh]">
        @if($type === 'credit')
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-100 dark:bg-gray-800">
                    <tr>
                        <th class="px-3 py-2">Agent</th>
                        <th class="px-3 py-2">Customer</th>
                        <th class="px-3 py-2">Value</th>
                        <th class="px-3 py-2">Expected Date</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Created</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($this->records as $record)
                        <tr class="border-b">
                            <td class="px-3 py-2">{{ $record->agent?->name ?? 'N/A' }}</td>
                            <td class="px-3 py-2">{{ $record->customer_name ?? '-' }}</td>
                            <td class="px-3 py-2">₦{{ number_format($record->total_value, 2) }}</td>
                            <td class="px-3 py-2">{{ $record->expected_collection_date?->format('M d, Y') ?? '-' }}</td>
                            <td class="px-3 py-2">{{ str_replace('_', ' ', ucfirst($record->credit_status)) }}</td>
                            <td class="px-3 py-2">{{ $record->created_at->format('M d, Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-4 text-center text-gray-500">No records found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        @else
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-100 dark:bg-gray-800">
                    <tr>
                        <th class="px-3 py-2">Order #</th>
                        <th class="px-3 py-2">Customer</th>
                        <th class="px-3 py-2">State</th>
                        <th class="px-3 py-2">Submitted By</th>
                        <th class="px-3 py-2">Assigned To</th>
                        <th class="px-3 py-2">Value</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Date</th>
                        @if($this->canViewPaymentProof())
                            <th class="px-3 py-2">Proof</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($this->records as $record)
                        <tr class="border-b">
                            <td class="px-3 py-2">#{{ $record->id }}</td>
                            <td class="px-3 py-2">{{ $record->customer?->customer_name ?? '-' }}</td>
                            <td class="px-3 py-2">{{ $record->customer?->stateRelation?->name ?? '-' }}</td>
                            <td class="px-3 py-2">{{ $record->user?->name ?? '-' }}</td>
                            <td class="px-3 py-2">
                                @if ($record->assignedTo)
                                    <div class="font-medium">{{ $record->assignedTo->name }}</div>
                                    @if ($record->assignedTo->state?->name || $record->assignedTo->lga?->name)
                                        <div class="text-xs text-gray-500 dark:text-gray-400">
                                            {{ collect([$record->assignedTo->lga?->name, $record->assignedTo->state?->name])->filter()->implode(', ') }}
                                        </div>
                                    @endif
                                @else
                                    -
                                @endif
                            </td>
                            <td class="px-3 py-2">₦{{ number_format($record->total_price, 2) }}</td>
                            <td class="px-3 py-2">{{ str_replace('_', ' ', ucfirst($record->status->value)) }}</td>
                            <td class="px-3 py-2">{{ $record->created_at->format('M d, Y H:i') }}</td>
                            @if($this->canViewPaymentProof())
                                <td class="px-3 py-2">
                                    @if ($record->status === \App\Enums\OrderStatus::Delivered && $record->hasPaymentProof())
                                        <button
                                            type="button"
                                            wire:click="viewProof({{ $record->id }})"
                                            class="inline-flex items-center gap-1 text-sm font-medium text-primary-600 hover:text-primary-500"
                                        >
                                            View Proof
                                        </button>
                                    @else
                                        <span class="text-gray-400">–</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $this->canViewPaymentProof() ? 9 : 8 }}" class="px-3 py-4 text-center text-gray-500">No records found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        @endif
    </div>

    <div class="flex justify-center">
        {{ $this->records->links(data: ['scrollTo' => false]) }}
    </div>

    @include('livewire.order-payment-proof-overlay')
</div>
