@php
    $selectClasses = 'w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100';
    $labelClasses = 'mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400';
@endphp

<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @if ($showRegion)
            <label>
                <span class="{{ $labelClasses }}">Region</span>
                <select wire:model.live="filterRegionId" class="{{ $selectClasses }}">
                    <option value="">All regions</option>
                    @foreach ($this->filterRegionOptions() as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        @if ($showState)
            <label>
                <span class="{{ $labelClasses }}">State</span>
                <select wire:model.live="filterStateId" class="{{ $selectClasses }}">
                    <option value="">All states</option>
                    @foreach ($this->filterStateOptions() as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        @if ($showAsm)
            <label>
                <span class="{{ $labelClasses }}">ASM</span>
                <select wire:model.live="filterAsmId" class="{{ $selectClasses }}">
                    <option value="">All ASMs</option>
                    @foreach ($this->filterAsmOptions() as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        @if ($showStatus)
            <label>
                <span class="{{ $labelClasses }}">Status</span>
                <select wire:model.live="filterStatus" class="{{ $selectClasses }}">
                    <option value="">All statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">{{ $tab === 'merchandisers' ? 'Suspended' : 'Inactive' }}</option>
                </select>
            </label>
        @endif

        @if ($showReporting)
            <label>
                <span class="{{ $labelClasses }}">Reporting</span>
                <select wire:model.live="filterReporting" class="{{ $selectClasses }}">
                    <option value="">All reporting</option>
                    <option value="yes">Yes</option>
                    <option value="no">No</option>
                </select>
            </label>
        @endif

        @if ($showPerformance)
            <label>
                <span class="{{ $labelClasses }}">Performance</span>
                <select wire:model.live="filterPerformance" class="{{ $selectClasses }}">
                    <option value="">All performance</option>
                    <option value="on_track">On Track</option>
                    <option value="below_target">Below Target</option>
                    <option value="no_target">No Target</option>
                </select>
            </label>
        @endif

        @if ($showAssignment)
            <label>
                <span class="{{ $labelClasses }}">Assignment</span>
                <select wire:model.live="filterAssignment" class="{{ $selectClasses }}">
                    <option value="">All assignments</option>
                    <option value="distributor">Distributor</option>
                    <option value="team_lead">Team Lead</option>
                    <option value="unassigned">Unassigned</option>
                </select>
            </label>
        @endif

        @if ($showScopeType)
            <label>
                <span class="{{ $labelClasses }}">Scope Type</span>
                <select wire:model.live="filterScopeType" class="{{ $selectClasses }}">
                    <option value="">All scopes</option>
                    @foreach ($this->targetScopeFilterOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        @if ($showTargetStatus)
            <label>
                <span class="{{ $labelClasses }}">Target Status</span>
                <select wire:model.live="filterTargetStatus" class="{{ $selectClasses }}">
                    <option value="">All statuses</option>
                    @foreach ($this->targetStatusFilterOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        @if ($showTargetPeriod)
            <label>
                <span class="{{ $labelClasses }}">Period Type</span>
                <select wire:model.live="filterTargetPeriod" class="{{ $selectClasses }}">
                    <option value="">All periods</option>
                    @foreach ($this->targetPeriodFilterOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        <label class="{{ $showRegion || $showState ? 'xl:col-span-2' : '' }}">
            <span class="{{ $labelClasses }}">Search</span>
            <input
                type="search"
                wire:model.live.debounce.500ms="filterSearch"
                placeholder="{{ $showScopeType ? 'Search target or person...' : 'Search name...' }}"
                class="{{ $selectClasses }}"
            />
        </label>
    </div>

    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 pt-3 dark:border-gray-700">
        <div class="text-xs text-gray-500 dark:text-gray-400">
            @if ($rowCount !== null)
                {{ number_format($rowCount) }} {{ $rowCount === 1 ? 'row' : 'rows' }}
            @endif

            @if ($this->filtersActive())
                <span class="ml-1 font-semibold text-primary-600 dark:text-primary-400">Filters applied</span>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($this->filtersActive())
                <button
                    type="button"
                    wire:click="resetFilters"
                    class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                >
                    Clear filters
                </button>
            @endif

            <button
                type="button"
                wire:click="exportCurrentView('csv')"
                wire:loading.attr="disabled"
                wire:target="exportCurrentView"
                class="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3 py-2 text-xs font-semibold text-white hover:bg-primary-500 disabled:opacity-50"
            >
                <x-heroicon-o-arrow-down-tray class="h-4 w-4" />
                Export CSV
            </button>

            <button
                type="button"
                wire:click="exportCurrentView('xlsx')"
                wire:loading.attr="disabled"
                wire:target="exportCurrentView"
                class="inline-flex items-center gap-1.5 rounded-lg border border-primary-600 px-3 py-2 text-xs font-semibold text-primary-600 hover:bg-primary-50 disabled:opacity-50 dark:border-primary-400 dark:text-primary-400 dark:hover:bg-primary-500/10"
            >
                <x-heroicon-o-table-cells class="h-4 w-4" />
                Export Excel
            </button>
        </div>
    </div>
</div>
