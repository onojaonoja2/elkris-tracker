<?php

namespace App\Filament\Pages;

use App\Enums\SalesTargetPeriod;
use App\Enums\SalesTargetScope;
use App\Enums\SalesTargetStatus;
use App\Enums\UserRole;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Pages\Concerns\HasDashboardDateFilter;
use App\Filament\Resources\Users\UserResource;
use App\Models\AgentStock;
use App\Models\Customer;
use App\Models\SalesRecord;
use App\Models\SalesRegion;
use App\Models\SalesTarget;
use App\Models\State;
use App\Models\User;
use App\Services\SalesCommandEntityDetailService;
use App\Services\SalesCommandExportService;
use App\Services\SalesComplianceService;
use App\Services\SalesTargetBreakdownService;
use App\Services\SalesTargetProgressService;
use App\Services\SalesTargetService;
use App\Support\DashboardDateScope;
use App\Support\SalesScope;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesCommand extends Page
{
    use HasDashboardDateFilter;
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/sales-command';

    protected static ?string $slug = 'sales-command';

    protected static ?string $title = 'Sales Command';

    protected static ?string $navigationLabel = 'Sales Command';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = -1;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
        'supervisor',
        'regional_manager',
        'area_sales_manager',
        'hr',
    ];

    protected string $view = 'filament.pages.sales-command';

    public string $tab = 'overview';

    public string $targetContext = 'self';

    public ?int $filterRegionId = null;

    public ?int $filterStateId = null;

    public ?int $filterAsmId = null;

    public string $filterSearch = '';

    public ?string $filterStatus = null;

    public ?string $filterReporting = null;

    public ?string $filterPerformance = null;

    public ?string $filterAssignment = null;

    public ?string $filterScopeType = null;

    public ?string $filterTargetStatus = null;

    public ?string $filterTargetPeriod = null;

    public ?string $detailType = null;

    public ?int $detailId = null;

    private ?SalesScope $salesScope = null;

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole(UserRole::salesCommandViewers());
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        if (! static::canAccess()) {
            $this->redirect(Dashboard::getUrl());

            return;
        }

        if (! session()->has('dashboard_date_from')) {
            session()->put('dashboard_date_from', now()->startOfMonth()->toDateString());
            session()->put('dashboard_date_to', now()->toDateString());
        }

        if (! array_key_exists($this->tab, $this->tabs())) {
            $this->tab = array_key_first($this->tabs());
        }
    }

    /**
     * @return array<string, string>
     */
    public function tabs(): array
    {
        $user = auth()->user();
        $scope = $this->scope();

        if ($scope->isNational()) {
            return [
                'overview' => 'National Overview',
                'regions' => 'Sales Performance by Region',
                'states' => 'State Performance',
                'asms' => 'ASM Performance',
                'csrs' => 'CSR Performance',
                'merchandisers' => 'Merchandiser Performance',
                'compliance' => 'Reporting Compliance',
                'stock' => 'Stock & Activity',
                'breakdown' => 'Target Breakdown',
                'targets' => 'Targets',
            ];
        }

        if ($user->isRegionalManager()) {
            return [
                'overview' => 'Regional Overview',
                'states' => 'States',
                'asms' => 'ASMs',
                'csrs' => 'CSRs',
                'merchandisers' => 'Merchandisers',
                'compliance' => 'Compliance',
                'breakdown' => 'Target Breakdown',
                'targets' => 'Targets',
            ];
        }

        if ($user->isAreaSalesManager()) {
            return [
                'overview' => 'Area Overview',
                'csrs' => 'My CSRs',
                'merchandisers' => 'My Merchandisers',
                'compliance' => 'Compliance',
                'breakdown' => 'Target Breakdown',
                'targets' => 'Targets',
            ];
        }

        return [
            'overview' => 'State Overview',
            'csrs' => 'CSRs',
            'merchandisers' => 'Merchandisers',
            'compliance' => 'Compliance',
            'breakdown' => 'Target Breakdown',
            'targets' => 'Targets',
        ];
    }

    public function setTab(string $tab): void
    {
        if (array_key_exists($tab, $this->tabs())) {
            $this->tab = $tab;

            if ($tab === 'breakdown') {
                $this->ensureTargetContextIsValid();
            }
        }
    }

    public function filtersApply(): bool
    {
        return in_array($this->tab, [
            'asms',
            'csrs',
            'merchandisers',
            'compliance',
            'stock',
            'targets',
            'breakdown',
        ], true);
    }

    public function filtersActive(): bool
    {
        return filled($this->filterRegionId)
            || filled($this->filterStateId)
            || filled($this->filterAsmId)
            || filled($this->filterSearch)
            || filled($this->filterStatus)
            || filled($this->filterReporting)
            || filled($this->filterPerformance)
            || filled($this->filterAssignment)
            || filled($this->filterScopeType)
            || filled($this->filterTargetStatus)
            || filled($this->filterTargetPeriod);
    }

    public function resetFilters(): void
    {
        $this->filterRegionId = null;
        $this->filterStateId = null;
        $this->filterAsmId = null;
        $this->filterSearch = '';
        $this->filterStatus = null;
        $this->filterReporting = null;
        $this->filterPerformance = null;
        $this->filterAssignment = null;
        $this->filterScopeType = null;
        $this->filterTargetStatus = null;
        $this->filterTargetPeriod = null;

        if ($this->tab === 'breakdown') {
            $this->targetContext = 'self';
        }
    }

    public function updatedFilterRegionId(): void
    {
        $this->filterStateId = null;
        $this->filterAsmId = null;
        $this->normalizeFilters();
        $this->ensureTargetContextIsValid();
    }

    public function updatedFilterStateId(): void
    {
        $this->filterAsmId = null;
        $this->normalizeFilters();
        $this->ensureTargetContextIsValid();
    }

    public function updatedFilterAsmId(): void
    {
        $this->normalizeFilters();
    }

    public function updatedFilterSearch(): void
    {
        $this->ensureTargetContextIsValid();
    }

    public function updatedFilterScopeType(): void
    {
        $this->ensureTargetContextIsValid();
    }

    /**
     * @return array<int, string>
     */
    public function filterRegionOptions(): array
    {
        if (! $this->scope()->isNational()) {
            return [];
        }

        return SalesRegion::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    public function filterStateOptions(): array
    {
        return $this->scope()
            ->applyToStates(State::query())
            ->when($this->filterRegionId, fn (Builder $query, int $regionId): Builder => $query
                ->where('sales_region_id', $regionId))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function filterAsmOptions(): array
    {
        return $this->asmQuery()
            ->when($this->filterStateId, fn (Builder $query, int $stateId): Builder => $query
                ->whereHas('assignedStates', fn (Builder $query): Builder => $query->where('state_id', $stateId)))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function targetScopeFilterOptions(): array
    {
        return collect(SalesTargetScope::cases())
            ->mapWithKeys(fn (SalesTargetScope $scope): array => [$scope->value => $scope->getLabel()])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function targetStatusFilterOptions(): array
    {
        return collect(SalesTargetStatus::cases())
            ->mapWithKeys(fn (SalesTargetStatus $status): array => [$status->value => $status->getLabel()])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function targetPeriodFilterOptions(): array
    {
        return collect(SalesTargetPeriod::cases())
            ->mapWithKeys(fn (SalesTargetPeriod $period): array => [$period->value => $period->getLabel()])
            ->all();
    }

    private function normalizeFilters(): void
    {
        if (! $this->scope()->isNational()) {
            $this->filterRegionId = null;
        }

        if ($this->filterRegionId !== null && ! array_key_exists($this->filterRegionId, $this->filterRegionOptions())) {
            $this->filterRegionId = null;
        }

        if ($this->filterStateId !== null && ! array_key_exists($this->filterStateId, $this->filterStateOptions())) {
            $this->filterStateId = null;
        }

        if ($this->filterAsmId !== null && ! array_key_exists($this->filterAsmId, $this->filterAsmOptions())) {
            $this->filterAsmId = null;
        }
    }

    private function ensureTargetContextIsValid(): void
    {
        if ($this->tab !== 'breakdown') {
            return;
        }

        if (! array_key_exists($this->targetContext, $this->breakdownContextOptions())) {
            $this->targetContext = 'self';
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        [$from, $to] = $this->period();
        $scope = $this->scope();
        $bookedQuery = $this->salesQuery();

        $booked = (float) (clone $bookedQuery)->sum('total_value');
        $records = (clone $bookedQuery)->count();
        $collected = SalesRecord::revenue($scope->csrIds() ?: [-1], $from, $to);
        $weekly = $this->weeklyCompliance($scope->csrIds(), $from, $to);
        $activeCsrs = User::query()
            ->where('role', UserRole::CommunitySalesRepresentative->value)
            ->whereIn('id', $scope->csrIds())
            ->active()
            ->count();
        $reportingCsrs = $weekly['reported_csrs'];
        $activeMerchandisers = User::query()
            ->where('role', UserRole::Merchandiser->value)
            ->whereIn('id', $scope->merchandiserIds())
            ->active()
            ->count();
        $activeAsms = $this->asmQuery()->active()->count();
        $target = $this->contextTarget();
        $attainment = $target && (float) $target->target_amount > 0
            ? round($booked / (float) $target->target_amount * 100, 1)
            : null;
        $currentSalesQuery = $this->scope()
            ->applyToSalesRecords(SalesRecord::query())
            ->where('status', '!=', 'rejected');

        return [
            'booked_sales' => $booked,
            'collected_revenue' => $collected,
            'sales_records' => $records,
            'active_csrs' => $activeCsrs,
            'reporting_csrs' => $reportingCsrs,
            'active_merchandisers' => $activeMerchandisers,
            'active_asms' => $activeAsms,
            'target' => $target ? (float) $target->target_amount : null,
            'attainment' => $attainment,
            'target_breakdown_summary' => SalesTargetBreakdownService::summary($target, $currentSalesQuery),
            'stock_units' => (int) AgentStock::query()->whereIn('user_id', $scope->csrIds())->sum('quantity'),
            'pending_targets' => $this->targetRows(false)->where('status', SalesTargetStatus::PendingApproval)->count(),
            'pending_sales' => (clone $bookedQuery)->whereIn('status', ['pending', 'receipt_uploaded'])->count(),
            'compliance' => $weekly['percentage'],
        ];
    }

    /**
     * @return Collection<int, object>
     */
    public function regionRows(): Collection
    {
        [$from, $to] = $this->period();
        $scope = $this->scope();

        $regions = SalesRegion::query()
            ->when(! $scope->isNational() && $scope->salesRegionId(), fn (Builder $query) => $query->whereKey($scope->salesRegionId()))
            ->orderBy('name')
            ->get();

        $regionIds = $regions->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $targets = SalesTargetProgressService::currentMonthTargets(SalesTargetScope::Region->value, 'sales_region_id', $regionIds);
        $progressActuals = SalesTargetProgressService::actualsByDimension('sales_region_id', $regionIds);

        return $regions->map(function (SalesRegion $region) use ($from, $to, $targets, $progressActuals): object {
            $base = $this->salesQuery()->where('sales_region_id', $region->id);
            $records = (clone $base)->count();
            $actual = (float) (clone $base)->sum('total_value');
            $csrs = User::query()
                ->where('role', UserRole::CommunitySalesRepresentative->value)
                ->active()
                ->whereHas('state', fn (Builder $query) => $query->where('sales_region_id', $region->id))
                ->count();
            $csrIds = User::query()
                ->where('role', UserRole::CommunitySalesRepresentative->value)
                ->whereHas('state', fn (Builder $query) => $query->where('sales_region_id', $region->id))
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();
            $weekly = $this->weeklyCompliance($csrIds, $from, $to);
            $asms = $this->asmQuery()
                ->whereHas('assignedStates', fn (Builder $query) => $query->where('sales_region_id', $region->id))
                ->count();
            $target = SalesTargetService::activeFor(SalesTargetScope::Region, $region->id, null, null, $from, $to);

            return (object) [
                'id' => $region->id,
                'name' => $region->name,
                'records' => $records,
                'actual' => $actual,
                'target' => $target ? (float) $target->target_amount : null,
                'attainment' => $target && (float) $target->target_amount > 0
                    ? round($actual / (float) $target->target_amount * 100, 1)
                    : null,
                'progress' => SalesTargetProgressService::progress($targets->get($region->id), [
                    'daily' => (float) ($progressActuals['daily'][$region->id] ?? 0),
                    'weekly' => (float) ($progressActuals['weekly'][$region->id] ?? 0),
                    'monthly' => (float) ($progressActuals['monthly'][$region->id] ?? 0),
                ]),
                'csrs' => $csrs,
                'reporting_csrs' => $weekly['reported_csrs'],
                'asms' => $asms,
                'compliance' => $weekly['percentage'],
            ];
        });
    }

    /**
     * @return Collection<int, object>
     */
    public function stateRows(): Collection
    {
        [$from, $to] = $this->period();
        $scope = $this->scope();

        $states = $scope->applyToStates(State::query())
            ->with('salesRegion')
            ->orderBy('name')
            ->get();

        $stateIds = $states->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $targets = SalesTargetProgressService::currentMonthTargets(SalesTargetScope::State->value, 'state_id', $stateIds);
        $progressActuals = SalesTargetProgressService::actualsByDimension('state_id', $stateIds);

        return $states->map(function (State $state) use ($from, $to, $targets, $progressActuals): object {
            $base = $this->salesQuery()->where('state_id', $state->id);
            $records = (clone $base)->count();
            $actual = (float) (clone $base)->sum('total_value');
            $csrs = User::query()
                ->where('role', UserRole::CommunitySalesRepresentative->value)
                ->where('state_id', $state->id)
                ->active()
                ->count();
            $csrIds = User::query()
                ->where('role', UserRole::CommunitySalesRepresentative->value)
                ->where('state_id', $state->id)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();
            $weekly = $this->weeklyCompliance($csrIds, $from, $to);
            $asms = $this->asmQuery()
                ->whereHas('assignedStates', fn (Builder $query) => $query->where('state_id', $state->id))
                ->count();
            $target = SalesTargetService::activeFor(SalesTargetScope::State, null, $state->id, null, $from, $to);

            return (object) [
                'name' => $state->name,
                'region' => $state->salesRegion?->name ?? '-',
                'records' => $records,
                'actual' => $actual,
                'target' => $target ? (float) $target->target_amount : null,
                'attainment' => $target && (float) $target->target_amount > 0
                    ? round($actual / (float) $target->target_amount * 100, 1)
                    : null,
                'progress' => SalesTargetProgressService::progress($targets->get($state->id), [
                    'daily' => (float) ($progressActuals['daily'][$state->id] ?? 0),
                    'weekly' => (float) ($progressActuals['weekly'][$state->id] ?? 0),
                    'monthly' => (float) ($progressActuals['monthly'][$state->id] ?? 0),
                ]),
                'csrs' => $csrs,
                'reporting_csrs' => $weekly['reported_csrs'],
                'asms' => $asms,
                'compliance' => $weekly['percentage'],
            ];
        });
    }

    /**
     * @return Collection<int, object>
     */
    public function asmRows(): Collection
    {
        [$from, $to] = $this->period();

        $query = $this->asmQuery()
            ->with(['assignedStates', 'regionalManager']);

        if ($this->filtersApply()) {
            $query
                ->when($this->filterStateId, fn (Builder $query, int $stateId): Builder => $query
                    ->whereHas('assignedStates', fn (Builder $query): Builder => $query->where('state_id', $stateId)))
                ->when($this->filterRegionId, fn (Builder $query, int $regionId): Builder => $query
                    ->whereHas('assignedStates', fn (Builder $query): Builder => $query->where('sales_region_id', $regionId)))
                ->when(filled($this->filterSearch), fn (Builder $query): Builder => $query
                    ->where('name', 'like', '%'.trim($this->filterSearch).'%'));
        }

        $asms = $query->orderBy('name')->get();

        $asmIds = $asms->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $targets = SalesTargetProgressService::currentMonthTargets(SalesTargetScope::Asm->value, 'user_id', $asmIds);
        $progressActuals = SalesTargetProgressService::actualsByDimension('area_sales_manager_id', $asmIds);

        return $asms->map(function (User $asm) use ($from, $to, $targets, $progressActuals): object {
            $base = $this->salesQuery()->where('area_sales_manager_id', $asm->id);
            $actual = (float) (clone $base)->sum('total_value');
            $records = (clone $base)->count();
            $csrs = $asm->csrs()
                ->where('role', UserRole::CommunitySalesRepresentative->value)
                ->where('is_active', true)
                ->count();
            $target = SalesTargetService::activeFor(SalesTargetScope::Asm, null, null, $asm->id, $from, $to);

            return (object) [
                'id' => (int) $asm->id,
                'name' => $asm->name,
                'profile_url' => UserResource::canEditRecord($asm)
                    ? UserResource::getUrl('edit', ['record' => $asm])
                    : null,
                'region' => $asm->regionalManager?->name ?? '-',
                'states' => $asm->assignedStates->pluck('name')->implode(', ') ?: '-',
                'csrs' => $csrs,
                'records' => $records,
                'actual' => $actual,
                'target' => $target ? (float) $target->target_amount : null,
                'attainment' => $target && (float) $target->target_amount > 0
                    ? round($actual / (float) $target->target_amount * 100, 1)
                    : null,
                'progress' => SalesTargetProgressService::progress($targets->get($asm->id), [
                    'daily' => (float) ($progressActuals['daily'][$asm->id] ?? 0),
                    'weekly' => (float) ($progressActuals['weekly'][$asm->id] ?? 0),
                    'monthly' => (float) ($progressActuals['monthly'][$asm->id] ?? 0),
                ]),
            ];
        });
    }

    /**
     * @return Collection<int, object>
     */
    public function csrRows(): Collection
    {
        [$from, $to] = $this->period();
        $scope = $this->scope();

        $query = $scope->applyToUsers(User::query()->where('role', UserRole::CommunitySalesRepresentative->value))
            ->with(['state', 'areaSalesManager']);

        if ($this->filtersApply()) {
            $query
                ->when($this->filterStateId, fn (Builder $query, int $stateId): Builder => $query
                    ->where('state_id', $stateId))
                ->when($this->filterAsmId, fn (Builder $query, int $asmId): Builder => $query
                    ->where('area_sales_manager_id', $asmId))
                ->when($this->filterRegionId, fn (Builder $query, int $regionId): Builder => $query
                    ->whereHas('state', fn (Builder $query): Builder => $query->where('sales_region_id', $regionId)))
                ->when(filled($this->filterSearch), fn (Builder $query): Builder => $query
                    ->where('name', 'like', '%'.trim($this->filterSearch).'%'))
                ->when($this->filterStatus === 'active', fn (Builder $query): Builder => $query
                    ->where('is_active', true))
                ->when($this->filterStatus === 'inactive', fn (Builder $query): Builder => $query
                    ->where('is_active', false));
        }

        $csrs = $query->orderBy('name')->get();

        $csrIds = $csrs->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $targets = SalesTargetProgressService::currentMonthTargets(SalesTargetScope::Csr->value, 'user_id', $csrIds);
        $progressActuals = SalesTargetProgressService::actualsByDimension('agent_id', $csrIds);
        $weekly = $this->weeklyCompliance($csrIds, $from, $to);

        $rows = $csrs->map(function (User $csr) use ($from, $to, $targets, $progressActuals, $weekly): object {
            $base = $this->salesQuery()->where('agent_id', $csr->id);
            $actual = (float) (clone $base)->sum('total_value');
            $records = (clone $base)->count();
            $target = SalesTargetService::activeFor(SalesTargetScope::Csr, null, null, $csr->id, $from, $to);
            $progress = SalesTargetProgressService::progress($targets->get($csr->id), [
                'daily' => (float) ($progressActuals['daily'][$csr->id] ?? 0),
                'weekly' => (float) ($progressActuals['weekly'][$csr->id] ?? 0),
                'monthly' => (float) ($progressActuals['monthly'][$csr->id] ?? 0),
            ]);
            $monthlyPercentage = $progress['monthly']->percentage ?? null;
            $weeksReported = (int) ($weekly['by_csr'][$csr->id] ?? 0);
            $weeksExpected = (int) $weekly['weeks'];

            return (object) [
                'id' => $csr->id,
                'name' => $csr->name,
                'state' => $csr->state?->name ?? '-',
                'cities' => implode(', ', $csr->assigned_cities ?? []) ?: '-',
                'region' => $csr->state?->salesRegion?->name ?? '-',
                'profile_url' => UserResource::canEditRecord($csr)
                    ? UserResource::getUrl('edit', ['record' => $csr])
                    : null,
                'asm' => $csr->areaSalesManager?->name ?? 'Unassigned',
                'status' => $csr->is_active ? 'Active' : 'Inactive',
                'records' => $records,
                'actual' => $actual,
                'target' => $target ? (float) $target->target_amount : null,
                'attainment' => $target && (float) $target->target_amount > 0
                    ? round($actual / (float) $target->target_amount * 100, 1)
                    : null,
                'progress' => $progress,
                'is_non_performing' => $monthlyPercentage !== null && $monthlyPercentage < 50,
                'reporting' => $weeksReported > 0 ? 'Yes' : 'No',
                'weeks_reported' => $weeksReported,
                'weeks_expected' => $weeksExpected,
                'compliance' => $weeksExpected > 0 ? round($weeksReported / $weeksExpected * 100, 1) : 0.0,
            ];
        });

        if ($this->filtersApply() && in_array($this->tab, ['csrs', 'compliance'], true)) {
            $rows = $rows
                ->when($this->filterReporting === 'yes', fn (Collection $rows): Collection => $rows
                    ->filter(fn (object $row): bool => $row->reporting === 'Yes'))
                ->when($this->filterReporting === 'no', fn (Collection $rows): Collection => $rows
                    ->filter(fn (object $row): bool => $row->reporting === 'No'));
        }

        if ($this->filtersApply() && in_array($this->tab, ['csrs', 'compliance', 'stock'], true)) {
            $rows = $rows
                ->when($this->filterPerformance === 'below_target', fn (Collection $rows): Collection => $rows
                    ->filter(fn (object $row): bool => $row->is_non_performing))
                ->when($this->filterPerformance === 'on_track', fn (Collection $rows): Collection => $rows
                    ->filter(fn (object $row): bool => ! $row->is_non_performing && $row->progress['monthly']->target !== null))
                ->when($this->filterPerformance === 'no_target', fn (Collection $rows): Collection => $rows
                    ->filter(fn (object $row): bool => $row->progress['monthly']->target === null))
                ->values();
        }

        return $rows;
    }

    /**
     * @return Collection<int, object>
     */
    public function merchandiserRows(): Collection
    {
        $query = User::query()
            ->where('role', UserRole::Merchandiser->value)
            ->whereIn('id', $this->scope()->merchandiserIds())
            ->with(['state', 'lga', 'distributor', 'merchandiserTeamLead']);

        if ($this->filtersApply()) {
            $query
                ->when($this->filterStateId, fn (Builder $query, int $stateId): Builder => $query
                    ->where('state_id', $stateId))
                ->when($this->filterRegionId, fn (Builder $query, int $regionId): Builder => $query
                    ->whereHas('state', fn (Builder $query): Builder => $query->where('sales_region_id', $regionId)))
                ->when(filled($this->filterSearch), fn (Builder $query): Builder => $query
                    ->where('name', 'like', '%'.trim($this->filterSearch).'%'))
                ->when($this->filterStatus === 'active', fn (Builder $query): Builder => $query
                    ->where('is_active', true))
                ->when($this->filterStatus === 'inactive', fn (Builder $query): Builder => $query
                    ->where('is_active', false))
                ->when($this->filterAssignment === 'distributor', fn (Builder $query): Builder => $query
                    ->whereNotNull('distributor_id'))
                ->when($this->filterAssignment === 'team_lead', fn (Builder $query): Builder => $query
                    ->whereNotNull('merchandiser_team_lead_id'))
                ->when($this->filterAssignment === 'unassigned', fn (Builder $query): Builder => $query
                    ->whereNull('distributor_id')
                    ->whereNull('merchandiser_team_lead_id'));
        }

        $merchandisers = $query->orderBy('name')->get();
        $merchandiserIds = $merchandisers->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $customerCounts = Customer::query()
            ->whereIn('agent_id', $merchandiserIds)
            ->selectRaw('agent_id, COUNT(*) as aggregate')
            ->groupBy('agent_id')
            ->pluck('aggregate', 'agent_id');

        $salesTotals = SalesRecord::query()
            ->whereIn('agent_id', $merchandiserIds)
            ->where('status', 'approved')
            ->selectRaw('agent_id, COUNT(*) as sales_count, COALESCE(SUM(total_value), 0) as sales_value')
            ->groupBy('agent_id')
            ->get()
            ->keyBy('agent_id');

        $targets = SalesTargetProgressService::currentMonthTargets(SalesTargetScope::Merchandiser->value, 'user_id', $merchandiserIds);
        $progressActuals = SalesTargetProgressService::actualsByDimension('agent_id', $merchandiserIds);

        $rows = $merchandisers
            ->map(fn (User $merchandiser): object => (object) [
                'id' => $merchandiser->id,
                'name' => $merchandiser->name,
                'phone' => $merchandiser->phone ?? '-',
                'state' => $merchandiser->state?->name ?? '-',
                'profile_url' => UserResource::canEditRecord($merchandiser)
                    ? UserResource::getUrl('edit', ['record' => $merchandiser])
                    : null,
                'lga' => $merchandiser->lga?->name ?? '-',
                'cities' => implode(', ', $merchandiser->assigned_cities ?? []) ?: '-',
                'assignment_type' => $merchandiser->merchandiserAssignmentType() ?? 'Unassigned',
                'assigned_to' => $merchandiser->merchandiserAssignmentName() ?? 'Unassigned',
                'status' => $merchandiser->is_active ? 'Active' : 'Suspended',
                'customers' => (int) ($customerCounts[$merchandiser->id] ?? 0),
                'sales' => (int) ($salesTotals->get($merchandiser->id)?->sales_count ?? 0),
                'sales_value' => (float) ($salesTotals->get($merchandiser->id)?->sales_value ?? 0),
                'progress' => SalesTargetProgressService::progress($targets->get($merchandiser->id), [
                    'daily' => (float) ($progressActuals['daily'][$merchandiser->id] ?? 0),
                    'weekly' => (float) ($progressActuals['weekly'][$merchandiser->id] ?? 0),
                    'monthly' => (float) ($progressActuals['monthly'][$merchandiser->id] ?? 0),
                ]),
            ]);

        if ($this->filtersApply()) {
            $rows = $rows
                ->when($this->filterPerformance === 'below_target', fn (Collection $rows): Collection => $rows
                    ->filter(fn (object $row): bool => ($row->progress['monthly']->percentage ?? null) !== null
                        && $row->progress['monthly']->percentage < 50))
                ->when($this->filterPerformance === 'on_track', fn (Collection $rows): Collection => $rows
                    ->filter(fn (object $row): bool => ($row->progress['monthly']->percentage ?? null) !== null
                        && $row->progress['monthly']->percentage >= 50))
                ->when($this->filterPerformance === 'no_target', fn (Collection $rows): Collection => $rows
                    ->filter(fn (object $row): bool => $row->progress['monthly']->target === null))
                ->values();
        }

        return $rows;
    }

    /**
     * @return Collection<int, object>
     */
    public function stockRows(): Collection
    {
        $csrRows = $this->csrRows();
        $csrIds = $csrRows->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $stockCounts = AgentStock::query()
            ->whereIn('user_id', $csrIds)
            ->selectRaw('user_id, COALESCE(SUM(quantity), 0) as aggregate')
            ->groupBy('user_id')
            ->pluck('aggregate', 'user_id');

        return $csrRows->map(fn (object $row): object => (object) [
            'id' => $row->id,
            'name' => $row->name,
            'state' => $row->state,
            'profile_url' => $row->profile_url,
            'stock_units' => (int) ($stockCounts[$row->id] ?? 0),
            'status' => $row->status,
            'progress' => $row->progress,
            'is_non_performing' => $row->is_non_performing,
        ]);
    }

    /**
     * @return Collection<int, object>
     */
    public function nonPerformingCsrRows(): Collection
    {
        return $this->csrRows()
            ->filter(fn (object $row): bool => $row->is_non_performing)
            ->values();
    }

    /**
     * @return Collection<int, object>
     */
    public function trendRows(): Collection
    {
        $months = collect(range(5, 0))->map(fn (int $offset): Carbon => now()->subMonths($offset)->startOfMonth());

        $values = $this->scope()
            ->applyToSalesRecords(SalesRecord::query())
            ->where('status', '!=', 'rejected')
            ->where('created_at', '>=', $months->first()->copy()->startOfMonth())
            ->get(['created_at', 'total_value'])
            ->groupBy(fn (SalesRecord $record): string => $record->created_at->format('Y-m'))
            ->map(fn (Collection $records): float => (float) $records->sum('total_value'));

        return $months->map(fn (Carbon $month): object => (object) [
            'month' => $month->format('M Y'),
            'value' => (float) ($values[$month->format('Y-m')] ?? 0),
        ]);
    }

    /**
     * @return array<string, array{label: string, target: ?SalesTarget, query: Builder}>
     */
    public function breakdownContexts(): array
    {
        [$from, $to] = $this->period();
        $user = auth()->user();
        $scope = $this->scope();
        $contexts = [];

        $add = function (string $key, string $label, ?SalesTarget $target, Builder $query) use (&$contexts): void {
            $contexts[$key] = [
                'label' => $label,
                'target' => $target,
                'query' => $query,
            ];
        };

        $add('self', $scope->isNational() ? 'National' : 'My Target', $this->contextTarget(), $this->salesQuery());

        if ($scope->isNational()) {
            SalesRegion::query()->orderBy('name')->get()->each(function (SalesRegion $region) use (&$add, $from, $to): void {
                $add(
                    'region-'.$region->id,
                    'Region: '.$region->name,
                    SalesTargetService::activeFor(SalesTargetScope::Region, $region->id, null, null, $from, $to),
                    $this->salesQuery()->where('sales_region_id', $region->id),
                );
            });

            $scope->applyToStates(State::query())
                ->orderBy('name')
                ->get()
                ->each(function (State $state) use (&$add, $from, $to): void {
                    $add(
                        'state-'.$state->id,
                        'State: '.$state->name,
                        SalesTargetService::activeFor(SalesTargetScope::State, null, $state->id, null, $from, $to),
                        $this->salesQuery()->where('state_id', $state->id),
                    );
                });

            $this->targetUsersForContext(SalesTargetScope::RegionalManager, $scope, $from, $to)
                ->each(function (SalesTarget $target) use (&$add): void {
                    $user = $target->user;
                    $add(
                        'rm-'.$target->user_id,
                        'Regional Manager: '.($user?->name ?? 'Unknown'),
                        $target,
                        $this->salesQuery()->when(
                            $user?->currentSalesRegionId(),
                            fn (Builder $query, int $regionId): Builder => $query->where('sales_region_id', $regionId),
                        ),
                    );
                });

            $this->targetUsersForContext(SalesTargetScope::Asm, $scope, $from, $to)
                ->each(function (SalesTarget $target) use (&$add): void {
                    $add(
                        'asm-'.$target->user_id,
                        'ASM: '.($target->user?->name ?? 'Unknown'),
                        $target,
                        $this->salesQuery()->where('area_sales_manager_id', $target->user_id),
                    );
                });
        } elseif ($user->isRegionalManager()) {
            $scope->applyToStates(State::query())
                ->orderBy('name')
                ->get()
                ->each(function (State $state) use (&$add, $from, $to): void {
                    $add(
                        'state-'.$state->id,
                        'State: '.$state->name,
                        SalesTargetService::activeFor(SalesTargetScope::State, null, $state->id, null, $from, $to),
                        $this->salesQuery()->where('state_id', $state->id),
                    );
                });

            $this->targetUsersForContext(SalesTargetScope::Asm, $scope, $from, $to)
                ->each(function (SalesTarget $target) use (&$add): void {
                    $add(
                        'asm-'.$target->user_id,
                        'ASM: '.($target->user?->name ?? 'Unknown'),
                        $target,
                        $this->salesQuery()->where('area_sales_manager_id', $target->user_id),
                    );
                });
        } elseif ($user->isAreaSalesManager()) {
            $scope->applyToStates(State::query())
                ->orderBy('name')
                ->get()
                ->each(function (State $state) use (&$add, $from, $to): void {
                    $add(
                        'state-'.$state->id,
                        'State: '.$state->name,
                        SalesTargetService::activeFor(SalesTargetScope::State, null, $state->id, null, $from, $to),
                        $this->salesQuery()->where('state_id', $state->id),
                    );
                });
        } elseif ($user->isStateSupervisor()) {
            $state = $user->state;

            if ($state) {
                $add(
                    'state-'.$state->id,
                    'State: '.$state->name,
                    SalesTargetService::activeFor(SalesTargetScope::State, null, $state->id, null, $from, $to),
                    $this->salesQuery()->where('state_id', $state->id),
                );
            }
        }

        $this->targetUsersForContext(SalesTargetScope::Csr, $scope, $from, $to)
            ->each(function (SalesTarget $target) use (&$add): void {
                $add(
                    'csr-'.$target->user_id,
                    'CSR: '.($target->user?->name ?? 'Unknown'),
                    $target,
                    $this->salesQuery()->where('agent_id', $target->user_id),
                );
            });

        $this->targetUsersForContext(SalesTargetScope::Merchandiser, $scope, $from, $to)
            ->each(function (SalesTarget $target) use (&$add): void {
                $add(
                    'merchandiser-'.$target->user_id,
                    'Merchandiser: '.($target->user?->name ?? 'Unknown'),
                    $target,
                    $this->salesQuery()->where('agent_id', $target->user_id),
                );
            });

        return $contexts;
    }

    /**
     * @return array<string, string>
     */
    public function breakdownContextOptions(): array
    {
        return collect($this->breakdownContexts())
            ->filter(fn (array $context, string $key): bool => $this->breakdownContextMatchesFilters($key, $context))
            ->mapWithKeys(fn (array $context, string $key): array => [$key => $context['label']])
            ->all();
    }

    /**
     * @param  array{label: string, target: ?SalesTarget, query: Builder}  $context
     */
    private function breakdownContextMatchesFilters(string $key, array $context): bool
    {
        if (! $this->filtersApply() || $key === 'self') {
            return true;
        }

        if (filled($this->filterScopeType)) {
            $prefix = match ($this->filterScopeType) {
                'national' => null,
                'region' => 'region-',
                'state' => 'state-',
                'regional_manager' => 'rm-',
                'asm' => 'asm-',
                'csr' => 'csr-',
                'merchandiser' => 'merchandiser-',
                default => null,
            };

            if ($prefix === null || ! str_starts_with($key, $prefix)) {
                return false;
            }
        }

        if (filled($this->filterSearch)
            && ! str_contains(strtolower($context['label']), strtolower(trim($this->filterSearch)))) {
            return false;
        }

        if ($this->filterRegionId === null && $this->filterStateId === null) {
            return true;
        }

        [$type, $id] = array_pad(explode('-', $key, 2), 2, null);
        $id = (int) $id;

        return match ($type) {
            'region' => $this->regionMatchesFilters($id),
            'state' => $this->stateMatchesFilters($id),
            'rm', 'asm', 'csr', 'merchandiser' => $this->userMatchesFilters($id),
            default => true,
        };
    }

    private function regionMatchesFilters(int $regionId): bool
    {
        if ($this->filterRegionId !== null && $regionId !== $this->filterRegionId) {
            return false;
        }

        if ($this->filterStateId !== null) {
            return State::query()
                ->whereKey($this->filterStateId)
                ->where('sales_region_id', $regionId)
                ->exists();
        }

        return true;
    }

    private function stateMatchesFilters(int $stateId): bool
    {
        if ($this->filterStateId !== null && $stateId !== $this->filterStateId) {
            return false;
        }

        if ($this->filterRegionId !== null) {
            return State::query()
                ->whereKey($stateId)
                ->where('sales_region_id', $this->filterRegionId)
                ->exists();
        }

        return true;
    }

    private function userMatchesFilters(int $userId): bool
    {
        $stateRegionId = $this->filterStateId
            ? State::query()->whereKey($this->filterStateId)->value('sales_region_id')
            : null;

        return User::query()
            ->whereKey($userId)
            ->when($this->filterRegionId, fn (Builder $query, int $regionId): Builder => $query
                ->where(function (Builder $query) use ($regionId): void {
                    $query->where('sales_region_id', $regionId)
                        ->orWhereHas('state', fn (Builder $query): Builder => $query->where('sales_region_id', $regionId))
                        ->orWhereHas('assignedStates', fn (Builder $query): Builder => $query->where('sales_region_id', $regionId));
                }))
            ->when($this->filterStateId, fn (Builder $query, int $stateId): Builder => $query
                ->where(function (Builder $query) use ($stateId, $stateRegionId): void {
                    $query->where('state_id', $stateId)
                        ->orWhereHas('assignedStates', fn (Builder $query): Builder => $query->where('state_id', $stateId));

                    if ($stateRegionId) {
                        $query->orWhere('sales_region_id', $stateRegionId);
                    }
                }))
            ->exists();
    }

    public function setTargetContext(string $context): void
    {
        if (array_key_exists($context, $this->breakdownContexts())) {
            $this->targetContext = $context;
        }
    }

    /**
     * @return array{daily: Collection<int, object>, weekly: Collection<int, object>, monthly: Collection<int, object>}
     */
    public function targetBreakdown(): array
    {
        $contexts = $this->breakdownContexts();
        $context = $contexts[$this->targetContext] ?? $contexts['self'];
        [$from, $to] = $this->period();

        return SalesTargetBreakdownService::breakdown($context['target'], $from, $to, $context['query']);
    }

    /**
     * @return Collection<int, SalesTarget>
     */
    public function targetUsersForContext(
        SalesTargetScope $scopeType,
        SalesScope $scope,
        string $from,
        string $to,
    ): Collection {
        return SalesTarget::query()
            ->active()
            ->where('scope_type', $scopeType->value)
            ->forPeriod($from, $to)
            ->when(
                $scopeType === SalesTargetScope::Csr,
                fn (Builder $query) => $query->whereIn('user_id', $scope->csrIds() ?: [-1]),
            )
            ->when(
                $scopeType === SalesTargetScope::Merchandiser,
                fn (Builder $query) => $query->whereIn('user_id', $scope->merchandiserIds() ?: [-1]),
            )
            ->when(
                $scopeType === SalesTargetScope::Asm,
                fn (Builder $query) => $query->whereIn('user_id', $scope->asmIds() ?: [-1]),
            )
            ->when(
                $scopeType === SalesTargetScope::RegionalManager && ! $scope->isNational(),
                fn (Builder $query) => $query->where('sales_region_id', $scope->salesRegionId()),
            )
            ->with('user')
            ->orderBy('user_id')
            ->get()
            ->unique('user_id')
            ->values();
    }

    /**
     * @return Collection<int, SalesTarget>
     */
    public function targetRows(bool $applyFilters = true): Collection
    {
        [$from, $to] = $this->period();
        $scope = $this->scope();

        $query = SalesTarget::query()
            ->forPeriod($from, $to)
            ->with(['salesRegion', 'state', 'user', 'creator']);

        if (! $scope->isNational()) {
            $query->where(function (Builder $query) use ($scope): void {
                if ($scope->salesRegionId()) {
                    $query->orWhere('sales_region_id', $scope->salesRegionId());
                }

                if ($scope->stateIds() !== []) {
                    $query->orWhereIn('state_id', $scope->stateIds());
                }

                $ids = array_merge($scope->asmIds(), $scope->csrIds(), $scope->merchandiserIds());

                if ($ids !== []) {
                    $query->orWhereIn('user_id', $ids);
                }
            });
        }

        if ($applyFilters && $this->filtersApply()) {
            $this->applyTargetFilters($query);
        }

        return $query->orderByDesc('period_start')->orderByDesc('id')->get();
    }

    private function applyTargetFilters(Builder $query): void
    {
        $stateRegionId = $this->filterStateId
            ? State::query()->whereKey($this->filterStateId)->value('sales_region_id')
            : null;

        $query
            ->when($this->filterScopeType, fn (Builder $query, string $scopeType): Builder => $query
                ->where('scope_type', $scopeType))
            ->when($this->filterTargetStatus, fn (Builder $query, string $status): Builder => $query
                ->where('status', $status))
            ->when($this->filterTargetPeriod, fn (Builder $query, string $period): Builder => $query
                ->where('period_type', $period))
            ->when(filled($this->filterSearch), function (Builder $query): void {
                $term = '%'.trim($this->filterSearch).'%';

                $query->where(function (Builder $query) use ($term): void {
                    $query->whereHas('user', fn (Builder $query): Builder => $query->where('name', 'like', $term))
                        ->orWhereHas('state', fn (Builder $query): Builder => $query->where('name', 'like', $term))
                        ->orWhereHas('salesRegion', fn (Builder $query): Builder => $query->where('name', 'like', $term))
                        ->orWhere('notes', 'like', $term);
                });
            })
            ->when($this->filterStateId, function (Builder $query) use ($stateRegionId): void {
                $query->where(function (Builder $query) use ($stateRegionId): void {
                    $query->where('state_id', $this->filterStateId)
                        ->orWhereHas('user', fn (Builder $query): Builder => $query->where('state_id', $this->filterStateId))
                        ->orWhereHas('user.assignedStates', fn (Builder $query): Builder => $query->where('state_id', $this->filterStateId));

                    if ($stateRegionId) {
                        $query->orWhere(function (Builder $query) use ($stateRegionId): void {
                            $query->whereIn('scope_type', [
                                SalesTargetScope::Region->value,
                                SalesTargetScope::RegionalManager->value,
                            ])->where('sales_region_id', $stateRegionId);
                        });
                    }
                });
            })
            ->when($this->filterRegionId, function (Builder $query): void {
                $query->where(function (Builder $query): void {
                    $query->where('sales_region_id', $this->filterRegionId)
                        ->orWhereHas('state', fn (Builder $query): Builder => $query->where('sales_region_id', $this->filterRegionId))
                        ->orWhereHas('user', fn (Builder $query): Builder => $query->where('sales_region_id', $this->filterRegionId)
                            ->orWhereHas('state', fn (Builder $query): Builder => $query->where('sales_region_id', $this->filterRegionId)))
                        ->orWhereHas('user.assignedStates', fn (Builder $query): Builder => $query->where('sales_region_id', $this->filterRegionId));
                });
            });
    }

    /**
     * @return Collection<int, object>
     */
    public function targetProgressRows(): Collection
    {
        $targets = $this->targetRows();

        if ($targets->isEmpty()) {
            return collect();
        }

        $regionIds = $targets
            ->filter(fn (SalesTarget $target): bool => in_array($target->scope_type, [SalesTargetScope::Region, SalesTargetScope::RegionalManager], true))
            ->pluck('sales_region_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
        $stateIds = $targets->where('scope_type', SalesTargetScope::State)->pluck('state_id')->filter()->unique()->values()->all();
        $asmIds = $targets->where('scope_type', SalesTargetScope::Asm)->pluck('user_id')->filter()->unique()->values()->all();
        $agentIds = $targets
            ->filter(fn (SalesTarget $target): bool => in_array($target->scope_type, [SalesTargetScope::Csr, SalesTargetScope::Merchandiser], true))
            ->pluck('user_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $regionActuals = SalesTargetProgressService::actualsByDimension('sales_region_id', $regionIds);
        $stateActuals = SalesTargetProgressService::actualsByDimension('state_id', $stateIds);
        $asmActuals = SalesTargetProgressService::actualsByDimension('area_sales_manager_id', $asmIds);
        $agentActuals = SalesTargetProgressService::actualsByDimension('agent_id', $agentIds);
        $nationalActuals = SalesTargetProgressService::nationalActuals();

        return $targets->map(function (SalesTarget $target) use ($regionActuals, $stateActuals, $asmActuals, $agentActuals, $nationalActuals): object {
            $actuals = match ($target->scope_type) {
                SalesTargetScope::National => $nationalActuals,
                SalesTargetScope::Region, SalesTargetScope::RegionalManager => [
                    'daily' => (float) ($regionActuals['daily'][$target->sales_region_id] ?? 0),
                    'weekly' => (float) ($regionActuals['weekly'][$target->sales_region_id] ?? 0),
                    'monthly' => (float) ($regionActuals['monthly'][$target->sales_region_id] ?? 0),
                ],
                SalesTargetScope::State => [
                    'daily' => (float) ($stateActuals['daily'][$target->state_id] ?? 0),
                    'weekly' => (float) ($stateActuals['weekly'][$target->state_id] ?? 0),
                    'monthly' => (float) ($stateActuals['monthly'][$target->state_id] ?? 0),
                ],
                SalesTargetScope::Asm => [
                    'daily' => (float) ($asmActuals['daily'][$target->user_id] ?? 0),
                    'weekly' => (float) ($asmActuals['weekly'][$target->user_id] ?? 0),
                    'monthly' => (float) ($asmActuals['monthly'][$target->user_id] ?? 0),
                ],
                SalesTargetScope::Csr, SalesTargetScope::Merchandiser => [
                    'daily' => (float) ($agentActuals['daily'][$target->user_id] ?? 0),
                    'weekly' => (float) ($agentActuals['weekly'][$target->user_id] ?? 0),
                    'monthly' => (float) ($agentActuals['monthly'][$target->user_id] ?? 0),
                ],
            };

            return (object) [
                'target' => $target,
                'progress' => SalesTargetProgressService::progress($target, $actuals),
            ];
        });
    }

    /**
     * @return Collection<int, SalesTarget>
     */
    public function pendingTargets(): Collection
    {
        if (! auth()->user()?->canApproveSalesTargets()) {
            return collect();
        }

        $query = SalesTarget::query()
            ->pendingApproval()
            ->with(['salesRegion', 'state', 'user', 'creator']);

        if ($this->filtersApply()) {
            $this->applyTargetFilters($query);
        }

        return $query->orderBy('period_start')->get();
    }

    public function approveTarget(int $targetId): void
    {
        $target = SalesTarget::query()->findOrFail($targetId);

        try {
            SalesTargetService::approve($target, auth()->user());
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Target could not be approved')
                ->body(collect($exception->errors())->flatten()->implode(' '))->send();

            return;
        }

        Notification::make()->success()->title('Target approved')->send();
    }

    public function rejectTarget(int $targetId): void
    {
        $target = SalesTarget::query()->findOrFail($targetId);

        try {
            SalesTargetService::reject($target, auth()->user());
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Target could not be rejected')
                ->body(collect($exception->errors())->flatten()->implode(' '))->send();

            return;
        }

        Notification::make()->success()->title('Target rejected')->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getDateFilterAction(),
            $this->getClearDateFilterAction(),
            $this->getSetTargetAction(),
            ...$this->getExportActions(),
        ];
    }

    private function getSetTargetAction(): Action
    {
        return Action::make('setSalesTarget')
            ->label('Set Target')
            ->icon('heroicon-o-flag')
            ->button()
            ->visible(fn (): bool => $this->canSetTargets())
            ->form([
                Select::make('scope_type')
                    ->label('Target Level')
                    ->options(fn (): array => $this->targetScopeOptions())
                    ->live()
                    ->required(),
                Select::make('sales_region_id')
                    ->label('Sales Region')
                    ->options(fn (): array => $this->targetRegionOptions())
                    ->visible(fn (Get $get): bool => $get('scope_type') === SalesTargetScope::Region->value
                        && auth()->user()->canManageSalesTargets())
                    ->required(fn (Get $get): bool => $get('scope_type') === SalesTargetScope::Region->value),
                Select::make('state_id')
                    ->label('State')
                    ->options(fn (): array => $this->targetStateOptions())
                    ->searchable()
                    ->visible(fn (Get $get): bool => $get('scope_type') === SalesTargetScope::State->value)
                    ->required(fn (Get $get): bool => $get('scope_type') === SalesTargetScope::State->value),
                Select::make('csr_selection_mode')
                    ->label('CSR Selection')
                    ->options([
                        'specific' => 'Specific CSRs',
                        'all' => 'All CSRs in a group',
                    ])
                    ->default('specific')
                    ->visible(fn (Get $get): bool => $get('scope_type') === SalesTargetScope::Csr->value
                        && $this->canBulkSetCsrTargets())
                    ->live()
                    ->required(fn (Get $get): bool => $get('scope_type') === SalesTargetScope::Csr->value
                        && $this->canBulkSetCsrTargets()),
                Select::make('user_id')
                    ->label(fn (Get $get): string => match ($get('scope_type')) {
                        SalesTargetScope::RegionalManager->value => 'Regional Manager',
                        SalesTargetScope::Merchandiser->value => 'Merchandiser',
                        default => 'Person',
                    })
                    ->options(fn (Get $get): array => $this->targetUserOptions($get('scope_type'), $get('state_id')))
                    ->searchable()
                    ->visible(fn (Get $get): bool => in_array($get('scope_type'), [
                        SalesTargetScope::RegionalManager->value,
                        SalesTargetScope::Asm->value,
                        SalesTargetScope::Csr->value,
                        SalesTargetScope::Merchandiser->value,
                    ], true) && ! ($get('scope_type') === SalesTargetScope::Csr->value
                        && $get('csr_selection_mode') === 'all'))
                    ->required(fn (Get $get): bool => in_array($get('scope_type'), [
                        SalesTargetScope::RegionalManager->value,
                        SalesTargetScope::Asm->value,
                        SalesTargetScope::Csr->value,
                        SalesTargetScope::Merchandiser->value,
                    ], true) && ! ($get('scope_type') === SalesTargetScope::Csr->value
                        && $get('csr_selection_mode') === 'all')),
                Select::make('csr_filter_region_id')
                    ->label('CSR Region Filter')
                    ->options(fn (): array => SalesRegion::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->visible(fn (Get $get): bool => $get('scope_type') === SalesTargetScope::Csr->value
                        && $get('csr_selection_mode') === 'all')
                    ->live(),
                Select::make('csr_filter_state_id')
                    ->label('CSR State Filter')
                    ->options(fn (Get $get): array => State::query()
                        ->when($get('csr_filter_region_id'), fn (Builder $query, $regionId) => $query->where('sales_region_id', $regionId))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->visible(fn (Get $get): bool => $get('scope_type') === SalesTargetScope::Csr->value
                        && $get('csr_selection_mode') === 'all')
                    ->live(),
                Select::make('csr_filter_asm_id')
                    ->label('CSR ASM Filter')
                    ->options(fn (Get $get): array => $this->asmQuery()
                        ->when($get('csr_filter_state_id'), fn (Builder $query, $stateId) => $query
                            ->whereHas('assignedStates', fn (Builder $query) => $query->where('state_id', $stateId)))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->visible(fn (Get $get): bool => $get('scope_type') === SalesTargetScope::Csr->value
                        && $get('csr_selection_mode') === 'all'),
                Select::make('period_type')
                    ->label('Period')
                    ->options(SalesTargetPeriod::class)
                    ->default(SalesTargetPeriod::Monthly->value)
                    ->required(),
                DatePicker::make('period_start')
                    ->label('Period Start')
                    ->default(now()->startOfMonth())
                    ->native(false)
                    ->required(),
                DatePicker::make('period_end')
                    ->label('Period End')
                    ->default(now()->endOfMonth())
                    ->native(false)
                    ->required(),
                TextInput::make('target_amount')
                    ->label('Target Amount')
                    ->numeric()
                    ->prefix('₦')
                    ->minValue(0)
                    ->required(),
                TextInput::make('target_units')
                    ->label('Target Units (optional)')
                    ->numeric()
                    ->minValue(0),
                Toggle::make('confirm_override')
                    ->label('Override existing target')
                    ->visible(fn (Get $get): bool => auth()->user()->isHr()
                        && $this->targetConflictsForFormData($this->targetFormData($get))->isNotEmpty())
                    ->helperText(fn (Get $get): ?string => $this->targetConflictPreview($this->targetFormData($get))),
                Textarea::make('notes')
                    ->rows(2)
                    ->columnSpanFull(),
            ])
            ->action(function (array $data): void {
                $user = auth()->user();

                try {
                    if (($data['scope_type'] ?? null) === SalesTargetScope::Csr->value
                        && ($data['csr_selection_mode'] ?? 'specific') === 'all') {
                        $csrIds = $this->resolveCsrTargetIds($data);

                        if ($csrIds === []) {
                            Notification::make()->warning()->title('No CSRs matched')->body('Adjust the CSR filters and try again.')->send();

                            return;
                        }

                        $targets = SalesTargetService::createForCsrs($data, $user, $csrIds);
                        $count = $targets->count();
                    } else {
                        SalesTargetService::create($data, $user);
                        $count = 1;
                    }
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Target could not be set')
                        ->body(collect($exception->errors())->flatten()->implode(' '))->send();

                    return;
                }

                Notification::make()->success()
                    ->title($count === 1 ? 'Target saved' : $count.' CSR targets saved')
                    ->send();
            })
            ->modalHeading('Set Sales Target');
    }

    /**
     * @return array<int, Action>
     */
    private function getExportActions(): array
    {
        return [
            Action::make('exportSalesCommandCsv')
                ->label('Export CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCurrentView('csv')),
            Action::make('exportSalesCommandXlsx')
                ->label('Export Excel')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCurrentView('xlsx')),
        ];
    }

    public function exportCurrentView(string $format = 'csv'): StreamedResponse
    {
        [$from, $to] = $this->period();
        $extension = $format === 'xlsx' ? 'xlsx' : 'csv';
        $filename = 'sales-command-'.$this->tab.'-'.now()->format('Ymd_His').'.'.$extension;

        return $extension === 'xlsx'
            ? SalesCommandExportService::xlsx($filename, $this->exportMeta($from, $to), $this->exportSections())
            : SalesCommandExportService::csv($filename, $this->exportMeta($from, $to), $this->exportSections());
    }

    /**
     * @return array<int, string>
     */
    private function exportMeta(Carbon $from, Carbon $to): array
    {
        $meta = [
            'Sales Command Export',
            'View: '.($this->tabs()[$this->tab] ?? ucfirst($this->tab)),
            'Period: '.$from->format('d/m/Y').' - '.$to->format('d/m/Y'),
        ];

        if ($this->filtersApply()) {
            $meta[] = 'Filters: '.($this->activeFilterSummary() ?: 'None');
        }

        if ($this->tab === 'breakdown') {
            $meta[] = 'Target Scope: '.($this->breakdownContextOptions()[$this->targetContext] ?? 'National');
        }

        $meta[] = 'Generated: '.now()->format('d/m/Y H:i');

        return $meta;
    }

    /**
     * @return array<int, array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}>
     */
    private function exportSections(): array
    {
        return match ($this->tab) {
            'overview' => $this->overviewExportSections(),
            'regions' => [SalesCommandExportService::regionSection($this->regionRows())],
            'states' => [SalesCommandExportService::stateSection($this->stateRows())],
            'asms' => [SalesCommandExportService::asmSection($this->asmRows())],
            'csrs' => [SalesCommandExportService::csrSection($this->csrRows())],
            'compliance' => [SalesCommandExportService::csrSection($this->csrRows(), true)],
            'merchandisers' => [SalesCommandExportService::merchandiserSection($this->merchandiserRows())],
            'stock' => [SalesCommandExportService::stockSection($this->stockRows())],
            'breakdown' => SalesCommandExportService::breakdownSections($this->targetBreakdown()),
            'targets' => $this->targetExportSections(),
            default => [SalesCommandExportService::stateSection($this->stateRows())],
        };
    }

    /**
     * @return array<int, array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}>
     */
    private function overviewExportSections(): array
    {
        $csrRows = $this->csrRows();
        $stateRows = $this->stateRows();
        $asmRows = $this->asmRows();

        $sections = [
            SalesCommandExportService::summarySection($this->summary()),
            SalesCommandExportService::regionSection($this->regionRows()),
            SalesCommandExportService::trendSection($this->trendRows()),
            SalesCommandExportService::stateSection($stateRows->sortByDesc('actual')->take(5)->values()),
            SalesCommandExportService::csrSection($csrRows->sortByDesc('actual')->take(5)->values()),
            SalesCommandExportService::asmSection($asmRows->sortByDesc('actual')->take(5)->values()),
        ];

        $nonPerforming = $csrRows
            ->filter(fn (object $row): bool => $row->is_non_performing)
            ->values();

        if ($nonPerforming->isNotEmpty()) {
            $section = SalesCommandExportService::csrSection($nonPerforming, true);
            $section['title'] = 'Non-Performing CSRs (below 50% monthly attainment)';
            $sections[] = $section;
        }

        return $sections;
    }

    /**
     * @return array<int, array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}>
     */
    private function targetExportSections(): array
    {
        $pendingTargets = $this->pendingTargets();
        $sections = [];

        if ($pendingTargets->isNotEmpty()) {
            $sections[] = SalesCommandExportService::pendingTargetSection($pendingTargets);
        }

        $sections[] = SalesCommandExportService::targetSection($this->targetProgressRows());

        return $sections;
    }

    private function activeFilterSummary(): string
    {
        $parts = [];

        if ($this->filterRegionId) {
            $parts[] = 'Region: '.($this->filterRegionOptions()[$this->filterRegionId] ?? $this->filterRegionId);
        }

        if ($this->filterStateId) {
            $parts[] = 'State: '.($this->filterStateOptions()[$this->filterStateId] ?? $this->filterStateId);
        }

        if ($this->filterAsmId) {
            $parts[] = 'ASM: '.($this->filterAsmOptions()[$this->filterAsmId] ?? $this->filterAsmId);
        }

        if (filled($this->filterSearch)) {
            $parts[] = 'Search: '.$this->filterSearch;
        }

        if (filled($this->filterStatus)) {
            $parts[] = 'Status: '.ucfirst($this->filterStatus);
        }

        if (filled($this->filterReporting)) {
            $parts[] = 'Reporting: '.ucfirst($this->filterReporting);
        }

        if (filled($this->filterPerformance)) {
            $parts[] = 'Performance: '.ucfirst(str_replace('_', ' ', $this->filterPerformance));
        }

        if (filled($this->filterAssignment)) {
            $parts[] = 'Assignment: '.ucfirst(str_replace('_', ' ', $this->filterAssignment));
        }

        if (filled($this->filterScopeType)) {
            $parts[] = 'Scope: '.($this->targetScopeFilterOptions()[$this->filterScopeType] ?? $this->filterScopeType);
        }

        if (filled($this->filterTargetStatus)) {
            $parts[] = 'Target Status: '.($this->targetStatusFilterOptions()[$this->filterTargetStatus] ?? $this->filterTargetStatus);
        }

        if (filled($this->filterTargetPeriod)) {
            $parts[] = 'Period Type: '.($this->targetPeriodFilterOptions()[$this->filterTargetPeriod] ?? $this->filterTargetPeriod);
        }

        return implode('; ', $parts);
    }

    public function openEntityDetail(string $type, int $id): void
    {
        $this->assertDetailIsVisible($type, $id);

        $this->detailType = $type;
        $this->detailId = $id;
    }

    public function closeEntityDetail(): void
    {
        $this->detailType = null;
        $this->detailId = null;
    }

    public function targetEntity(SalesTarget $target): ?array
    {
        if ($target->user_id) {
            return ['type' => 'user', 'id' => (int) $target->user_id];
        }

        if ($target->scope_type === SalesTargetScope::Region && $target->sales_region_id) {
            return ['type' => 'region', 'id' => (int) $target->sales_region_id];
        }

        return null;
    }

    public function targetContextEntity(): ?array
    {
        foreach ([
            'region-' => 'region',
            'rm-' => 'user',
            'asm-' => 'user',
            'csr-' => 'user',
            'merchandiser-' => 'user',
        ] as $prefix => $type) {
            if (str_starts_with($this->targetContext, $prefix)) {
                return ['type' => $type, 'id' => (int) substr($this->targetContext, strlen($prefix))];
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function entityDetail(): ?array
    {
        if (! $this->detailType || ! $this->detailId) {
            return null;
        }

        [$from, $to] = $this->period();

        if ($this->detailType === 'region') {
            $region = SalesRegion::query()->find($this->detailId);

            abort_unless($region, 404);

            return SalesCommandEntityDetailService::forRegion($region, $this->scope(), $from, $to);
        }

        $user = User::query()->find($this->detailId);

        abort_unless($user, 404);

        return SalesCommandEntityDetailService::forUser($user, $this->scope(), $from, $to);
    }

    private function assertDetailIsVisible(string $type, int $id): void
    {
        $user = auth()->user();
        $scope = $this->scope();

        if ($type === 'region') {
            abort_unless(
                SalesRegion::query()->whereKey($id)->exists()
                    && ($scope->isNational() || $scope->salesRegionId() === $id),
                403,
            );

            return;
        }

        abort_unless($type === 'user', 404);

        $target = User::query()->findOrFail($id);

        $visible = match (true) {
            $target->isCommunitySalesRep() => in_array($id, $scope->csrIds(), true),
            $target->isMerchandiser() => in_array($id, $scope->merchandiserIds(), true),
            $target->isAreaSalesManager() => ! $user->isStateSupervisor() && in_array($id, $scope->asmIds(), true),
            $target->isRegionalManager() => $scope->isNational()
                || ($user->isRegionalManager() && (int) $user->id === $id),
            default => false,
        };

        abort_unless($visible, 403);
    }

    private function canSetTargets(): bool
    {
        return auth()->user()?->canSetSalesTargets() ?? false;
    }

    private function canBulkSetCsrTargets(): bool
    {
        $user = auth()->user();

        return $user && ($user->isHr() || $user->canManageSalesTargets());
    }

    /**
     * @return array<string, string>
     */
    private function targetScopeOptions(): array
    {
        $user = auth()->user();

        if ($user->canManageSalesTargets()) {
            return collect(SalesTargetScope::cases())
                ->mapWithKeys(fn (SalesTargetScope $scope): array => [$scope->value => $scope->getLabel()])
                ->all();
        }

        if ($user->isHr()) {
            return [
                SalesTargetScope::RegionalManager->value => 'Regional Manager',
                SalesTargetScope::Asm->value => 'Area Sales Manager',
                SalesTargetScope::Csr->value => 'CSR',
                SalesTargetScope::Merchandiser->value => 'Merchandiser',
            ];
        }

        if ($user->isRegionalManager()) {
            return [
                SalesTargetScope::State->value => 'State',
                SalesTargetScope::Asm->value => 'Area Sales Manager',
                SalesTargetScope::Merchandiser->value => 'Merchandiser',
            ];
        }

        if ($user->isAreaSalesManager()) {
            return [
                SalesTargetScope::Csr->value => 'CSR',
                SalesTargetScope::Merchandiser->value => 'Merchandiser',
            ];
        }

        if ($user->isStateSupervisor()) {
            return [SalesTargetScope::Merchandiser->value => 'Merchandiser'];
        }

        return [SalesTargetScope::Csr->value => 'CSR'];
    }

    /**
     * @return array<int, string>
     */
    private function targetRegionOptions(): array
    {
        $user = auth()->user();

        return SalesRegion::query()
            ->when($user->isRegionalManager(), fn (Builder $query) => $query->whereKey($user->sales_region_id))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function targetStateOptions(): array
    {
        $user = auth()->user();

        return State::query()
            ->when($user->isRegionalManager(), fn (Builder $query) => $query->where('sales_region_id', $user->sales_region_id))
            ->when($user->isAreaSalesManager(), fn (Builder $query) => $query->whereIn('id', $user->assignedStates()->pluck('states.id')))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function targetUserOptions(?string $scopeType, mixed $stateId = null): array
    {
        $user = auth()->user();

        if ($scopeType === SalesTargetScope::RegionalManager->value) {
            return User::query()
                ->where('role', UserRole::RegionalManager->value)
                ->where('is_active', true)
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all();
        }

        if ($scopeType === SalesTargetScope::Asm->value) {
            return $this->asmQuery()
                ->when($stateId, fn (Builder $query) => $query->whereHas('assignedStates', fn (Builder $query) => $query->whereKey($stateId)))
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all();
        }

        if ($scopeType === SalesTargetScope::Merchandiser->value) {
            return User::query()
                ->where('role', UserRole::Merchandiser->value)
                ->where('is_active', true)
                ->when(
                    ! $user->canManageSalesTargets() && ! $user->isHr(),
                    fn (Builder $query) => $query->whereIn('id', $this->scope()->merchandiserIds() ?: [-1]),
                )
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all();
        }

        return User::query()
            ->where('role', UserRole::CommunitySalesRepresentative->value)
            ->where('is_active', true)
            ->when($user->isRegionalManager(), fn (Builder $query) => $query->whereHas('state', fn (Builder $query) => $query->where('sales_region_id', $user->sales_region_id)))
            ->when($user->isAreaSalesManager(), fn (Builder $query) => $query->where('area_sales_manager_id', $user->id))
            ->when($stateId, fn (Builder $query) => $query->where('state_id', $stateId))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function resolveCsrTargetIds(array $data): array
    {
        $user = auth()->user();
        $regionId = $user->currentSalesRegionId();

        $filterRegionId = filled($data['csr_filter_region_id'] ?? null)
            ? (int) $data['csr_filter_region_id']
            : null;
        $scopeRegionId = $user->isRegionalManager() ? $regionId : null;

        return User::query()
            ->where('role', UserRole::CommunitySalesRepresentative->value)
            ->where('is_active', true)
            ->when(
                $scopeRegionId,
                fn (Builder $query, int $regionId) => $query->whereIn(
                    'state_id',
                    State::query()->where('sales_region_id', $regionId)->select('id'),
                ),
            )
            ->when(
                $user->isAreaSalesManager(),
                fn (Builder $query) => $query->where('area_sales_manager_id', $user->id),
            )
            ->when(
                $filterRegionId,
                fn (Builder $query, int $regionId) => $query->whereIn(
                    'state_id',
                    State::query()->where('sales_region_id', $regionId)->select('id'),
                ),
            )
            ->when(
                filled($data['csr_filter_state_id'] ?? null),
                fn (Builder $query, $filterStateId) => $query->where('state_id', $filterStateId),
            )
            ->when(
                filled($data['csr_filter_asm_id'] ?? null),
                fn (Builder $query, $filterAsmId) => $query->where('area_sales_manager_id', $filterAsmId),
            )
            ->orderBy('name')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function targetFormData(Get $get): array
    {
        return [
            'scope_type' => $get('scope_type'),
            'sales_region_id' => $get('sales_region_id'),
            'state_id' => $get('state_id'),
            'user_id' => $get('user_id'),
            'csr_selection_mode' => $get('csr_selection_mode'),
            'csr_filter_region_id' => $get('csr_filter_region_id'),
            'csr_filter_state_id' => $get('csr_filter_state_id'),
            'csr_filter_asm_id' => $get('csr_filter_asm_id'),
            'period_start' => $get('period_start'),
            'period_end' => $get('period_end'),
        ];
    }

    /**
     * @return Collection<int, SalesTarget>
     */
    private function targetConflictsForFormData(array $data): Collection
    {
        $from = $data['period_start'] ?? null;
        $to = $data['period_end'] ?? null;

        if (blank($from) || blank($to) || blank($data['scope_type'] ?? null)) {
            return collect();
        }

        $scopeType = SalesTargetScope::tryFrom((string) $data['scope_type']);

        if (! $scopeType) {
            return collect();
        }

        if ($scopeType === SalesTargetScope::Csr && ($data['csr_selection_mode'] ?? 'specific') === 'all') {
            return collect($this->resolveCsrTargetIds($data))
                ->flatMap(fn (int $csrId): Collection => SalesTargetService::conflictsFor(
                    SalesTargetScope::Csr,
                    null,
                    null,
                    $csrId,
                    (string) $from,
                    (string) $to,
                ))
                ->unique('id')
                ->values();
        }

        $salesRegionId = filled($data['sales_region_id'] ?? null) ? (int) $data['sales_region_id'] : null;
        $stateId = filled($data['state_id'] ?? null) ? (int) $data['state_id'] : null;
        $userId = filled($data['user_id'] ?? null) ? (int) $data['user_id'] : null;

        if ($scopeType === SalesTargetScope::RegionalManager && $userId) {
            $salesRegionId = User::query()->find($userId)?->currentSalesRegionId();
        }

        $conflicts = SalesTargetService::conflictsFor(
            $scopeType,
            $salesRegionId,
            $stateId,
            $userId,
            (string) $from,
            (string) $to,
        );

        if ($scopeType === SalesTargetScope::RegionalManager && $salesRegionId) {
            $conflicts = $conflicts
                ->merge(SalesTargetService::conflictsFor(
                    SalesTargetScope::Region,
                    $salesRegionId,
                    null,
                    null,
                    (string) $from,
                    (string) $to,
                ))
                ->unique('id')
                ->values();
        }

        return $conflicts;
    }

    private function targetConflictPreview(array $data): ?string
    {
        $conflicts = $this->targetConflictsForFormData($data);

        return $conflicts->isEmpty() ? null : SalesTargetService::conflictMessage($conflicts);
    }

    private function contextTarget(): ?SalesTarget
    {
        [$from, $to] = $this->period();
        $user = auth()->user();
        $scope = $this->scope();

        if ($scope->isNational()) {
            return SalesTargetService::activeFor(SalesTargetScope::National, null, null, null, $from, $to);
        }

        if ($user->isRegionalManager()) {
            return SalesTargetService::activeFor(SalesTargetScope::RegionalManager, $scope->salesRegionId(), null, $user->id, $from, $to)
                ?? SalesTargetService::activeFor(SalesTargetScope::Region, $scope->salesRegionId(), null, null, $from, $to);
        }

        if ($user->isAreaSalesManager()) {
            return SalesTargetService::activeFor(SalesTargetScope::Asm, null, null, $user->id, $from, $to);
        }

        return SalesTargetService::activeFor(SalesTargetScope::State, null, $user->state_id, null, $from, $to);
    }

    private function asmQuery(): Builder
    {
        $user = auth()->user();
        $scope = $this->scope();
        $query = User::query()->where('role', UserRole::AreaSalesManager->value);

        if ($scope->isNational()) {
            return $query;
        }

        if ($user->isRegionalManager()) {
            return $query->where(function (Builder $query) use ($user): void {
                $query->where('regional_manager_id', $user->id)
                    ->orWhereHas('assignedStates', fn (Builder $query) => $query
                        ->where('sales_region_id', $user->sales_region_id));
            });
        }

        if ($user->isAreaSalesManager()) {
            return $query->whereKey($user->id);
        }

        return $query->whereHas('assignedStates', fn (Builder $query) => $query->whereIn('state_id', $scope->stateIds()));
    }

    private function salesQuery(): Builder
    {
        [$from, $to] = $this->period();

        return $this->scope()
            ->applyToSalesRecords(SalesRecord::query())
            ->whereBetween('created_at', [$from, $to])
            ->where('status', '!=', 'rejected');
    }

    /**
     * @param  array<int, int>  $csrIds
     * @return array{weeks: int, expected: int, reported: int, reported_csrs: int, percentage: float, by_csr: array<int, int>}
     */
    private function weeklyCompliance(array $csrIds, Carbon $from, Carbon $to): array
    {
        return SalesComplianceService::weekly($csrIds, $from, $to);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function period(): array
    {
        [$from, $to] = DashboardDateScope::fromSession();

        return [Carbon::parse($from), Carbon::parse($to)];
    }

    public function scope(): SalesScope
    {
        return $this->salesScope ??= SalesScope::for(auth()->user());
    }
}
