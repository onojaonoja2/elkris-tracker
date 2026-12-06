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
use App\Services\SalesTargetService;
use App\Support\DashboardDateScope;
use App\Support\SalesScope;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
    ];

    protected string $view = 'filament.pages.sales-command';

    public string $tab = 'overview';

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
                'targets' => 'Targets',
            ];
        }

        if ($user->isAreaSalesManager()) {
            return [
                'overview' => 'Area Overview',
                'csrs' => 'My CSRs',
                'merchandisers' => 'My Merchandisers',
                'compliance' => 'Compliance',
                'targets' => 'Targets',
            ];
        }

        return [
            'overview' => 'State Overview',
            'csrs' => 'CSRs',
            'merchandisers' => 'Merchandisers',
            'compliance' => 'Compliance',
        ];
    }

    public function setTab(string $tab): void
    {
        if (array_key_exists($tab, $this->tabs())) {
            $this->tab = $tab;
        }
    }

    /**
     * @return array<string, float|int|null>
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
            'stock_units' => (int) AgentStock::query()->whereIn('user_id', $scope->csrIds())->sum('quantity'),
            'pending_targets' => $this->targetRows()->where('status', SalesTargetStatus::PendingApproval)->count(),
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

        return SalesRegion::query()
            ->when(! $scope->isNational() && $scope->salesRegionId(), fn (Builder $query) => $query->whereKey($scope->salesRegionId()))
            ->orderBy('name')
            ->get()
            ->map(function (SalesRegion $region) use ($from, $to): object {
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
                    'name' => $region->name,
                    'records' => $records,
                    'actual' => $actual,
                    'target' => $target ? (float) $target->target_amount : null,
                    'attainment' => $target && (float) $target->target_amount > 0
                        ? round($actual / (float) $target->target_amount * 100, 1)
                        : null,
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

        return $scope->applyToStates(State::query())
            ->with('salesRegion')
            ->orderBy('name')
            ->get()
            ->map(function (State $state) use ($from, $to): object {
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

        return $this->asmQuery()
            ->with(['assignedStates', 'regionalManager'])
            ->orderBy('name')
            ->get()
            ->map(function (User $asm) use ($from, $to): object {
                $base = $this->salesQuery()->where('area_sales_manager_id', $asm->id);
                $actual = (float) (clone $base)->sum('total_value');
                $records = (clone $base)->count();
                $csrs = $asm->csrs()
                    ->where('role', UserRole::CommunitySalesRepresentative->value)
                    ->where('is_active', true)
                    ->count();
                $target = SalesTargetService::activeFor(SalesTargetScope::Asm, null, null, $asm->id, $from, $to);

                return (object) [
                    'name' => $asm->name,
                    'region' => $asm->regionalManager?->name ?? '-',
                    'states' => $asm->assignedStates->pluck('name')->implode(', ') ?: '-',
                    'csrs' => $csrs,
                    'records' => $records,
                    'actual' => $actual,
                    'target' => $target ? (float) $target->target_amount : null,
                    'attainment' => $target && (float) $target->target_amount > 0
                        ? round($actual / (float) $target->target_amount * 100, 1)
                        : null,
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

        return $scope->applyToUsers(User::query()->where('role', UserRole::CommunitySalesRepresentative->value))
            ->with(['state', 'areaSalesManager'])
            ->orderBy('name')
            ->get()
            ->map(function (User $csr) use ($from, $to): object {
                $base = $this->salesQuery()->where('agent_id', $csr->id);
                $actual = (float) (clone $base)->sum('total_value');
                $records = (clone $base)->count();
                $weekly = $this->weeklyCompliance([(int) $csr->id], $from, $to);
                $target = SalesTargetService::activeFor(SalesTargetScope::Csr, null, null, $csr->id, $from, $to);

                return (object) [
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
                    'reporting' => $weekly['reported'] > 0 ? 'Yes' : 'No',
                    'weeks_reported' => $weekly['by_csr'][$csr->id] ?? 0,
                    'weeks_expected' => $weekly['weeks'],
                    'compliance' => $weekly['percentage'],
                ];
            });
    }

    /**
     * @return Collection<int, object>
     */
    public function merchandiserRows(): Collection
    {
        $merchandiserIds = $this->scope()->merchandiserIds();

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

        return User::query()
            ->where('role', UserRole::Merchandiser->value)
            ->whereIn('id', $merchandiserIds)
            ->with(['state', 'lga', 'distributor', 'merchandiserTeamLead'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $merchandiser): object => (object) [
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
            ]);
    }

    /**
     * @return Collection<int, object>
     */
    public function stockRows(): Collection
    {
        $scope = $this->scope();

        return User::query()
            ->where('role', UserRole::CommunitySalesRepresentative->value)
            ->whereIn('id', $scope->csrIds())
            ->with('state')
            ->orderBy('name')
            ->get()
            ->map(fn (User $csr): object => (object) [
                'name' => $csr->name,
                'state' => $csr->state?->name ?? '-',
                'stock_units' => (int) AgentStock::query()->where('user_id', $csr->id)->sum('quantity'),
                'status' => $csr->is_active ? 'Active' : 'Inactive',
            ]);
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
     * @return Collection<int, SalesTarget>
     */
    public function targetRows(): Collection
    {
        [$from, $to] = $this->period();
        $scope = $this->scope();

        $query = SalesTarget::query()->forPeriod($from, $to);

        if (! $scope->isNational()) {
            $query->where(function (Builder $query) use ($scope): void {
                if ($scope->salesRegionId()) {
                    $query->orWhere('sales_region_id', $scope->salesRegionId());
                }

                if ($scope->stateIds() !== []) {
                    $query->orWhereIn('state_id', $scope->stateIds());
                }

                $ids = array_merge($scope->asmIds(), $scope->csrIds());

                if ($ids !== []) {
                    $query->orWhereIn('user_id', $ids);
                }
            });
        }

        return $query->orderByDesc('period_start')->orderByDesc('id')->get();
    }

    /**
     * @return Collection<int, SalesTarget>
     */
    public function pendingTargets(): Collection
    {
        if (! auth()->user()?->canApproveSalesTargets()) {
            return collect();
        }

        return SalesTarget::query()
            ->pendingApproval()
            ->with(['salesRegion', 'state', 'user', 'creator'])
            ->orderBy('period_start')
            ->get();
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
            $this->getExportAction(),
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
                Select::make('user_id')
                    ->label('Person')
                    ->options(fn (Get $get): array => $this->targetUserOptions($get('scope_type'), $get('state_id')))
                    ->searchable()
                    ->visible(fn (Get $get): bool => in_array($get('scope_type'), [SalesTargetScope::Asm->value, SalesTargetScope::Csr->value], true))
                    ->required(fn (Get $get): bool => in_array($get('scope_type'), [SalesTargetScope::Asm->value, SalesTargetScope::Csr->value], true)),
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
                Textarea::make('notes')
                    ->rows(2)
                    ->columnSpanFull(),
            ])
            ->action(function (array $data): void {
                try {
                    SalesTargetService::create($data, auth()->user());
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Target could not be set')
                        ->body(collect($exception->errors())->flatten()->implode(' '))->send();

                    return;
                }

                Notification::make()->success()->title('Target saved')->send();
            })
            ->modalHeading('Set Sales Target');
    }

    private function getExportAction(): Action
    {
        return Action::make('exportSalesCommand')
            ->label('Export')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->action(fn (): StreamedResponse => $this->export());
    }

    private function export(): StreamedResponse
    {
        [$rows, $filename] = match ($this->tab) {
            'regions' => [$this->exportRows($this->regionRows()), 'sales-regions'],
            'asms' => [$this->exportRows($this->asmRows()), 'sales-asms'],
            'csrs', 'compliance' => [$this->exportRows($this->csrRows()), 'sales-csrs'],
            'merchandisers' => [$this->exportRows($this->merchandiserRows()), 'sales-merchandisers'],
            'stock' => [$this->exportRows($this->stockRows()), 'sales-stock'],
            'targets' => [$this->exportRows($this->targetRows()), 'sales-targets'],
            default => [$this->exportRows($this->stateRows()), 'sales-states'],
        };

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');

            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename.'-'.now()->format('Ymd_His').'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array<int, array<int, mixed>>
     */
    private function exportRows(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [['No data']];
        }

        $first = $rows->first();
        $isModel = $first instanceof Model;
        $headers = $isModel ? array_keys($first->getAttributes()) : array_keys((array) $first);
        $export = [array_map(fn (string $header): string => ucfirst(str_replace('_', ' ', $header)), $headers)];

        foreach ($rows as $row) {
            $values = $isModel ? $row->getAttributes() : (array) $row;

            $export[] = array_map(function (mixed $value): mixed {
                if ($value instanceof \BackedEnum) {
                    return $value->value;
                }

                if ($value instanceof \DateTimeInterface) {
                    return $value->format('d/m/Y H:i');
                }

                if (is_array($value)) {
                    return json_encode($value);
                }

                return $value;
            }, array_values($values));
        }

        return $export;
    }

    private function canSetTargets(): bool
    {
        $user = auth()->user();

        return $user && ($user->canManageSalesTargets() || $user->isRegionalManager() || $user->isAreaSalesManager());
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

        if ($user->isRegionalManager()) {
            return [
                SalesTargetScope::State->value => 'State',
                SalesTargetScope::Asm->value => 'Area Sales Manager',
            ];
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

        if ($scopeType === SalesTargetScope::Asm->value) {
            return $this->asmQuery()
                ->when($stateId, fn (Builder $query) => $query->whereHas('assignedStates', fn (Builder $query) => $query->whereKey($stateId)))
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all();
        }

        return User::query()
            ->where('role', UserRole::CommunitySalesRepresentative->value)
            ->when($user->isRegionalManager(), fn (Builder $query) => $query->whereHas('state', fn (Builder $query) => $query->where('sales_region_id', $user->sales_region_id)))
            ->when($user->isAreaSalesManager(), fn (Builder $query) => $query->where('area_sales_manager_id', $user->id))
            ->when($stateId, fn (Builder $query) => $query->where('state_id', $stateId))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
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
            return SalesTargetService::activeFor(SalesTargetScope::Region, $scope->salesRegionId(), null, null, $from, $to);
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
        $weeks = $this->weeksInPeriod($from, $to);
        $activeIds = User::query()
            ->whereIn('id', $csrIds)
            ->where('role', UserRole::CommunitySalesRepresentative->value)
            ->active()
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $expected = count($activeIds) * $weeks;

        if ($activeIds === [] || $weeks === 0) {
            return [
                'weeks' => $weeks,
                'expected' => 0,
                'reported' => 0,
                'reported_csrs' => 0,
                'percentage' => 0.0,
                'by_csr' => [],
            ];
        }

        $records = SalesRecord::query()
            ->whereIn('agent_id', $activeIds)
            ->whereBetween('created_at', [$from, $to])
            ->where('status', '!=', 'rejected')
            ->get(['agent_id', 'created_at']);

        $pairs = $records
            ->map(fn (SalesRecord $record): string => $record->agent_id.'|'.$record->created_at->copy()->startOfWeek()->toDateString())
            ->unique();

        $byCsr = $records
            ->groupBy('agent_id')
            ->map(fn (Collection $rows): int => $rows
                ->map(fn (SalesRecord $record): string => $record->created_at->copy()->startOfWeek()->toDateString())
                ->unique()
                ->count())
            ->all();

        $reported = $pairs->count();

        return [
            'weeks' => $weeks,
            'expected' => $expected,
            'reported' => $reported,
            'reported_csrs' => count($byCsr),
            'percentage' => $expected > 0 ? round($reported / $expected * 100, 1) : 0.0,
            'by_csr' => $byCsr,
        ];
    }

    private function weeksInPeriod(Carbon $from, Carbon $to): int
    {
        if ($to->lt($from)) {
            return 0;
        }

        $weeks = 0;
        $cursor = $from->copy()->startOfWeek();
        $end = $to->copy()->endOfWeek();

        while ($cursor->lte($end) && $weeks < 104) {
            $weeks++;
            $cursor->addWeek();
        }

        return $weeks;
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
