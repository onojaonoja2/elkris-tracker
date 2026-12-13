<x-filament-panels::page>
    <?php
        $summary = $this->summary();
        $tabs = $this->tabs();
        $money = fn ($value): string => '₦'.number_format((float) $value, 2);
        $percent = fn ($value): string => $value === null ? '-' : number_format((float) $value, 1).'%';
    ?>

    <div class="space-y-6">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <p class="text-sm text-gray-500 dark:text-gray-400">Booked Sales</p>
                <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ $money($summary['booked_sales']) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Non-rejected sales records</p>
            </div>
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <p class="text-sm text-gray-500 dark:text-gray-400">Collected Revenue</p>
                <p class="mt-1 text-2xl font-bold text-success-600 dark:text-success-400">{{ $money($summary['collected_revenue']) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Cash + collected credit</p>
            </div>
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <p class="text-sm text-gray-500 dark:text-gray-400">Sales Records</p>
                <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ number_format($summary['sales_records']) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ number_format($summary['pending_sales']) }} pending approval</p>
            </div>
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <p class="text-sm text-gray-500 dark:text-gray-400">Active CSRs</p>
                <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ number_format($summary['active_csrs']) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ number_format($summary['reporting_csrs']) }} reported this period</p>
            </div>
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <p class="text-sm text-gray-500 dark:text-gray-400">Active Merchandisers</p>
                <p class="mt-1 text-2xl font-bold text-warning-600 dark:text-warning-400">{{ number_format($summary['active_merchandisers']) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Registered merchandisers in scope</p>
            </div>
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <p class="text-sm text-gray-500 dark:text-gray-400">Weekly Reporting Compliance</p>
                <p class="mt-1 text-2xl font-bold {{ $summary['compliance'] >= 80 ? 'text-success-600 dark:text-success-400' : 'text-warning-600 dark:text-warning-400' }}">{{ $percent($summary['compliance']) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">CSR-weeks with at least one sale</p>
            </div>
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <p class="text-sm text-gray-500 dark:text-gray-400">Active ASMs</p>
                <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ number_format($summary['active_asms']) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Area Sales Managers</p>
            </div>
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <p class="text-sm text-gray-500 dark:text-gray-400">Current Target</p>
                <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ $summary['target'] !== null ? $money($summary['target']) : '-' }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Attainment {{ $percent($summary['attainment']) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <p class="text-sm text-gray-500 dark:text-gray-400">CSR Stock on Hand</p>
                <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ number_format($summary['stock_units']) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Units across visible CSRs</p>
            </div>
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <p class="text-sm text-gray-500 dark:text-gray-400">Pending Target Approvals</p>
                <p class="mt-1 text-2xl font-bold text-warning-600 dark:text-warning-400">{{ number_format($summary['pending_targets']) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Awaiting master approval</p>
            </div>
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <p class="text-sm text-gray-500 dark:text-gray-400">Pending Sales Approvals</p>
                <p class="mt-1 text-2xl font-bold text-warning-600 dark:text-warning-400">{{ number_format($summary['pending_sales']) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Pending or receipt uploaded</p>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            @foreach (['daily' => 'Today', 'weekly' => 'This Week', 'monthly' => 'This Month'] as $key => $label)
                @php $bucket = $summary['target_breakdown_summary'][$key]; @endphp
                <div class="rounded-xl border border-primary-200 bg-primary-50 p-5 shadow-sm dark:border-primary-500/30 dark:bg-primary-500/10">
                    <p class="text-sm font-semibold text-primary-700 dark:text-primary-300">{{ $label }} Target</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ $bucket && $bucket->target !== null ? $money($bucket->target) : '-' }}</p>
                    <p class="text-xs text-gray-600 dark:text-gray-300">Actual {{ $money($bucket->actual ?? 0) }} - Attainment {{ $percent($bucket->attainment ?? null) }}</p>
                </div>
            @endforeach
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach ($tabs as $key => $label)
                <button
                    type="button"
                    wire:click="setTab('{{ $key }}')"
                    class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-primary-600 text-white' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-700' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @if ($tab === 'overview')
            @php
                $regions = $this->regionRows();
                $states = $this->stateRows()->sortByDesc('actual')->take(5);
                $csrRows = $this->csrRows();
                $csrs = $csrRows->sortByDesc('actual')->take(5);
                $nonPerformingCsrs = $csrRows->filter(fn ($csr): bool => $csr->is_non_performing);
                $asms = $this->asmRows()->sortByDesc('actual')->take(5);
            @endphp

            <div class="grid gap-6 xl:grid-cols-2">
                @if ($this->scope()->isNational() || auth()->user()->isRegionalManager())
                    <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                        <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">Regional Comparison</div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                                <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    <tr>
                                        <th rowspan="2" class="px-4 py-3">Region</th>
                                        <th rowspan="2" class="px-4 py-3 text-right">Actual</th>
                                        <th rowspan="2" class="px-4 py-3 text-right">Target</th>
                                        <th rowspan="2" class="px-4 py-3 text-right">Attainment</th>
                                        <th rowspan="2" class="px-4 py-3 text-right">CSRs</th>
                                        @include('filament.partials.target-progress-header')
                                    </tr>
                                    <tr>
                                        @include('filament.partials.target-progress-subheader')
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                    @forelse ($regions as $region)
                                        <tr
                                            wire:click="openEntityDetail('region', {{ $region->id }})"
                                            class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50"
                                        >
                                            <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $region->name }}</td>
                                            <td class="px-4 py-3 text-right">{{ $money($region->actual) }}</td>
                                            <td class="px-4 py-3 text-right">{{ $region->target !== null ? $money($region->target) : '-' }}</td>
                                            <td class="px-4 py-3 text-right">{{ $percent($region->attainment) }}</td>
                                            <td class="px-4 py-3 text-right">{{ $region->csrs }}</td>
                                            @include('filament.partials.target-progress-cells', ['progress' => $region->progress])
                                        </tr>
                                    @empty
                                        <tr><td colspan="14" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">No regions visible.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                    <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">Sales Trend (6 Months)</div>
                    <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                        <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400"><tr><th class="px-4 py-3">Month</th><th class="px-4 py-3 text-right">Booked Sales</th><th class="px-4 py-3">Bar</th></tr></thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @php $maxTrend = max(1, (float) $this->trendRows()->max('value')); @endphp
                            @foreach ($this->trendRows() as $trend)
                                <tr>
                                    <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ $trend->month }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($trend->value) }}</td>
                                    <td class="px-4 py-3">
                                        <div class="h-2 rounded-full bg-gray-100 dark:bg-gray-800">
                                            <div class="h-2 rounded-full bg-primary-500" style="width: {{ min(100, ($trend->value / $maxTrend) * 100) }}%"></div>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="grid gap-6 xl:grid-cols-2">
                <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                    <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">Top States</div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                            <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th rowspan="2" class="px-4 py-3">State</th>
                                    <th rowspan="2" class="px-4 py-3">Region</th>
                                    <th rowspan="2" class="px-4 py-3 text-right">Actual</th>
                                    <th rowspan="2" class="px-4 py-3 text-right">CSRs</th>
                                    @include('filament.partials.target-progress-header')
                                </tr>
                                <tr>
                                    @include('filament.partials.target-progress-subheader')
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @forelse ($states as $state)
                                    <tr>
                                        <td class="px-4 py-3 font-medium">{{ $state->name }}</td>
                                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $state->region }}</td>
                                        <td class="px-4 py-3 text-right">{{ $money($state->actual) }}</td>
                                        <td class="px-4 py-3 text-right">{{ $state->csrs }}</td>
                                        @include('filament.partials.target-progress-cells', ['progress' => $state->progress])
                                    </tr>
                                @empty
                                    <tr><td colspan="13" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">No state sales in this period.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                    <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">Top CSRs</div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                            <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th rowspan="2" class="px-4 py-3">CSR</th>
                                    <th rowspan="2" class="px-4 py-3">State</th>
                                    <th rowspan="2" class="px-4 py-3 text-right">Actual</th>
                                    <th rowspan="2" class="px-4 py-3 text-right">Records</th>
                                    @include('filament.partials.target-progress-header')
                                </tr>
                                <tr>
                                    @include('filament.partials.target-progress-subheader')
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @forelse ($csrs as $csr)
                                    <tr
                                        wire:click="openEntityDetail('user', {{ $csr->id }})"
                                        class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50"
                                    >
                                        <td class="px-4 py-3 font-medium">{{ $csr->name }}</td>
                                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $csr->state }}</td>
                                        <td class="px-4 py-3 text-right">{{ $money($csr->actual) }}</td>
                                        <td class="px-4 py-3 text-right">{{ $csr->records }}</td>
                                        @include('filament.partials.target-progress-cells', ['progress' => $csr->progress])
                                    </tr>
                                @empty
                                    <tr><td colspan="13" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">No CSR sales in this period.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">Top ASMs — Target Progress</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                        <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <tr>
                                <th rowspan="2" class="px-4 py-3">ASM</th>
                                <th rowspan="2" class="px-4 py-3">Reports To</th>
                                <th rowspan="2" class="px-4 py-3">States</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Actual</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Target</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Attainment</th>
                                @include('filament.partials.target-progress-header')
                            </tr>
                            <tr>
                                @include('filament.partials.target-progress-subheader')
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($asms as $asm)
                                <tr
                                    wire:click="openEntityDetail('user', {{ $asm->id }})"
                                    class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50"
                                >
                                    <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $asm->name }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $asm->region }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $asm->states }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($asm->actual) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $asm->target !== null ? $money($asm->target) : '-' }}</td>
                                    <td class="px-4 py-3 text-right">{{ $percent($asm->attainment) }}</td>
                                    @include('filament.partials.target-progress-cells', ['progress' => $asm->progress])
                                </tr>
                            @empty
                                <tr><td colspan="15" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">No ASMs visible.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if ($nonPerformingCsrs->isNotEmpty())
                <div class="overflow-hidden rounded-xl border border-danger-200 bg-white dark:border-danger-500/30 dark:bg-gray-900 shadow-sm">
                    <div class="border-b border-danger-200 bg-danger-50 px-4 py-3 font-semibold text-danger-800 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-300">Non-Performing CSRs (below 50% monthly attainment)</div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                            <thead class="bg-danger-50 dark:bg-danger-500/10 text-xs uppercase tracking-wide text-danger-700 dark:text-danger-400">
                                <tr>
                                    <th rowspan="2" class="px-4 py-3">CSR</th>
                                    <th rowspan="2" class="px-4 py-3">ASM</th>
                                    <th rowspan="2" class="px-4 py-3">State</th>
                                    <th rowspan="2" class="px-4 py-3 text-right">Monthly Target</th>
                                    <th rowspan="2" class="px-4 py-3 text-right">Monthly Actual</th>
                                    <th rowspan="2" class="px-4 py-3 text-right">Monthly %</th>
                                    @include('filament.partials.target-progress-header')
                                </tr>
                                <tr>
                                    @include('filament.partials.target-progress-subheader')
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($nonPerformingCsrs as $csr)
                                    <tr
                                        wire:click="openEntityDetail('user', {{ $csr->id }})"
                                        class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50"
                                    >
                                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $csr->name }}</td>
                                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $csr->asm }}</td>
                                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $csr->state }}</td>
                                        <td class="px-4 py-3 text-right">{{ $csr->progress['monthly']->target !== null ? $money($csr->progress['monthly']->target) : '-' }}</td>
                                        <td class="px-4 py-3 text-right">{{ $money($csr->progress['monthly']->actual) }}</td>
                                        <td class="px-4 py-3 text-right font-semibold text-danger-600 dark:text-danger-400">{{ $percent($csr->progress['monthly']->percentage) }}</td>
                                        @include('filament.partials.target-progress-cells', ['progress' => $csr->progress])
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        @endif

        @if ($tab === 'regions')
            <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">Sales Performance by Region</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                        <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <tr>
                                <th rowspan="2" class="px-4 py-3">Region</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Actual</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Target</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Attainment</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Active CSRs</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Reporting</th>
                                <th rowspan="2" class="px-4 py-3 text-right">ASMs</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Compliance</th>
                                @include('filament.partials.target-progress-header')
                            </tr>
                            <tr>
                                @include('filament.partials.target-progress-subheader')
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($this->regionRows() as $region)
                                <tr
                                    wire:click="openEntityDetail('region', {{ $region->id }})"
                                    class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50"
                                >
                                    <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $region->name }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($region->actual) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $region->target !== null ? $money($region->target) : '-' }}</td>
                                    <td class="px-4 py-3 text-right">{{ $percent($region->attainment) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $region->csrs }}</td>
                                    <td class="px-4 py-3 text-right">{{ $region->reporting_csrs }}</td>
                                    <td class="px-4 py-3 text-right">{{ $region->asms }}</td>
                                    <td class="px-4 py-3 text-right">{{ $percent($region->compliance) }}</td>
                                    @include('filament.partials.target-progress-cells', ['progress' => $region->progress])
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($tab === 'states')
            <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">State Performance</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                        <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <tr>
                                <th rowspan="2" class="px-4 py-3">State</th>
                                <th rowspan="2" class="px-4 py-3">Region</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Actual</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Target</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Attainment</th>
                                <th rowspan="2" class="px-4 py-3 text-right">CSRs</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Reporting</th>
                                <th rowspan="2" class="px-4 py-3 text-right">ASMs</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Compliance</th>
                                @include('filament.partials.target-progress-header')
                            </tr>
                            <tr>
                                @include('filament.partials.target-progress-subheader')
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($this->stateRows() as $state)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $state->name }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $state->region }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($state->actual) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $state->target !== null ? $money($state->target) : '-' }}</td>
                                    <td class="px-4 py-3 text-right">{{ $percent($state->attainment) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $state->csrs }}</td>
                                    <td class="px-4 py-3 text-right">{{ $state->reporting_csrs }}</td>
                                    <td class="px-4 py-3 text-right">{{ $state->asms }}</td>
                                    <td class="px-4 py-3 text-right">{{ $percent($state->compliance) }}</td>
                                    @include('filament.partials.target-progress-cells', ['progress' => $state->progress])
                                </tr>
                            @empty
                                <tr><td colspan="18" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">No states visible.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($tab === 'asms')
            @php $asmRowsForTab = $this->asmRows(); @endphp

            @include('filament.partials.sales-command-filters', [
                'showRegion' => $this->scope()->isNational(),
                'showState' => true,
                'showAsm' => false,
                'showStatus' => false,
                'showReporting' => false,
                'showPerformance' => false,
                'showAssignment' => false,
                'showScopeType' => false,
                'showTargetStatus' => false,
                'showTargetPeriod' => false,
                'rowCount' => $asmRowsForTab->count(),
            ])

            <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">ASM Performance</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                        <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <tr>
                                <th rowspan="2" class="px-4 py-3">ASM</th>
                                <th rowspan="2" class="px-4 py-3">Reports To</th>
                                <th rowspan="2" class="px-4 py-3">States</th>
                                <th rowspan="2" class="px-4 py-3 text-right">CSRs</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Actual</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Target</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Attainment</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Records</th>
                                @include('filament.partials.target-progress-header')
                            </tr>
                            <tr>
                                @include('filament.partials.target-progress-subheader')
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($asmRowsForTab as $asm)
                                <tr
                                    wire:click="openEntityDetail('user', {{ $asm->id }})"
                                    class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50"
                                >
                                    <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $asm->name }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $asm->region }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $asm->states }}</td>
                                    <td class="px-4 py-3 text-right">{{ $asm->csrs }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($asm->actual) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $asm->target !== null ? $money($asm->target) : '-' }}</td>
                                    <td class="px-4 py-3 text-right">{{ $percent($asm->attainment) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $asm->records }}</td>
                                    @include('filament.partials.target-progress-cells', ['progress' => $asm->progress])
                                </tr>
                            @empty
                                <tr><td colspan="17" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">No ASMs visible.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if (in_array($tab, ['csrs', 'compliance'], true))
            @php $csrRowsForTab = $this->csrRows(); @endphp

            @include('filament.partials.sales-command-filters', [
                'showRegion' => $this->scope()->isNational(),
                'showState' => true,
                'showAsm' => true,
                'showStatus' => true,
                'showReporting' => true,
                'showPerformance' => true,
                'showAssignment' => false,
                'showScopeType' => false,
                'showTargetStatus' => false,
                'showTargetPeriod' => false,
                'rowCount' => $csrRowsForTab->count(),
            ])

            <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">{{ $tab === 'compliance' ? 'Reporting Compliance' : 'CSR Performance' }}</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                        <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <tr>
                                <th rowspan="2" class="px-4 py-3">CSR</th>
                                <th rowspan="2" class="px-4 py-3">Profile</th>
                                <th rowspan="2" class="px-4 py-3">ASM</th>
                                <th rowspan="2" class="px-4 py-3">State</th>
                                <th rowspan="2" class="px-4 py-3">Cities</th>
                                <th rowspan="2" class="px-4 py-3">Region</th>
                                <th rowspan="2" class="px-4 py-3">Status</th>
                                <th rowspan="2" class="px-4 py-3">Performance</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Records</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Reporting</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Weeks</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Actual</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Target</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Attainment</th>
                                @include('filament.partials.target-progress-header')
                            </tr>
                            <tr>
                                @include('filament.partials.target-progress-subheader')
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($csrRowsForTab as $csr)
                                <tr
                                    wire:click="openEntityDetail('user', {{ $csr->id }})"
                                    class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50"
                                >
                                    <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $csr->name }}</td>
                                    <td class="px-4 py-3">
                                        @if ($csr->profile_url)
                                            <a href="{{ $csr->profile_url }}" wire:click.stop class="text-primary-600 dark:text-primary-400 hover:underline">View</a>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $csr->asm }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $csr->state }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $csr->cities }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $csr->region }}</td>
                                    <td class="px-4 py-3">{{ $csr->status }}</td>
                                    <td class="px-4 py-3">
                                        @if ($csr->is_non_performing)
                                            <span class="rounded-full bg-danger-100 dark:bg-danger-500/10 px-2 py-1 text-xs font-semibold text-danger-700 dark:text-danger-400">Below Target</span>
                                        @elseif ($csr->progress['monthly']->target === null)
                                            <span class="rounded-full bg-gray-100 dark:bg-gray-800 px-2 py-1 text-xs font-semibold text-gray-600 dark:text-gray-300">No Target</span>
                                        @else
                                            <span class="rounded-full bg-success-100 dark:bg-success-500/10 px-2 py-1 text-xs font-semibold text-success-700 dark:text-success-400">On Track</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">{{ $csr->records }}</td>
                                    <td class="px-4 py-3 text-right"><span class="rounded-full px-2 py-1 text-xs font-semibold {{ $csr->reporting === 'Yes' ? 'bg-success-100 dark:bg-success-500/10 text-success-700 dark:text-success-400' : 'bg-warning-100 dark:bg-warning-500/10 text-warning-700 dark:text-warning-400' }}">{{ $csr->reporting }}</span></td>
                                    <td class="px-4 py-3 text-right">{{ $csr->weeks_reported }} / {{ $csr->weeks_expected }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($csr->actual) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $csr->target !== null ? $money($csr->target) : '-' }}</td>
                                    <td class="px-4 py-3 text-right">{{ $percent($csr->attainment) }}</td>
                                    @include('filament.partials.target-progress-cells', ['progress' => $csr->progress])
                                </tr>
                            @empty
                                <tr><td colspan="23" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">No CSRs visible.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($tab === 'merchandisers')
            @php $merchandiserRowsForTab = $this->merchandiserRows(); @endphp

            @include('filament.partials.sales-command-filters', [
                'showRegion' => $this->scope()->isNational(),
                'showState' => true,
                'showAsm' => false,
                'showStatus' => true,
                'showReporting' => false,
                'showPerformance' => true,
                'showAssignment' => true,
                'showScopeType' => false,
                'showTargetStatus' => false,
                'showTargetPeriod' => false,
                'rowCount' => $merchandiserRowsForTab->count(),
            ])

            <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">Merchandiser Performance</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                        <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <tr>
                                <th rowspan="2" class="px-4 py-3">Merchandiser</th>
                                <th rowspan="2" class="px-4 py-3">Profile</th>
                                <th rowspan="2" class="px-4 py-3">Phone</th>
                                <th rowspan="2" class="px-4 py-3">State</th>
                                <th rowspan="2" class="px-4 py-3">LGA</th>
                                <th rowspan="2" class="px-4 py-3">Cities</th>
                                <th rowspan="2" class="px-4 py-3">Assignment</th>
                                <th rowspan="2" class="px-4 py-3">Assigned To</th>
                                <th rowspan="2" class="px-4 py-3">Status</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Customers</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Sales</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Sales Value</th>
                                @include('filament.partials.target-progress-header')
                            </tr>
                            <tr>
                                @include('filament.partials.target-progress-subheader')
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($merchandiserRowsForTab as $merchandiser)
                                <tr
                                    wire:click="openEntityDetail('user', {{ $merchandiser->id }})"
                                    class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50"
                                >
                                    <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $merchandiser->name }}</td>
                                    <td class="px-4 py-3">
                                        @if ($merchandiser->profile_url)
                                            <a href="{{ $merchandiser->profile_url }}" wire:click.stop class="text-primary-600 dark:text-primary-400 hover:underline">View</a>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $merchandiser->phone }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $merchandiser->state }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $merchandiser->lga }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $merchandiser->cities }}</td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-full px-2 py-1 text-xs font-semibold {{ $merchandiser->assignment_type === 'Unassigned' ? 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300' : 'bg-primary-100 dark:bg-primary-500/10 text-primary-700 dark:text-primary-300' }}">{{ $merchandiser->assignment_type }}</span>
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $merchandiser->assigned_to }}</td>
                                    <td class="px-4 py-3">{{ $merchandiser->status }}</td>
                                    <td class="px-4 py-3 text-right">{{ number_format($merchandiser->customers) }}</td>
                                    <td class="px-4 py-3 text-right">{{ number_format($merchandiser->sales) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($merchandiser->sales_value) }}</td>
                                    @include('filament.partials.target-progress-cells', ['progress' => $merchandiser->progress])
                                </tr>
                            @empty
                                <tr><td colspan="21" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">No merchandisers visible.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($tab === 'stock')
            @php $stockRowsForTab = $this->stockRows(); @endphp

            @include('filament.partials.sales-command-filters', [
                'showRegion' => $this->scope()->isNational(),
                'showState' => true,
                'showAsm' => true,
                'showStatus' => true,
                'showReporting' => false,
                'showPerformance' => true,
                'showAssignment' => false,
                'showScopeType' => false,
                'showTargetStatus' => false,
                'showTargetPeriod' => false,
                'rowCount' => $stockRowsForTab->count(),
            ])

            <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">CSR Stock & Activity</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                        <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <tr>
                                <th rowspan="2" class="px-4 py-3">CSR</th>
                                <th rowspan="2" class="px-4 py-3">State</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Stock Units</th>
                                <th rowspan="2" class="px-4 py-3">Account Status</th>
                                <th rowspan="2" class="px-4 py-3">Performance</th>
                                @include('filament.partials.target-progress-header')
                            </tr>
                            <tr>
                                @include('filament.partials.target-progress-subheader')
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($stockRowsForTab as $stock)
                                <tr
                                    wire:click="openEntityDetail('user', {{ $stock->id }})"
                                    class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50"
                                >
                                    <td class="px-4 py-3 font-medium">{{ $stock->name }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $stock->state }}</td>
                                    <td class="px-4 py-3 text-right">{{ number_format($stock->stock_units) }}</td>
                                    <td class="px-4 py-3">{{ $stock->status }}</td>
                                    <td class="px-4 py-3">
                                        @if ($stock->is_non_performing)
                                            <span class="rounded-full bg-danger-100 dark:bg-danger-500/10 px-2 py-1 text-xs font-semibold text-danger-700 dark:text-danger-400">Below Target</span>
                                        @elseif ($stock->progress['monthly']->target === null)
                                            <span class="rounded-full bg-gray-100 dark:bg-gray-800 px-2 py-1 text-xs font-semibold text-gray-600 dark:text-gray-300">No Target</span>
                                        @else
                                            <span class="rounded-full bg-success-100 dark:bg-success-500/10 px-2 py-1 text-xs font-semibold text-success-700 dark:text-success-400">On Track</span>
                                        @endif
                                    </td>
                                    @include('filament.partials.target-progress-cells', ['progress' => $stock->progress])
                                </tr>
                            @empty
                                <tr><td colspan="14" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">No CSR stock data.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($tab === 'breakdown')
            @php
                $contexts = $this->breakdownContextOptions();
                $breakdown = $this->targetBreakdown();
                $contextEntity = $this->targetContextEntity();
            @endphp

            @include('filament.partials.sales-command-filters', [
                'showRegion' => $this->scope()->isNational(),
                'showState' => true,
                'showAsm' => false,
                'showStatus' => false,
                'showReporting' => false,
                'showPerformance' => false,
                'showAssignment' => false,
                'showScopeType' => true,
                'showTargetStatus' => false,
                'showTargetPeriod' => false,
                'rowCount' => null,
            ])

            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label for="target-context" class="text-sm font-semibold text-gray-700 dark:text-gray-300">Target Scope</label>

                    @if ($contextEntity)
                        <button
                            type="button"
                            wire:click="openEntityDetail('{{ $contextEntity['type'] }}', {{ $contextEntity['id'] }})"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-primary-600 px-3 py-1.5 text-xs font-semibold text-primary-600 hover:bg-primary-50 dark:border-primary-400 dark:text-primary-400 dark:hover:bg-primary-500/10"
                        >
                            View details
                        </button>
                    @endif
                </div>

                <select id="target-context" wire:model.live="targetContext" class="mt-2 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 md:w-1/2">
                    @foreach ($contexts as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Filters narrow the Target Scope list. Targets are prorated across the selected dashboard period; actuals are non-rejected sales records.</p>
            </div>

            @foreach (['daily' => 'Daily Breakdown', 'weekly' => 'Weekly Breakdown', 'monthly' => 'Monthly Breakdown'] as $periodKey => $periodLabel)
                <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                    <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">{{ $periodLabel }}</div>
                    <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                        <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <tr><th class="px-4 py-3">Period</th><th class="px-4 py-3 text-right">Target</th><th class="px-4 py-3 text-right">Actual</th><th class="px-4 py-3 text-right">Attainment</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($breakdown[$periodKey] as $row)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $row->label }}</td>
                                    <td class="px-4 py-3 text-right">{{ $row->target !== null ? $money($row->target) : '-' }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($row->actual) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $percent($row->attainment) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">No target breakdown for this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endforeach
        @endif

        @if ($tab === 'targets')
            @php
                $pendingTargets = $this->pendingTargets();
                $targetRowsForTab = $this->targetProgressRows();
            @endphp

            @include('filament.partials.sales-command-filters', [
                'showRegion' => $this->scope()->isNational(),
                'showState' => true,
                'showAsm' => false,
                'showStatus' => false,
                'showReporting' => false,
                'showPerformance' => false,
                'showAssignment' => false,
                'showScopeType' => true,
                'showTargetStatus' => true,
                'showTargetPeriod' => true,
                'rowCount' => $targetRowsForTab->count(),
            ])

            @if ($pendingTargets->isNotEmpty())
                <div class="overflow-hidden rounded-xl border border-warning-200 bg-warning-50 shadow-sm dark:border-warning-500/30 dark:bg-warning-500/10">
                    <div class="border-b border-warning-200 px-4 py-3 font-semibold text-warning-800 dark:border-warning-500/30 dark:text-warning-300">Pending Master Approval</div>
                    <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                        <thead class="bg-warning-100 dark:bg-warning-500/10 text-xs uppercase tracking-wide text-warning-700 dark:text-warning-400"><tr><th class="px-4 py-3">Scope</th><th class="px-4 py-3">Target</th><th class="px-4 py-3">Period</th><th class="px-4 py-3 text-right">Amount</th><th class="px-4 py-3">Created By</th><th class="px-4 py-3 text-right">Action</th></tr></thead>
                        <tbody class="divide-y divide-warning-100 dark:divide-warning-500/20">
                            @foreach ($pendingTargets as $target)
                                <tr>
                                    <td class="px-4 py-3">{{ $target->scope_type->getLabel() }}</td>
                                    <td class="px-4 py-3">{{ $target->user?->name ?? $target->state?->name ?? $target->salesRegion?->name ?? 'National' }}</td>
                                    <td class="px-4 py-3">{{ $target->period_start->format('d/m/Y') }} - {{ $target->period_end->format('d/m/Y') }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($target->target_amount) }}</td>
                                    <td class="px-4 py-3">{{ $target->creator?->name ?? '-' }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <button type="button" wire:click="approveTarget({{ $target->id }})" wire:confirm="Approve this target?" class="rounded-lg bg-success-600 px-3 py-1 text-xs font-semibold text-white">Approve</button>
                                        <button type="button" wire:click="rejectTarget({{ $target->id }})" wire:confirm="Reject this target?" class="rounded-lg bg-danger-600 px-3 py-1 text-xs font-semibold text-white">Reject</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm">
                <div class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-4 py-3 font-semibold">Targets</div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-gray-900 dark:text-gray-100">
                        <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            <tr>
                                <th rowspan="2" class="px-4 py-3">Scope</th>
                                <th rowspan="2" class="px-4 py-3">Target</th>
                                <th rowspan="2" class="px-4 py-3">Period</th>
                                <th rowspan="2" class="px-4 py-3 text-right">Amount</th>
                                <th rowspan="2" class="px-4 py-3">Status</th>
                                <th rowspan="2" class="px-4 py-3">Created By</th>
                                @include('filament.partials.target-progress-header')
                            </tr>
                            <tr>
                                @include('filament.partials.target-progress-subheader')
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($targetRowsForTab as $row)
                                @php
                                    $target = $row->target;
                                    $targetEntity = $this->targetEntity($target);
                                @endphp
                                <tr @if ($targetEntity) wire:click="openEntityDetail('{{ $targetEntity['type'] }}', {{ $targetEntity['id'] }})" class="cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800/50" @endif>
                                    <td class="px-4 py-3">{{ $target->scope_type->getLabel() }}</td>
                                    <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $target->user?->name ?? $target->state?->name ?? $target->salesRegion?->name ?? 'National' }}</td>
                                    <td class="px-4 py-3">{{ $target->period_start->format('d/m/Y') }} - {{ $target->period_end->format('d/m/Y') }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($target->target_amount) }}</td>
                                    <td class="px-4 py-3">
                                        @php
                                            $statusClasses = match ($target->status->value) {
                                                'active' => 'bg-success-100 dark:bg-success-500/10 text-success-700 dark:text-success-400',
                                                'pending_approval' => 'bg-warning-100 dark:bg-warning-500/10 text-warning-700 dark:text-warning-400',
                                                'rejected' => 'bg-danger-100 dark:bg-danger-500/10 text-danger-700 dark:text-danger-400',
                                                default => 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300',
                                            };
                                        @endphp
                                        <span class="rounded-full px-2 py-1 text-xs font-semibold {{ $statusClasses }}">{{ $target->status->getLabel() }}</span>
                                    </td>
                                    <td class="px-4 py-3">{{ $target->creator?->name ?? '-' }}</td>
                                    @include('filament.partials.target-progress-cells', ['progress' => $row->progress])
                                </tr>
                            @empty
                                <tr><td colspan="15" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">No targets have been set for this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @include('filament.partials.sales-command-entity-detail-modal')
    </div>
</x-filament-panels::page>
