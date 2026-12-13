<?php

namespace App\Services;

use App\Enums\SalesTargetScope;
use App\Enums\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\AgentStock;
use App\Models\Customer;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\SalesRegion;
use App\Models\SalesTarget;
use App\Models\User;
use App\Support\SalesScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SalesCommandEntityDetailService
{
    /**
     * @return array<string, mixed>
     */
    public static function forUser(User $user, SalesScope $scope, Carbon $from, Carbon $to): array
    {
        if ($user->isCommunitySalesRep()) {
            return self::csrDetail($user, $scope, $from, $to);
        }

        if ($user->isMerchandiser()) {
            return self::merchandiserDetail($user, $scope, $from, $to);
        }

        if ($user->isAreaSalesManager()) {
            return self::asmDetail($user, $scope, $from, $to);
        }

        if ($user->isRegionalManager()) {
            return self::regionalManagerDetail($user, $scope, $from, $to);
        }

        return self::baseDetail($user->name, 'User', null, null);
    }

    /**
     * @return array<string, mixed>
     */
    public static function forRegion(SalesRegion $region, SalesScope $scope, Carbon $from, Carbon $to): array
    {
        $regionalManager = self::regionalManagerForRegion($region);
        $detail = self::regionDetail($region, $scope, $from, $to);

        $detail['type'] = 'Region';
        $detail['name'] = $region->name;
        $detail['status'] = null;
        $detail['location'] = $region->name;
        $detail['phone'] = null;
        $detail['email'] = null;
        $detail['profile_url'] = null;
        $detail['meta'] = array_filter([
            'Regional Manager' => $regionalManager?->name,
            'States' => $region->states()->orderBy('name')->pluck('name')->implode(', ') ?: null,
        ]);

        return $detail;
    }

    /**
     * @return array<string, mixed>
     */
    private static function csrDetail(User $csr, SalesScope $scope, Carbon $from, Carbon $to): array
    {
        $sales = self::salesSummary(
            self::salesQuery($scope, $from, $to)->where('agent_id', $csr->id),
        );
        $stock = self::stockSummary([(int) $csr->id]);
        $target = SalesTargetService::activeFor(
            SalesTargetScope::Csr,
            null,
            null,
            (int) $csr->id,
            $from->toDateString(),
            $to->toDateString(),
        );
        $attainment = self::attainment($sales['value'], $target);
        $progress = self::progress(SalesTargetScope::Csr, 'user_id', 'agent_id', (int) $csr->id);
        $compliance = SalesComplianceService::weekly([(int) $csr->id], $from, $to);
        $weeksReported = (int) ($compliance['by_csr'][$csr->id] ?? 0);
        $weeksExpected = (int) $compliance['weeks'];
        $compliancePercentage = $weeksExpected > 0
            ? round($weeksReported / $weeksExpected * 100, 1)
            : 0.0;
        $customers = Customer::query()->where('agent_id', $csr->id)->count();

        $detail = self::baseDetail(
            $csr->name,
            'Community Sales Representative',
            $csr->is_active ? 'Active' : 'Inactive',
            self::location($csr),
        );

        $detail['phone'] = $csr->phone;
        $detail['email'] = $csr->email;
        $detail['profile_url'] = UserResource::canEditRecord($csr)
            ? UserResource::getUrl('edit', ['record' => $csr])
            : null;
        $detail['meta'] = array_filter([
            'ASM' => $csr->areaSalesManager?->name ?? 'Unassigned',
            'Region' => $csr->state?->salesRegion?->name,
            'State' => $csr->state?->name,
            'Cities' => implode(', ', $csr->assigned_cities ?? []) ?: null,
        ]);
        $detail['metrics'] = [
            self::metric('Sales (selected period)', self::money($sales['value']), $sales['count'].' records', 'primary'),
            self::metric('Stock on hand', number_format($stock['total']).' units', count($stock['items']).' products', 'gray'),
            self::metric('Target (selected period)', $target ? self::money((float) $target->target_amount) : 'No target', $target?->period_type->getLabel(), 'warning'),
            self::metric('Attainment', self::percent($attainment), 'Selected period', self::attainmentTone($attainment)),
            self::metric('Customers', number_format($customers), 'Assigned customers', 'gray'),
            self::metric('Weekly compliance', $weeksReported.' / '.$weeksExpected.' weeks', self::percent($compliancePercentage), $compliancePercentage >= 80 ? 'success' : 'warning'),
        ];
        $detail['progress'] = $progress;
        $detail['compliance'] = [
            'weeks_reported' => $weeksReported,
            'weeks_expected' => $weeksExpected,
            'percentage' => $compliancePercentage,
        ];
        $detail['stock_total'] = $stock['total'];
        $detail['stock_items'] = $stock['items'];
        $detail['recent_sales'] = self::recentSales(
            self::salesQuery($scope, $from, $to)->where('agent_id', $csr->id),
        );

        return $detail;
    }

    /**
     * @return array<string, mixed>
     */
    private static function merchandiserDetail(User $merchandiser, SalesScope $scope, Carbon $from, Carbon $to): array
    {
        $sales = self::salesSummary(
            self::salesQuery($scope, $from, $to)->where('agent_id', $merchandiser->id),
        );
        $approvedSales = self::salesSummary(
            SalesRecord::query()
                ->where('agent_id', $merchandiser->id)
                ->where('status', 'approved'),
        );
        $stock = self::stockSummary([(int) $merchandiser->id]);
        $target = SalesTargetService::activeFor(
            SalesTargetScope::Merchandiser,
            null,
            null,
            (int) $merchandiser->id,
            $from->toDateString(),
            $to->toDateString(),
        );
        $attainment = self::attainment($sales['value'], $target);
        $progress = self::progress(SalesTargetScope::Merchandiser, 'user_id', 'agent_id', (int) $merchandiser->id);
        $customers = Customer::query()->where('agent_id', $merchandiser->id)->count();

        $detail = self::baseDetail(
            $merchandiser->name,
            'Merchandiser',
            $merchandiser->is_active ? 'Active' : 'Suspended',
            self::location($merchandiser),
        );

        $detail['phone'] = $merchandiser->phone;
        $detail['email'] = $merchandiser->email;
        $detail['profile_url'] = UserResource::canEditRecord($merchandiser)
            ? UserResource::getUrl('edit', ['record' => $merchandiser])
            : null;
        $detail['meta'] = array_filter([
            'Assignment' => $merchandiser->merchandiserAssignmentType() ?? 'Unassigned',
            'Assigned To' => $merchandiser->merchandiserAssignmentName() ?? 'Unassigned',
            'Region' => $merchandiser->state?->salesRegion?->name,
            'State' => $merchandiser->state?->name,
            'LGA' => $merchandiser->lga?->name,
            'Cities' => implode(', ', $merchandiser->assigned_cities ?? []) ?: null,
        ]);
        $detail['metrics'] = [
            self::metric('Sales (selected period)', self::money($sales['value']), $sales['count'].' records', 'primary'),
            self::metric('Approved sales (all time)', self::money($approvedSales['value']), $approvedSales['count'].' records', 'gray'),
            self::metric('Stock on hand', number_format($stock['total']).' units', count($stock['items']).' products', 'gray'),
            self::metric('Target (selected period)', $target ? self::money((float) $target->target_amount) : 'No target', $target?->period_type->getLabel(), 'warning'),
            self::metric('Attainment', self::percent($attainment), 'Selected period', self::attainmentTone($attainment)),
            self::metric('Customers', number_format($customers), 'Assigned customers', 'gray'),
        ];
        $detail['progress'] = $progress;
        $detail['stock_total'] = $stock['total'];
        $detail['stock_items'] = $stock['items'];
        $detail['recent_sales'] = self::recentSales(
            self::salesQuery($scope, $from, $to)->where('agent_id', $merchandiser->id),
        );

        return $detail;
    }

    /**
     * @return array<string, mixed>
     */
    private static function asmDetail(User $asm, SalesScope $scope, Carbon $from, Carbon $to): array
    {
        $csrIds = self::visibleIds(
            User::query()
                ->where('role', UserRole::CommunitySalesRepresentative->value)
                ->where('area_sales_manager_id', $asm->id)
                ->pluck('id')
                ->all(),
            $scope->csrIds(),
        );

        $stateIds = $asm->assignedStates()->pluck('states.id')->all();

        $merchandiserIds = self::visibleIds(
            User::query()
                ->where('role', UserRole::Merchandiser->value)
                ->whereIn('state_id', $stateIds)
                ->pluck('id')
                ->all(),
            $scope->merchandiserIds(),
        );

        $teamAgentIds = array_values(array_unique([...$csrIds, ...$merchandiserIds]));
        $sales = self::salesSummary(
            self::salesQuery($scope, $from, $to)->where('area_sales_manager_id', $asm->id),
        );
        $stock = self::stockSummary($teamAgentIds);
        $customers = Customer::query()->whereIn('agent_id', $teamAgentIds)->count();
        $target = SalesTargetService::activeFor(
            SalesTargetScope::Asm,
            null,
            null,
            (int) $asm->id,
            $from->toDateString(),
            $to->toDateString(),
        );
        $attainment = self::attainment($sales['value'], $target);
        $progress = self::progress(SalesTargetScope::Asm, 'user_id', 'area_sales_manager_id', (int) $asm->id);
        $compliance = SalesComplianceService::weekly($csrIds, $from, $to);
        $team = self::csrTeam($csrIds, $scope, $from, $to);

        $detail = self::baseDetail(
            $asm->name,
            'Area Sales Manager',
            $asm->is_active ? 'Active' : 'Inactive',
            $asm->assignedStates->pluck('name')->implode(', ') ?: null,
        );

        $detail['phone'] = $asm->phone;
        $detail['email'] = $asm->email;
        $detail['profile_url'] = UserResource::canEditRecord($asm)
            ? UserResource::getUrl('edit', ['record' => $asm])
            : null;
        $detail['meta'] = array_filter([
            'Reports To' => $asm->regionalManager?->name,
            'States' => $asm->assignedStates->pluck('name')->implode(', ') ?: null,
            'Active CSRs' => (string) count($csrIds),
            'Merchandisers' => (string) count($merchandiserIds),
        ]);
        $detail['metrics'] = [
            self::metric('Team sales (selected period)', self::money($sales['value']), $sales['count'].' records', 'primary'),
            self::metric('Team stock', number_format($stock['total']).' units', count($stock['items']).' products', 'gray'),
            self::metric('Target (selected period)', $target ? self::money((float) $target->target_amount) : 'No target', $target?->period_type->getLabel(), 'warning'),
            self::metric('Attainment', self::percent($attainment), 'Selected period', self::attainmentTone($attainment)),
            self::metric('Customers', number_format($customers), 'Across team', 'gray'),
            self::metric('Weekly compliance', $compliance['reported'].' / '.$compliance['expected'].' weeks', self::percent($compliance['percentage']), $compliance['percentage'] >= 80 ? 'success' : 'warning'),
        ];
        $detail['progress'] = $progress;
        $detail['compliance'] = [
            'weeks_reported' => (int) $compliance['reported'],
            'weeks_expected' => (int) $compliance['expected'],
            'percentage' => (float) $compliance['percentage'],
        ];
        $detail['stock_total'] = $stock['total'];
        $detail['stock_items'] = $stock['items'];
        $detail['recent_sales'] = self::recentSales(
            self::salesQuery($scope, $from, $to)->where('area_sales_manager_id', $asm->id),
        );
        $detail['team'] = $team;

        return $detail;
    }

    /**
     * @return array<string, mixed>
     */
    private static function regionalManagerDetail(User $manager, SalesScope $scope, Carbon $from, Carbon $to): array
    {
        $regionId = $manager->currentSalesRegionId();

        if ($regionId === null) {
            $detail = self::baseDetail($manager->name, 'Regional Manager', $manager->is_active ? 'Active' : 'Inactive', null);
            $detail['phone'] = $manager->phone;
            $detail['email'] = $manager->email;
            $detail['profile_url'] = UserResource::canEditRecord($manager)
                ? UserResource::getUrl('edit', ['record' => $manager])
                : null;

            return $detail;
        }

        $region = SalesRegion::query()->find($regionId);

        if (! $region) {
            return self::baseDetail($manager->name, 'Regional Manager', $manager->is_active ? 'Active' : 'Inactive', null);
        }

        $detail = self::regionDetail($region, $scope, $from, $to);

        $regionalTarget = SalesTargetService::activeFor(
            SalesTargetScope::RegionalManager,
            $region->id,
            null,
            (int) $manager->id,
            $from->toDateString(),
            $to->toDateString(),
        );

        if ($regionalTarget) {
            $sales = self::salesSummary(
                self::salesQuery($scope, $from, $to)->where('sales_region_id', $region->id),
            );
            $attainment = self::attainment($sales['value'], $regionalTarget);

            $detail['metrics'][2] = self::metric(
                'Target (selected period)',
                self::money((float) $regionalTarget->target_amount),
                $regionalTarget->period_type->getLabel(),
                'warning',
            );
            $detail['metrics'][3] = self::metric(
                'Attainment',
                self::percent($attainment),
                'Selected period',
                self::attainmentTone($attainment),
            );
            $detail['progress'] = self::progress(
                SalesTargetScope::RegionalManager,
                'sales_region_id',
                'sales_region_id',
                (int) $region->id,
            );
        }

        $detail['type'] = 'Regional Manager';
        $detail['name'] = $manager->name;
        $detail['status'] = $manager->is_active ? 'Active' : 'Inactive';
        $detail['location'] = $region->name;
        $detail['phone'] = $manager->phone;
        $detail['email'] = $manager->email;
        $detail['profile_url'] = UserResource::canEditRecord($manager)
            ? UserResource::getUrl('edit', ['record' => $manager])
            : null;
        $detail['meta'] = array_filter([
            'Region' => $region->name,
            ...$detail['meta'],
            'States' => $region->states()->orderBy('name')->pluck('name')->implode(', ') ?: null,
        ]);

        return $detail;
    }

    /**
     * @return array<string, mixed>
     */
    private static function regionDetail(SalesRegion $region, SalesScope $scope, Carbon $from, Carbon $to): array
    {
        $regionalManagerIds = User::query()
            ->where('role', UserRole::RegionalManager->value)
            ->where(function (Builder $query) use ($region): void {
                $query->where('sales_region_id', $region->id)
                    ->orWhereHas('state', fn (Builder $query): Builder => $query
                        ->where('sales_region_id', $region->id));
            })
            ->pluck('id')
            ->all();

        $asmIds = self::visibleIds(
            User::query()
                ->where('role', UserRole::AreaSalesManager->value)
                ->where(function (Builder $query) use ($region, $regionalManagerIds): void {
                    if ($regionalManagerIds !== []) {
                        $query->whereIn('regional_manager_id', $regionalManagerIds);
                    }

                    $query->orWhereHas('assignedStates', fn (Builder $query) => $query
                        ->where('sales_region_id', $region->id));
                })
                ->pluck('id')
                ->all(),
            $scope->asmIds(),
        );

        $csrIds = self::visibleIds(
            User::query()
                ->where('role', UserRole::CommunitySalesRepresentative->value)
                ->whereHas('state', fn (Builder $query) => $query->where('sales_region_id', $region->id))
                ->pluck('id')
                ->all(),
            $scope->csrIds(),
        );

        $merchandiserIds = self::visibleIds(
            User::query()
                ->where('role', UserRole::Merchandiser->value)
                ->whereHas('state', fn (Builder $query) => $query->where('sales_region_id', $region->id))
                ->pluck('id')
                ->all(),
            $scope->merchandiserIds(),
        );

        $teamAgentIds = array_values(array_unique([...$csrIds, ...$merchandiserIds]));
        $sales = self::salesSummary(
            self::salesQuery($scope, $from, $to)->where('sales_region_id', $region->id),
        );
        $stock = self::stockSummary($teamAgentIds);
        $customers = Customer::query()->whereIn('agent_id', $teamAgentIds)->count();
        $target = SalesTargetService::activeFor(
            SalesTargetScope::Region,
            $region->id,
            null,
            null,
            $from->toDateString(),
            $to->toDateString(),
        );
        $attainment = self::attainment($sales['value'], $target);
        $progress = self::progress(SalesTargetScope::Region, 'sales_region_id', 'sales_region_id', (int) $region->id);
        $compliance = SalesComplianceService::weekly($csrIds, $from, $to);
        $team = self::asmTeam($asmIds, $scope, $from, $to);

        $detail = self::baseDetail($region->name, 'Region', null, $region->name);
        $detail['meta'] = array_filter([
            'ASMs' => (string) count($asmIds),
            'Active CSRs' => (string) count($csrIds),
            'Merchandisers' => (string) count($merchandiserIds),
        ]);
        $detail['metrics'] = [
            self::metric('Team sales (selected period)', self::money($sales['value']), $sales['count'].' records', 'primary'),
            self::metric('Team stock', number_format($stock['total']).' units', count($stock['items']).' products', 'gray'),
            self::metric('Target (selected period)', $target ? self::money((float) $target->target_amount) : 'No target', $target?->period_type->getLabel(), 'warning'),
            self::metric('Attainment', self::percent($attainment), 'Selected period', self::attainmentTone($attainment)),
            self::metric('Customers', number_format($customers), 'Across region', 'gray'),
            self::metric('Weekly compliance', $compliance['reported'].' / '.$compliance['expected'].' weeks', self::percent($compliance['percentage']), $compliance['percentage'] >= 80 ? 'success' : 'warning'),
        ];
        $detail['progress'] = $progress;
        $detail['compliance'] = [
            'weeks_reported' => (int) $compliance['reported'],
            'weeks_expected' => (int) $compliance['expected'],
            'percentage' => (float) $compliance['percentage'],
        ];
        $detail['stock_total'] = $stock['total'];
        $detail['stock_items'] = $stock['items'];
        $detail['recent_sales'] = self::recentSales(
            self::salesQuery($scope, $from, $to)->where('sales_region_id', $region->id),
        );
        $detail['team'] = $team;

        return $detail;
    }

    /**
     * @param  array<int, int>  $csrIds
     * @return array{kind: string, title: string, rows: array<int, array<string, mixed>>}
     */
    private static function csrTeam(array $csrIds, SalesScope $scope, Carbon $from, Carbon $to): array
    {
        if ($csrIds === []) {
            return ['kind' => 'csr', 'title' => 'CSRs', 'rows' => []];
        }

        $csrs = User::query()
            ->whereIn('id', $csrIds)
            ->with('state')
            ->orderBy('name')
            ->get();

        $sales = self::salesByAgent($csrIds, $scope, $from, $to);
        $stock = self::stockByUser($csrIds);
        $customers = Customer::query()
            ->whereIn('agent_id', $csrIds)
            ->selectRaw('agent_id, COUNT(*) as aggregate')
            ->groupBy('agent_id')
            ->pluck('aggregate', 'agent_id');
        $targets = SalesTargetProgressService::currentMonthTargets(SalesTargetScope::Csr->value, 'user_id', $csrIds);
        $actuals = SalesTargetProgressService::actualsByDimension('agent_id', $csrIds);
        $compliance = SalesComplianceService::weekly($csrIds, $from, $to);

        $rows = $csrs->map(function (User $csr) use ($sales, $stock, $customers, $targets, $actuals, $compliance): array {
            $progress = SalesTargetProgressService::progress($targets->get($csr->id), [
                'daily' => (float) ($actuals['daily'][$csr->id] ?? 0),
                'weekly' => (float) ($actuals['weekly'][$csr->id] ?? 0),
                'monthly' => (float) ($actuals['monthly'][$csr->id] ?? 0),
            ]);
            $weeksReported = (int) ($compliance['by_csr'][$csr->id] ?? 0);
            $weeksExpected = (int) $compliance['weeks'];

            return [
                'id' => (int) $csr->id,
                'name' => $csr->name,
                'role' => 'CSR',
                'location' => $csr->state?->name ?? '-',
                'sales' => (float) ($sales[$csr->id]['value'] ?? 0),
                'stock' => (int) ($stock[$csr->id] ?? 0),
                'attainment' => $progress['monthly']->percentage ?? null,
                'compliance' => $weeksExpected > 0 ? round($weeksReported / $weeksExpected * 100, 1) : 0.0,
                'customers' => (int) ($customers[$csr->id] ?? 0),
            ];
        })->all();

        return ['kind' => 'csr', 'title' => 'CSRs', 'rows' => $rows];
    }

    /**
     * @param  array<int, int>  $asmIds
     * @return array{kind: string, title: string, rows: array<int, array<string, mixed>>}
     */
    private static function asmTeam(array $asmIds, SalesScope $scope, Carbon $from, Carbon $to): array
    {
        if ($asmIds === []) {
            return ['kind' => 'asm', 'title' => 'ASMs', 'rows' => []];
        }

        $asms = User::query()
            ->whereIn('id', $asmIds)
            ->with('assignedStates')
            ->orderBy('name')
            ->get();

        $csrIdsByAsm = User::query()
            ->where('role', UserRole::CommunitySalesRepresentative->value)
            ->whereIn('area_sales_manager_id', $asmIds)
            ->get(['id', 'area_sales_manager_id'])
            ->groupBy('area_sales_manager_id')
            ->map(fn (Collection $rows): array => $rows->pluck('id')->map(fn ($id): int => (int) $id)->all());

        $allCsrIds = $csrIdsByAsm->flatten()->map(fn ($id): int => (int) $id)->all();
        $stock = self::stockByUser($allCsrIds);
        $sales = self::salesByAsm($asmIds, $scope, $from, $to);
        $targets = SalesTargetProgressService::currentMonthTargets(SalesTargetScope::Asm->value, 'user_id', $asmIds);
        $actuals = SalesTargetProgressService::actualsByDimension('area_sales_manager_id', $asmIds);
        $compliance = SalesComplianceService::weekly($allCsrIds, $from, $to);

        $rows = $asms->map(function (User $asm) use ($csrIdsByAsm, $stock, $sales, $targets, $actuals, $compliance): array {
            $progress = SalesTargetProgressService::progress($targets->get($asm->id), [
                'daily' => (float) ($actuals['daily'][$asm->id] ?? 0),
                'weekly' => (float) ($actuals['weekly'][$asm->id] ?? 0),
                'monthly' => (float) ($actuals['monthly'][$asm->id] ?? 0),
            ]);
            $csrIds = $csrIdsByAsm->get($asm->id, []);
            $teamReported = collect($csrIds)->sum(fn (int $csrId): int => (int) ($compliance['by_csr'][$csrId] ?? 0));

            return [
                'id' => (int) $asm->id,
                'name' => $asm->name,
                'role' => 'ASM',
                'location' => $asm->assignedStates->pluck('name')->implode(', ') ?: '-',
                'sales' => (float) ($sales[$asm->id] ?? 0),
                'stock' => collect($csrIds)->sum(fn (int $csrId): int => (int) ($stock[$csrId] ?? 0)),
                'attainment' => $progress['monthly']->percentage ?? null,
                'compliance' => count($csrIds) > 0 && $compliance['weeks'] > 0
                    ? round($teamReported / (count($csrIds) * $compliance['weeks']) * 100, 1)
                    : 0.0,
                'csrs' => count($csrIds),
            ];
        })->all();

        return ['kind' => 'asm', 'title' => 'ASMs', 'rows' => $rows];
    }

    /**
     * @return array<int, array{value: float, count: int}>
     */
    private static function salesByAgent(array $agentIds, SalesScope $scope, Carbon $from, Carbon $to): array
    {
        return self::salesQuery($scope, $from, $to)
            ->whereIn('agent_id', $agentIds)
            ->groupBy('agent_id')
            ->selectRaw('agent_id, COALESCE(SUM(total_value), 0) as value, COUNT(*) as records')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                (int) $row->agent_id => ['value' => (float) $row->value, 'count' => (int) $row->records],
            ])
            ->all();
    }

    /**
     * @return array<int, float>
     */
    private static function salesByAsm(array $asmIds, SalesScope $scope, Carbon $from, Carbon $to): array
    {
        return self::salesQuery($scope, $from, $to)
            ->whereIn('area_sales_manager_id', $asmIds)
            ->groupBy('area_sales_manager_id')
            ->selectRaw('area_sales_manager_id, COALESCE(SUM(total_value), 0) as value')
            ->pluck('value', 'area_sales_manager_id')
            ->map(fn ($value): float => (float) $value)
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private static function stockByUser(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return AgentStock::query()
            ->whereIn('user_id', $userIds)
            ->selectRaw('user_id, COALESCE(SUM(quantity), 0) as aggregate')
            ->groupBy('user_id')
            ->pluck('aggregate', 'user_id')
            ->map(fn ($value): int => (int) $value)
            ->all();
    }

    /**
     * @return array{total: int, items: array<int, array{product: string, grammage: string, quantity: int}>}
     */
    private static function stockSummary(array $userIds): array
    {
        if ($userIds === []) {
            return ['total' => 0, 'items' => []];
        }

        $items = AgentStock::query()
            ->whereIn('user_id', $userIds)
            ->where('quantity', '>', 0)
            ->with('productType')
            ->orderBy('product_name')
            ->orderBy('grammage')
            ->get();

        $groupedItems = $items
            ->groupBy(fn (AgentStock $item): string => $item->product_name.'|'.$item->grammage)
            ->map(function (Collection $rows): array {
                /** @var AgentStock $first */
                $first = $rows->first();

                return [
                    'product' => $first->product_name,
                    'grammage' => ProductType::formatGrammage($first->productType, (int) $first->grammage),
                    'quantity' => (int) $rows->sum('quantity'),
                ];
            })
            ->values()
            ->all();

        return [
            'total' => (int) $items->sum('quantity'),
            'items' => $groupedItems,
        ];
    }

    /**
     * @return array{value: float, count: int}
     */
    private static function salesSummary(Builder $query): array
    {
        return [
            'value' => (float) (clone $query)->sum('total_value'),
            'count' => (clone $query)->count(),
        ];
    }

    /**
     * @return array<int, array{date: string, customer: string, value: float, status: string}>
     */
    private static function recentSales(Builder $query): array
    {
        return $query
            ->with('customer')
            ->latest('created_at')
            ->limit(8)
            ->get()
            ->map(fn (SalesRecord $record): array => [
                'date' => $record->created_at?->format('d/m/Y') ?? '-',
                'customer' => $record->customer_name ?: ($record->customer?->customer_name ?? '-'),
                'value' => (float) $record->total_value,
                'status' => ucfirst(str_replace('_', ' ', (string) $record->status)),
            ])
            ->all();
    }

    private static function salesQuery(SalesScope $scope, Carbon $from, Carbon $to): Builder
    {
        return $scope
            ->applyToSalesRecords(SalesRecord::query())
            ->whereBetween('created_at', [$from, $to])
            ->where('status', '!=', 'rejected');
    }

    /**
     * @return array<string, object>
     */
    private static function progress(
        SalesTargetScope $scopeType,
        string $targetColumn,
        string $actualsColumn,
        int $id,
    ): array {
        $targets = SalesTargetProgressService::currentMonthTargets($scopeType->value, $targetColumn, [$id]);
        $actuals = SalesTargetProgressService::actualsByDimension($actualsColumn, [$id]);

        return SalesTargetProgressService::progress($targets->get($id), [
            'daily' => (float) ($actuals['daily'][$id] ?? 0),
            'weekly' => (float) ($actuals['weekly'][$id] ?? 0),
            'monthly' => (float) ($actuals['monthly'][$id] ?? 0),
        ]);
    }

    private static function attainment(float $actual, ?SalesTarget $target): ?float
    {
        if (! $target || (float) $target->target_amount <= 0) {
            return null;
        }

        return round($actual / (float) $target->target_amount * 100, 1);
    }

    /**
     * @return array<string, mixed>
     */
    private static function baseDetail(string $name, string $type, ?string $status, ?string $location): array
    {
        return [
            'type' => $type,
            'name' => $name,
            'status' => $status,
            'location' => $location,
            'phone' => null,
            'email' => null,
            'profile_url' => null,
            'meta' => [],
            'metrics' => [],
            'progress' => [],
            'compliance' => null,
            'stock_total' => 0,
            'stock_items' => [],
            'recent_sales' => [],
            'team' => null,
        ];
    }

    /**
     * @return array{label: string, value: string, hint: ?string, tone: string}
     */
    private static function metric(string $label, string $value, ?string $hint, string $tone): array
    {
        return compact('label', 'value', 'hint', 'tone');
    }

    private static function attainmentTone(?float $attainment): string
    {
        if ($attainment === null) {
            return 'gray';
        }

        return $attainment >= 80 ? 'success' : ($attainment >= 50 ? 'warning' : 'danger');
    }

    private static function location(User $user): ?string
    {
        return collect([$user->state?->name, $user->lga?->name])
            ->filter()
            ->implode(', ') ?: null;
    }

    /**
     * @param  array<int, int>  $ids
     * @param  array<int, int>  $visibleIds
     * @return array<int, int>
     */
    private static function visibleIds(array $ids, array $visibleIds): array
    {
        return array_values(array_intersect(
            array_map(fn ($id): int => (int) $id, $ids),
            array_map(fn ($id): int => (int) $id, $visibleIds),
        ));
    }

    private static function regionalManagerForRegion(SalesRegion $region): ?User
    {
        return User::query()
            ->where('role', UserRole::RegionalManager->value)
            ->where(function (Builder $query) use ($region): void {
                $query->where('sales_region_id', $region->id)
                    ->orWhereHas('state', fn (Builder $query) => $query->where('sales_region_id', $region->id));
            })
            ->first();
    }

    private static function money(float|int|string|null $value): string
    {
        return '₦'.number_format((float) $value, 2);
    }

    private static function percent(float|int|string|null $value): string
    {
        return $value === null ? '-' : number_format((float) $value, 1).'%';
    }
}
