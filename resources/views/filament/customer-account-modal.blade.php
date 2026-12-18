<div class="p-1">
    @if ($customer)
        <div class="mb-3 rounded-lg border border-gray-200 p-3 text-sm">
            <div class="font-semibold">{{ $customer->customer_name }}</div>
            <div class="text-gray-500">
                {{ $customer->phone_number ?? '—' }}
                @if ($customer->address)
                    · {{ $customer->address }}
                @endif
                @if ($customer->city || $customer->state)
                    · {{ trim(($customer->city ?? '').' '.($customer->state ?? '')) }}
                @endif
            </div>
        </div>

        {!! \App\Services\CustomerAccountService::renderSummaryHtml($customer) !!}
    @endif
</div>
