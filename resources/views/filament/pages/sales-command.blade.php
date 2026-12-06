<x-filament-panels::page>
    <?php
        $summary = $this->summary();
        $tabs = $this->tabs();
        $money = fn ($value): string => '₦'.number_format((float) $value, 2);
        $percent = fn ($value): string => $value === null ? '-' : number_format((float) $value, 1).'%';
    ?>

    <div class="space-y-6">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Booked Sales</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $money($summary['booked_sales']) }}</p>
                <p class="text-xs text-gray-500">Non-rejected sales records</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Collected Revenue</p>
                <p class="mt-1 text-2xl font-bold text-success-600">{{ $money($summary['collected_revenue']) }}</p>
                <p class="text-xs text-gray-500">Cash + collected credit</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Sales Records</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($summary['sales_records']) }}</p>
                <p class="text-xs text-gray-500">{{ number_format($summary['pending_sales']) }} pending approval</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Active CSRs</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($summary['active_csrs']) }}</p>
                <p class="text-xs text-gray-500">{{ number_format($summary['reporting_csrs']) }} reported this period</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Active Merchandisers</p>
                <p class="mt-1 text-2xl font-bold text-warning-600">{{ number_format($summary['active_merchandisers']) }}</p>
                <p class="text-xs text-gray-500">Registered merchandisers in scope</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Weekly Reporting Compliance</p>
                <p class="mt-1 text-2xl font-bold {{ $summary['compliance'] >= 80 ? 'text-success-600' : 'text-warning-600' }}">{{ $percent($summary['compliance']) }}</p>
                <p class="text-xs text-gray-500">CSR-weeks with at least one sale</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Active ASMs</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($summary['active_asms']) }}</p>
                <p class="text-xs text-gray-500">Area Sales Managers</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Current Target</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ $summary['target'] !== null ? $money($summary['target']) : '-' }}</p>
                <p class="text-xs text-gray-500">Attainment {{ $percent($summary['attainment']) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">CSR Stock on Hand</p>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ number_format($summary['stock_units']) }}</p>
                <p class="text-xs text-gray-500">Units across visible CSRs</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Pending Target Approvals</p>
                <p class="mt-1 text-2xl font-bold text-warning-600">{{ number_format($summary['pending_targets']) }}</p>
                <p class="text-xs text-gray-500">Awaiting master approval</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">Pending Sales Approvals</p>
                <p class="mt-1 text-2xl font-bold text-warning-600">{{ number_format($summary['pending_sales']) }}</p>
                <p class="text-xs text-gray-500">Pending or receipt uploaded</p>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach ($tabs as $key => $label)
                <button
                    type="button"
                    wire:click="setTab('{{ $key }}')"
                    class="rounded-lg px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @if ($tab === 'overview')
            @php
                $regions = $this->regionRows();
                $states = $this->stateRows()->sortByDesc('actual')->take(5);
                $csrs = $this->csrRows()->sortByDesc('actual')->take(5);
            @endphp

            <div class="grid gap-6 xl:grid-cols-2">
                @if ($this->scope()->isNational() || auth()->user()->isRegionalManager())
                    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Regional Comparison</div>
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                                <tr><th class="px-4 py-3">Region</th><th class="px-4 py-3 text-right">Actual</th><th class="px-4 py-3 text-right">Target</th><th class="px-4 py-3 text-right">Attainment</th><th class="px-4 py-3 text-right">CSRs</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($regions as $region)
                                    <tr>
                                        <td class="px-4 py-3 font-medium text-gray-900">{{ $region->name }}</td>
                                        <td class="px-4 py-3 text-right">{{ $money($region->actual) }}</td>
                                        <td class="px-4 py-3 text-right">{{ $region->target !== null ? $money($region->target) : '-' }}</td>
                                        <td class="px-4 py-3 text-right">{{ $percent($region->attainment) }}</td>
                                        <td class="px-4 py-3 text-right">{{ $region->csrs }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500">No regions visible.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Sales Trend (6 Months)</div>
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Month</th><th class="px-4 py-3 text-right">Booked Sales</th><th class="px-4 py-3">Bar</th></tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @php $maxTrend = max(1, (float) $this->trendRows()->max('value')); @endphp
                            @foreach ($this->trendRows() as $trend)
                                <tr>
                                    <td class="px-4 py-3 text-gray-700">{{ $trend->month }}</td>
                                    <td class="px-4 py-3 text-right">{{ $money($trend->value) }}</td>
                                    <td class="px-4 py-3">
                                        <div class="h-2 rounded-full bg-gray-100">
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
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Top States</div>
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">State</th><th class="px-4 py-3">Region</th><th class="px-4 py-3 text-right">Actual</th><th class="px-4 py-3 text-right">CSRs</th></tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($states as $state)
                                <tr><td class="px-4 py-3 font-medium">{{ $state->name }}</td><td class="px-4 py-3 text-gray-600">{{ $state->region }}</td><td class="px-4 py-3 text-right">{{ $money($state->actual) }}</td><td class="px-4 py-3 text-right">{{ $state->csrs }}</td></tr>
                            @empty
                                <tr><td colspan="4" class="px-4 py-10 text-center text-gray-500">No state sales in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Top CSRs</div>
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">CSR</th><th class="px-4 py-3">State</th><th class="px-4 py-3 text-right">Actual</th><th class="px-4 py-3 text-right">Records</th></tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($csrs as $csr)
                                <tr><td class="px-4 py-3 font-medium">{{ $csr->name }}</td><td class="px-4 py-3 text-gray-600">{{ $csr->state }}</td><td class="px-4 py-3 text-right">{{ $money($csr->actual) }}</td><td class="px-4 py-3 text-right">{{ $csr->records }}</td></tr>
                            @empty
                                <tr><td colspan="4" class="px-4 py-10 text-center text-gray-500">No CSR sales in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($tab === 'regions')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Sales Performance by Region</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr><th class="px-4 py-3">Region</th><th class="px-4 py-3 text-right">Actual</th><th class="px-4 py-3 text-right">Target</th><th class="px-4 py-3 text-right">Attainment</th><th class="px-4 py-3 text-right">Active CSRs</th><th class="px-4 py-3 text-right">Reporting</th><th class="px-4 py-3 text-right">ASMs</th><th class="px-4 py-3 text-right">Compliance</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->regionRows() as $region)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $region->name }}</td>
                                <td class="px-4 py-3 text-right">{{ $money($region->actual) }}</td>
                                <td class="px-4 py-3 text-right">{{ $region->target !== null ? $money($region->target) : '-' }}</td>
                                <td class="px-4 py-3 text-right">{{ $percent($region->attainment) }}</td>
                                <td class="px-4 py-3 text-right">{{ $region->csrs }}</td>
                                <td class="px-4 py-3 text-right">{{ $region->reporting_csrs }}</td>
                                <td class="px-4 py-3 text-right">{{ $region->asms }}</td>
                                <td class="px-4 py-3 text-right">{{ $percent($region->compliance) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'states')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">State Performance</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr><th class="px-4 py-3">State</th><th class="px-4 py-3">Region</th><th class="px-4 py-3 text-right">Actual</th><th class="px-4 py-3 text-right">Target</th><th class="px-4 py-3 text-right">Attainment</th><th class="px-4 py-3 text-right">CSRs</th><th class="px-4 py-3 text-right">Reporting</th><th class="px-4 py-3 text-right">ASMs</th><th class="px-4 py-3 text-right">Compliance</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($this->stateRows() as $state)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $state->name }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $state->region }}</td>
                                <td class="px-4 py-3 text-right">{{ $money($state->actual) }}</td>
                                <td class="px-4 py-3 text-right">{{ $state->target !== null ? $money($state->target) : '-' }}</td>
                                <td class="px-4 py-3 text-right">{{ $percent($state->attainment) }}</td>
                                <td class="px-4 py-3 text-right">{{ $state->csrs }}</td>
                                <td class="px-4 py-3 text-right">{{ $state->reporting_csrs }}</td>
                                <td class="px-4 py-3 text-right">{{ $state->asms }}</td>
                                <td class="px-4 py-3 text-right">{{ $percent($state->compliance) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-4 py-10 text-center text-gray-500">No states visible.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'asms')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">ASM Performance</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr><th class="px-4 py-3">ASM</th><th class="px-4 py-3">Reports To</th><th class="px-4 py-3">States</th><th class="px-4 py-3 text-right">CSRs</th><th class="px-4 py-3 text-right">Actual</th><th class="px-4 py-3 text-right">Target</th><th class="px-4 py-3 text-right">Attainment</th><th class="px-4 py-3 text-right">Records</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($this->asmRows() as $asm)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $asm->name }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $asm->region }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $asm->states }}</td>
                                <td class="px-4 py-3 text-right">{{ $asm->csrs }}</td>
                                <td class="px-4 py-3 text-right">{{ $money($asm->actual) }}</td>
                                <td class="px-4 py-3 text-right">{{ $asm->target !== null ? $money($asm->target) : '-' }}</td>
                                <td class="px-4 py-3 text-right">{{ $percent($asm->attainment) }}</td>
                                <td class="px-4 py-3 text-right">{{ $asm->records }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-10 text-center text-gray-500">No ASMs visible.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        @if (in_array($tab, ['csrs', 'compliance'], true))
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">{{ $tab === 'compliance' ? 'Reporting Compliance' : 'CSR Performance' }}</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr><th class="px-4 py-3">CSR</th><th class="px-4 py-3">Profile</th><th class="px-4 py-3">ASM</th><th class="px-4 py-3">State</th><th class="px-4 py-3">Cities</th><th class="px-4 py-3">Region</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Records</th><th class="px-4 py-3 text-right">Reporting</th><th class="px-4 py-3 text-right">Weeks</th><th class="px-4 py-3 text-right">Actual</th><th class="px-4 py-3 text-right">Target</th><th class="px-4 py-3 text-right">Attainment</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($this->csrRows() as $csr)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $csr->name }}</td>
                                <td class="px-4 py-3">
                                    @if ($csr->profile_url)
                                        <a href="{{ $csr->profile_url }}" class="text-primary-600 hover:underline">View</a>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-gray-600">{{ $csr->asm }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $csr->state }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $csr->cities }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $csr->region }}</td>
                                <td class="px-4 py-3">{{ $csr->status }}</td>
                                <td class="px-4 py-3 text-right">{{ $csr->records }}</td>
                                <td class="px-4 py-3 text-right"><span class="rounded-full px-2 py-1 text-xs font-semibold {{ $csr->reporting === 'Yes' ? 'bg-success-100 text-success-700' : 'bg-warning-100 text-warning-700' }}">{{ $csr->reporting }}</span></td>
                                <td class="px-4 py-3 text-right">{{ $csr->weeks_reported }} / {{ $csr->weeks_expected }}</td>
                                <td class="px-4 py-3 text-right">{{ $money($csr->actual) }}</td>
                                <td class="px-4 py-3 text-right">{{ $csr->target !== null ? $money($csr->target) : '-' }}</td>
                                <td class="px-4 py-3 text-right">{{ $percent($csr->attainment) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="13" class="px-4 py-10 text-center text-gray-500">No CSRs visible.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'merchandisers')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Merchandiser Performance</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr><th class="px-4 py-3">Merchandiser</th><th class="px-4 py-3">Profile</th><th class="px-4 py-3">Phone</th><th class="px-4 py-3">State</th><th class="px-4 py-3">LGA</th><th class="px-4 py-3">Cities</th><th class="px-4 py-3">Assignment</th><th class="px-4 py-3">Assigned To</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Customers</th><th class="px-4 py-3 text-right">Sales</th><th class="px-4 py-3 text-right">Sales Value</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($this->merchandiserRows() as $merchandiser)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $merchandiser->name }}</td>
                                <td class="px-4 py-3">
                                    @if ($merchandiser->profile_url)
                                        <a href="{{ $merchandiser->profile_url }}" class="text-primary-600 hover:underline">View</a>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-gray-600">{{ $merchandiser->phone }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $merchandiser->state }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $merchandiser->lga }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $merchandiser->cities }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full px-2 py-1 text-xs font-semibold {{ $merchandiser->assignment_type === 'Unassigned' ? 'bg-gray-100 text-gray-700' : 'bg-primary-100 text-primary-700' }}">{{ $merchandiser->assignment_type }}</span>
                                </td>
                                <td class="px-4 py-3 text-gray-600">{{ $merchandiser->assigned_to }}</td>
                                <td class="px-4 py-3">{{ $merchandiser->status }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format($merchandiser->customers) }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format($merchandiser->sales) }}</td>
                                <td class="px-4 py-3 text-right">{{ $money($merchandiser->sales_value) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="12" class="px-4 py-10 text-center text-gray-500">No merchandisers visible.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'stock')
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">CSR Stock & Activity</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">CSR</th><th class="px-4 py-3">State</th><th class="px-4 py-3 text-right">Stock Units</th><th class="px-4 py-3">Account Status</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($this->stockRows() as $stock)
                            <tr><td class="px-4 py-3 font-medium">{{ $stock->name }}</td><td class="px-4 py-3 text-gray-600">{{ $stock->state }}</td><td class="px-4 py-3 text-right">{{ number_format($stock->stock_units) }}</td><td class="px-4 py-3">{{ $stock->status }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-10 text-center text-gray-500">No CSR stock data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        @if ($tab === 'targets')
            @php $pendingTargets = $this->pendingTargets(); @endphp

            @if ($pendingTargets->isNotEmpty())
                <div class="overflow-hidden rounded-xl border border-warning-200 bg-warning-50 shadow-sm">
                    <div class="border-b border-warning-200 px-4 py-3 font-semibold text-warning-800">Pending Master Approval</div>
                    <table class="w-full text-left text-sm">
                        <thead class="bg-warning-100 text-xs uppercase tracking-wide text-warning-700"><tr><th class="px-4 py-3">Scope</th><th class="px-4 py-3">Target</th><th class="px-4 py-3">Period</th><th class="px-4 py-3 text-right">Amount</th><th class="px-4 py-3">Created By</th><th class="px-4 py-3 text-right">Action</th></tr></thead>
                        <tbody class="divide-y divide-warning-100">
                            @foreach ($pendingTargets as $target)
                                <tr>
                                    <td class="px-4 py-3">{{ $target->scope_type->getLabel() }}</td>
                                    <td class="px-4 py-3">{{ $target->salesRegion?->name ?? $target->state?->name ?? $target->user?->name ?? 'National' }}</td>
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

            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 bg-gray-50 px-4 py-3 font-semibold">Targets</div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Scope</th><th class="px-4 py-3">Target</th><th class="px-4 py-3">Period</th><th class="px-4 py-3 text-right">Amount</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Created By</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($this->targetRows() as $target)
                            <tr>
                                <td class="px-4 py-3">{{ $target->scope_type->getLabel() }}</td>
                                <td class="px-4 py-3">{{ $target->salesRegion?->name ?? $target->state?->name ?? $target->user?->name ?? 'National' }}</td>
                                <td class="px-4 py-3">{{ $target->period_start->format('d/m/Y') }} - {{ $target->period_end->format('d/m/Y') }}</td>
                                <td class="px-4 py-3 text-right">{{ $money($target->target_amount) }}</td>
                                <td class="px-4 py-3">
                                    @php
                                        $statusClasses = match ($target->status->value) {
                                            'active' => 'bg-success-100 text-success-700',
                                            'pending_approval' => 'bg-warning-100 text-warning-700',
                                            'rejected' => 'bg-danger-100 text-danger-700',
                                            default => 'bg-gray-100 text-gray-700',
                                        };
                                    @endphp
                                    <span class="rounded-full px-2 py-1 text-xs font-semibold {{ $statusClasses }}">{{ $target->status->getLabel() }}</span>
                                </td>
                                <td class="px-4 py-3">{{ $target->creator?->name ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No targets have been set for this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
