@php
    $money = fn ($value): string => $value === null ? '-' : '₦'.number_format((float) $value, 2);
    $percent = fn ($value): string => $value === null ? '-' : number_format((float) $value, 1).'%';

    $toneClasses = [
        'primary' => 'text-primary-600 dark:text-primary-400',
        'success' => 'text-success-600 dark:text-success-400',
        'warning' => 'text-warning-600 dark:text-warning-400',
        'danger' => 'text-danger-600 dark:text-danger-400',
        'gray' => 'text-gray-900 dark:text-white',
    ];
@endphp

<div class="space-y-5 text-sm">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-wide text-primary-600 dark:text-primary-400">{{ $detail['type'] }}</p>
            <h2 class="mt-1 truncate text-2xl font-bold text-gray-900 dark:text-white">{{ $detail['name'] }}</h2>

            @if ($detail['location'])
                <p class="mt-1 text-gray-500 dark:text-gray-400">{{ $detail['location'] }}</p>
            @endif

            <div class="mt-3 flex flex-wrap items-center gap-2">
                @if ($detail['status'])
                    <span class="rounded-full bg-success-100 px-2.5 py-1 text-xs font-semibold text-success-700 dark:bg-success-500/10 dark:text-success-400">{{ $detail['status'] }}</span>
                @endif

                @foreach ($detail['meta'] as $label => $value)
                    <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                        {{ $label }}: {{ $value }}
                    </span>
                @endforeach
            </div>
        </div>

        <div class="space-y-1 text-right text-xs text-gray-500 dark:text-gray-400">
            @if ($detail['phone'])
                <p><span class="font-semibold text-gray-700 dark:text-gray-300">Phone:</span> {{ $detail['phone'] }}</p>
            @endif

            @if ($detail['email'])
                <p><span class="font-semibold text-gray-700 dark:text-gray-300">Email:</span> {{ $detail['email'] }}</p>
            @endif

            @if ($detail['profile_url'])
                <p>
                    <a href="{{ $detail['profile_url'] }}" class="font-semibold text-primary-600 hover:underline dark:text-primary-400">Open profile</a>
                </p>
            @endif
        </div>
    </div>

    @if ($detail['metrics'] !== [])
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($detail['metrics'] as $metric)
                <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800/60">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $metric['label'] }}</p>
                    <p class="mt-1 text-xl font-bold {{ $toneClasses[$metric['tone']] ?? $toneClasses['gray'] }}">{{ $metric['value'] }}</p>
                    @if ($metric['hint'])
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $metric['hint'] }}</p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if ($detail['progress'] !== [])
        <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                Current Period Progress
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-4 py-2">Period</th>
                            <th class="px-4 py-2 text-right">Target</th>
                            <th class="px-4 py-2 text-right">Actual</th>
                            <th class="px-4 py-2 text-right">%</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'] as $period => $label)
                            @php $bucket = $detail['progress'][$period] ?? null; @endphp
                            <tr>
                                <td class="px-4 py-2 font-medium">{{ $label }}</td>
                                <td class="px-4 py-2 text-right">{{ $bucket && $bucket->target !== null ? $money($bucket->target) : '-' }}</td>
                                <td class="px-4 py-2 text-right">{{ $money($bucket->actual ?? 0) }}</td>
                                <td class="px-4 py-2 text-right">{{ $percent($bucket->percentage ?? null) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($detail['stock_items'] !== [])
        <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="flex items-center justify-between border-b border-gray-200 bg-gray-50 px-4 py-3 dark:border-gray-700 dark:bg-gray-800">
                <span class="font-semibold text-gray-900 dark:text-white">Stock on Hand</span>
                <span class="text-xs font-semibold text-gray-500 dark:text-gray-400">{{ number_format($detail['stock_total']) }} units</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-4 py-2">Product</th>
                            <th class="px-4 py-2">Grammage</th>
                            <th class="px-4 py-2 text-right">Quantity</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($detail['stock_items'] as $item)
                            <tr>
                                <td class="px-4 py-2 font-medium">{{ $item['product'] }}</td>
                                <td class="px-4 py-2">{{ $item['grammage'] }}</td>
                                <td class="px-4 py-2 text-right">{{ number_format($item['quantity']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($detail['team'] && $detail['team']['rows'] !== [])
        <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                {{ $detail['team']['title'] }}
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-4 py-2">{{ $detail['team']['kind'] === 'asm' ? 'ASM' : 'CSR' }}</th>
                            <th class="px-4 py-2">{{ $detail['team']['kind'] === 'asm' ? 'States' : 'Location' }}</th>
                            <th class="px-4 py-2 text-right">Sales</th>
                            <th class="px-4 py-2 text-right">Stock</th>
                            <th class="px-4 py-2 text-right">Monthly %</th>
                            <th class="px-4 py-2 text-right">Compliance</th>
                            <th class="px-4 py-2 text-right">{{ $detail['team']['kind'] === 'asm' ? 'CSRs' : 'Customers' }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($detail['team']['rows'] as $row)
                            <tr
                                wire:click="openEntityDetail('user', {{ $row['id'] }})"
                                class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50"
                            >
                                <td class="px-4 py-2 font-medium text-primary-600 dark:text-primary-400">{{ $row['name'] }}</td>
                                <td class="px-4 py-2 text-gray-600 dark:text-gray-300">{{ $row['location'] }}</td>
                                <td class="px-4 py-2 text-right">{{ $money($row['sales']) }}</td>
                                <td class="px-4 py-2 text-right">{{ number_format($row['stock']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $percent($row['attainment']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $percent($row['compliance']) }}</td>
                                <td class="px-4 py-2 text-right">{{ number_format($detail['team']['kind'] === 'asm' ? $row['csrs'] : $row['customers']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($detail['recent_sales'] !== [])
        <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                Recent Sales
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-4 py-2">Date</th>
                            <th class="px-4 py-2">Customer</th>
                            <th class="px-4 py-2 text-right">Value</th>
                            <th class="px-4 py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($detail['recent_sales'] as $sale)
                            <tr>
                                <td class="px-4 py-2">{{ $sale['date'] }}</td>
                                <td class="px-4 py-2">{{ $sale['customer'] }}</td>
                                <td class="px-4 py-2 text-right">{{ $money($sale['value']) }}</td>
                                <td class="px-4 py-2">{{ $sale['status'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
