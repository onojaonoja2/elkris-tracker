<?php

namespace App\Services;

use App\Enums\SalesTargetPeriod;
use App\Enums\SalesTargetScope;
use App\Enums\SalesTargetStatus;
use App\Enums\UserRole;
use App\Models\SalesTarget;
use App\Models\State;
use App\Models\User;
use App\Support\SalesScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesTargetService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor, bool $notify = true): SalesTarget
    {
        if (! $actor->canSetSalesTargets()) {
            throw ValidationException::withMessages([
                'target' => 'You are not authorised to set sales targets.',
            ]);
        }

        $scope = SalesScope::for($actor);
        $scopeValue = $data['scope_type'] ?? SalesTargetScope::National->value;
        $scopeType = $scopeValue instanceof SalesTargetScope
            ? $scopeValue
            : SalesTargetScope::from((string) $scopeValue);
        $salesRegionId = isset($data['sales_region_id']) ? (int) $data['sales_region_id'] : null;
        $stateId = isset($data['state_id']) ? (int) $data['state_id'] : null;
        $userId = isset($data['user_id']) ? (int) $data['user_id'] : null;

        self::assertScopeIsAllowed($actor, $scope, $scopeType, $salesRegionId, $stateId, $userId);

        if ($scopeType === SalesTargetScope::Region && ! $salesRegionId) {
            throw ValidationException::withMessages(['sales_region_id' => 'Select a sales region.']);
        }

        if ($scopeType === SalesTargetScope::State && ! $stateId) {
            throw ValidationException::withMessages(['state_id' => 'Select a state.']);
        }

        if (in_array($scopeType, [SalesTargetScope::RegionalManager, SalesTargetScope::Asm, SalesTargetScope::Csr, SalesTargetScope::Merchandiser], true) && ! $userId) {
            throw ValidationException::withMessages(['user_id' => 'Select the person this target applies to.']);
        }

        if ($scopeType === SalesTargetScope::RegionalManager) {
            $targetUser = User::query()->find($userId);

            if (! $targetUser?->isRegionalManager()) {
                throw ValidationException::withMessages(['user_id' => 'Select a valid Regional Manager.']);
            }

            $salesRegionId = $targetUser->currentSalesRegionId();

            if (! $salesRegionId) {
                throw ValidationException::withMessages([
                    'user_id' => 'Assign the Regional Manager to a sales region before setting a target.',
                ]);
            }
        }

        if ($scopeType === SalesTargetScope::Asm) {
            $targetUser = User::query()->find($userId);

            if (! $targetUser?->isAreaSalesManager()) {
                throw ValidationException::withMessages(['user_id' => 'Select a valid Area Sales Manager.']);
            }

            $salesRegionId ??= $targetUser->sales_region_id ?? $targetUser->currentSalesRegionId();
        }

        if ($scopeType === SalesTargetScope::Csr) {
            $targetUser = User::query()->find($userId);

            if (! $targetUser?->hasRole(UserRole::CommunitySalesRepresentative->value)) {
                throw ValidationException::withMessages(['user_id' => 'Select a valid CSR.']);
            }

            $salesRegionId ??= $targetUser->sales_region_id ?? $targetUser->currentSalesRegionId();
        }

        if ($scopeType === SalesTargetScope::Merchandiser) {
            $targetUser = User::query()->find($userId);

            if (! $targetUser?->hasRole(UserRole::Merchandiser->value)) {
                throw ValidationException::withMessages(['user_id' => 'Select a valid Merchandiser.']);
            }

            $salesRegionId ??= $targetUser->currentSalesRegionId();
        }

        if ($stateId) {
            $salesRegionId = State::query()->whereKey($stateId)->value('sales_region_id');
        }

        $periodStart = $data['period_start'] ?? null;
        $periodEnd = $data['period_end'] ?? null;

        if (! $periodStart || ! $periodEnd) {
            throw ValidationException::withMessages([
                'period_start' => 'Select the target period.',
            ]);
        }

        $conflicts = self::conflictsFor(
            $scopeType,
            $salesRegionId,
            $stateId,
            $userId,
            (string) $periodStart,
            (string) $periodEnd,
        );

        if ($scopeType === SalesTargetScope::RegionalManager) {
            $conflicts = $conflicts
                ->merge(self::conflictsFor(
                    SalesTargetScope::Region,
                    $salesRegionId,
                    null,
                    null,
                    (string) $periodStart,
                    (string) $periodEnd,
                ))
                ->unique('id')
                ->values();
        }

        $isAuthoritative = $actor->canManageSalesTargets() || $actor->isHr();

        if ($actor->isHr() && $conflicts->isNotEmpty() && ! (bool) ($data['confirm_override'] ?? false)) {
            throw ValidationException::withMessages([
                'confirm_override' => self::conflictMessage($conflicts),
            ]);
        }

        $masterTargetExists = SalesTarget::query()
            ->where('is_master_target', true)
            ->where('status', SalesTargetStatus::Active->value)
            ->forScope($scopeType, $salesRegionId, $stateId, $userId)
            ->forPeriod((string) $periodStart, (string) $periodEnd)
            ->exists();

        $status = $isAuthoritative || ! $masterTargetExists
            ? SalesTargetStatus::Active
            : SalesTargetStatus::PendingApproval;

        $periodType = $data['period_type'] ?? SalesTargetPeriod::Monthly->value;
        $periodType = $periodType instanceof SalesTargetPeriod ? $periodType->value : (string) $periodType;

        $target = DB::transaction(function () use (
            $data,
            $actor,
            $scopeType,
            $salesRegionId,
            $stateId,
            $userId,
            $periodStart,
            $periodEnd,
            $periodType,
            $status,
            $isAuthoritative,
        ): SalesTarget {
            $existing = SalesTarget::query()
                ->where('status', SalesTargetStatus::Active->value)
                ->forScope($scopeType, $salesRegionId, $stateId, $userId)
                ->forPeriod((string) $periodStart, (string) $periodEnd)
                ->latest('id')
                ->first();

            if ($isAuthoritative) {
                SalesTarget::query()
                    ->whereIn('status', [SalesTargetStatus::Active->value, SalesTargetStatus::PendingApproval->value])
                    ->forScope($scopeType, $salesRegionId, $stateId, $userId)
                    ->forPeriod((string) $periodStart, (string) $periodEnd)
                    ->update(['status' => SalesTargetStatus::Superseded->value]);
            }

            $target = SalesTarget::create([
                'scope_type' => $scopeType->value,
                'sales_region_id' => $salesRegionId,
                'state_id' => $stateId,
                'user_id' => $userId,
                'period_type' => $periodType,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'target_amount' => max(0, (float) ($data['target_amount'] ?? 0)),
                'target_units' => filled($data['target_units'] ?? null) ? max(0, (float) $data['target_units']) : null,
                'status' => $status->value,
                'is_master_target' => $isAuthoritative,
                'created_by' => $actor->id,
                'approved_by' => $status === SalesTargetStatus::Active && $isAuthoritative ? $actor->id : null,
                'approved_at' => $status === SalesTargetStatus::Active && $isAuthoritative ? now() : null,
                'supersedes_target_id' => $existing?->id,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($status === SalesTargetStatus::Active) {
                SalesTarget::query()
                    ->whereKey($existing?->id)
                    ->update(['status' => SalesTargetStatus::Superseded->value]);
            }

            if ($scopeType === SalesTargetScope::RegionalManager && $status === SalesTargetStatus::Active) {
                self::syncRegionTarget(
                    $salesRegionId,
                    (string) $periodStart,
                    (string) $periodEnd,
                    $periodType,
                    $actor,
                );
            }

            return $target;
        });

        if ($notify) {
            self::notifyAfterSave($target->fresh(), $actor, $conflicts);
        }

        return $target->fresh();
    }

    /**
     * Create one target per CSR in a single transaction.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, int|string>  $csrIds
     * @return Collection<int, SalesTarget>
     */
    public static function createForCsrs(array $data, User $actor, array $csrIds): Collection
    {
        if (! $actor->canSetSalesTargets()) {
            throw ValidationException::withMessages([
                'target' => 'You are not authorised to set sales targets.',
            ]);
        }

        $ids = collect($csrIds)
            ->map(fn ($id): int => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages([
                'csr_user_ids' => 'Select at least one CSR.',
            ]);
        }

        $csrs = User::query()
            ->whereIn('id', $ids)
            ->where('role', UserRole::CommunitySalesRepresentative->value)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        if ($csrs->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'csr_user_ids' => 'Some selected CSRs are inactive or no longer hold the CSR role.',
            ]);
        }

        $periodStart = $data['period_start'] ?? null;
        $periodEnd = $data['period_end'] ?? null;

        $conflictCreators = collect();

        if (filled($periodStart) && filled($periodEnd)) {
            $conflictCreators = $csrs
                ->flatMap(fn (User $csr): Collection => self::conflictsFor(
                    SalesTargetScope::Csr,
                    null,
                    null,
                    (int) $csr->id,
                    (string) $periodStart,
                    (string) $periodEnd,
                ))
                ->pluck('created_by')
                ->filter()
                ->unique()
                ->reject(fn ($id): bool => (int) $id === (int) $actor->id)
                ->values();
        }

        $targets = DB::transaction(function () use ($data, $actor, $csrs): Collection {
            $targets = new Collection;

            foreach ($csrs as $csr) {
                $targets->push(self::create(array_merge($data, [
                    'scope_type' => SalesTargetScope::Csr->value,
                    'user_id' => $csr->id,
                ]), $actor, false));
            }

            return $targets;
        });

        foreach ($conflictCreators as $creatorId) {
            NotificationService::notifyUser(
                (int) $creatorId,
                'sales_target_overridden',
                'CSR sales targets overridden',
                $actor->name.' replaced CSR targets for '.$targets->count().' CSR(s) between '
                    .Carbon::parse((string) $periodStart)->format('d/m/Y').' and '.Carbon::parse((string) $periodEnd)->format('d/m/Y').'.',
                $targets->first()?->id,
                'sales_target',
            );
        }

        if ($actor->isNationalSupervisor() && $targets->isNotEmpty()) {
            NotificationService::notifyRoles(
                [UserRole::Hr->value],
                'sales_target_assigned',
                'CSR targets assigned by a national supervisor',
                'A national supervisor assigned CSR targets for '.$targets->count().' CSR(s). Review them before overriding.',
                $targets->first()->id,
                'sales_target',
            );
        }

        return $targets;
    }

    /**
     * @return Collection<int, SalesTarget>
     */
    public static function conflictsFor(
        SalesTargetScope $scopeType,
        ?int $salesRegionId,
        ?int $stateId,
        ?int $userId,
        string $from,
        string $to,
    ): Collection {
        return SalesTarget::query()
            ->whereIn('status', [SalesTargetStatus::Active->value, SalesTargetStatus::PendingApproval->value])
            ->forScope($scopeType, $salesRegionId, $stateId, $userId)
            ->forPeriod($from, $to)
            ->with('creator')
            ->orderByDesc('id')
            ->get();
    }

    public static function conflictMessage(SupportCollection $conflicts): string
    {
        $first = $conflicts->first();

        if (! $first) {
            return '';
        }

        $creator = $first->creator?->name ?? 'another user';
        $extra = $conflicts->count() > 1 ? ' and '.($conflicts->count() - 1).' other target(s)' : '';

        return 'A target of ₦'.number_format((float) $first->target_amount, 2)
            .' already exists for this period, set by '.$creator.$extra.'. '
            .'Tick "Override existing target" to replace it.';
    }

    public static function approve(SalesTarget $target, User $actor): void
    {
        if (! $actor->canApproveSalesTargets()) {
            throw ValidationException::withMessages([
                'target' => 'Only a sales master can approve target overrides.',
            ]);
        }

        if ($target->status !== SalesTargetStatus::PendingApproval) {
            throw ValidationException::withMessages([
                'target' => 'Only pending targets can be approved.',
            ]);
        }

        DB::transaction(function () use ($target, $actor): void {
            SalesTarget::query()
                ->where('status', SalesTargetStatus::Active->value)
                ->where('id', '!=', $target->id)
                ->forScope(
                    $target->scope_type,
                    $target->sales_region_id,
                    $target->state_id,
                    $target->user_id,
                )
                ->forPeriod($target->period_start->toDateString(), $target->period_end->toDateString())
                ->update(['status' => SalesTargetStatus::Superseded->value]);

            SalesTarget::query()
                ->where('status', SalesTargetStatus::PendingApproval->value)
                ->where('id', '!=', $target->id)
                ->forScope(
                    $target->scope_type,
                    $target->sales_region_id,
                    $target->state_id,
                    $target->user_id,
                )
                ->forPeriod($target->period_start->toDateString(), $target->period_end->toDateString())
                ->update(['status' => SalesTargetStatus::Superseded->value]);

            $target->update([
                'status' => SalesTargetStatus::Active,
                'is_master_target' => true,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);
        });
    }

    public static function reject(SalesTarget $target, User $actor, string $reason = ''): void
    {
        if (! $actor->canApproveSalesTargets()) {
            throw ValidationException::withMessages([
                'target' => 'Only a sales master can reject target overrides.',
            ]);
        }

        if ($target->status !== SalesTargetStatus::PendingApproval) {
            throw ValidationException::withMessages([
                'target' => 'Only pending targets can be rejected.',
            ]);
        }

        $target->update([
            'status' => SalesTargetStatus::Rejected,
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'rejection_reason' => trim($reason) !== '' ? $reason : 'Rejected by sales master.',
        ]);
    }

    public static function activeFor(
        SalesTargetScope $scopeType,
        ?int $salesRegionId,
        ?int $stateId,
        ?int $userId,
        string $from,
        string $to,
    ): ?SalesTarget {
        return SalesTarget::query()
            ->active()
            ->forScope($scopeType, $salesRegionId, $stateId, $userId)
            ->forPeriod($from, $to)
            ->latest('id')
            ->first();
    }

    private static function syncRegionTarget(
        int $salesRegionId,
        string $periodStart,
        string $periodEnd,
        string $periodType,
        User $actor,
    ): void {
        $personalTotal = (float) SalesTarget::query()
            ->active()
            ->forScope(SalesTargetScope::RegionalManager, $salesRegionId)
            ->forPeriod($periodStart, $periodEnd)
            ->sum('target_amount');

        SalesTarget::query()
            ->whereIn('status', [SalesTargetStatus::Active->value, SalesTargetStatus::PendingApproval->value])
            ->forScope(SalesTargetScope::Region, $salesRegionId)
            ->forPeriod($periodStart, $periodEnd)
            ->update(['status' => SalesTargetStatus::Superseded->value]);

        SalesTarget::create([
            'scope_type' => SalesTargetScope::Region->value,
            'sales_region_id' => $salesRegionId,
            'state_id' => null,
            'user_id' => null,
            'period_type' => $periodType,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'target_amount' => max(0, $personalTotal),
            'target_units' => null,
            'status' => SalesTargetStatus::Active->value,
            'is_master_target' => true,
            'created_by' => $actor->id,
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'notes' => 'Synced from Regional Manager target.',
        ]);
    }

    private static function notifyAfterSave(SalesTarget $target, User $actor, Collection $conflicts): void
    {
        if ($actor->isNationalSupervisor()) {
            NotificationService::notifyRoles(
                [UserRole::Hr->value],
                'sales_target_assigned',
                'Sales target assigned by a national supervisor',
                'A national supervisor set a '.$target->scope_type->getLabel().' target for '
                    .$target->period_start->format('d/m/Y').' - '.$target->period_end->format('d/m/Y')
                    .'. Review it before overriding.',
                $target->id,
                'sales_target',
            );
        }

        $creators = $conflicts
            ->pluck('created_by')
            ->filter()
            ->unique()
            ->reject(fn ($id): bool => (int) $id === (int) $actor->id);

        foreach ($creators as $creatorId) {
            NotificationService::notifyUser(
                (int) $creatorId,
                'sales_target_overridden',
                'Sales target overridden',
                $actor->name.' replaced a '.$target->scope_type->getLabel().' target for '
                    .$target->period_start->format('d/m/Y').' - '.$target->period_end->format('d/m/Y').'.',
                $target->id,
                'sales_target',
            );
        }
    }

    private static function assertScopeIsAllowed(
        User $actor,
        SalesScope $scope,
        SalesTargetScope $scopeType,
        ?int $salesRegionId,
        ?int $stateId,
        ?int $userId,
    ): void {
        if ($actor->canManageSalesTargets()) {
            return;
        }

        if ($actor->isHr()) {
            if (! in_array($scopeType, [SalesTargetScope::RegionalManager, SalesTargetScope::Asm, SalesTargetScope::Csr, SalesTargetScope::Merchandiser], true)) {
                throw ValidationException::withMessages([
                    'scope_type' => 'HR can set Regional Manager, ASM, CSR and Merchandiser targets only.',
                ]);
            }

            return;
        }

        if ($actor->isRegionalManager()) {
            if (! in_array($scopeType, [SalesTargetScope::State, SalesTargetScope::Asm, SalesTargetScope::Merchandiser], true)) {
                throw ValidationException::withMessages([
                    'scope_type' => 'Regional managers can set state, ASM and Merchandiser targets only.',
                ]);
            }

            if ($salesRegionId !== null && ! $actor->canAccessSalesRegion($salesRegionId)) {
                throw ValidationException::withMessages([
                    'sales_region_id' => 'You can only set targets in your sales region.',
                ]);
            }

            if ($stateId !== null && ! in_array($stateId, $scope->stateIds(), true)) {
                throw ValidationException::withMessages([
                    'state_id' => 'That state is outside your sales region.',
                ]);
            }

            if ($scopeType === SalesTargetScope::Asm && $userId !== null) {
                $asm = User::query()->find($userId);

                if (! $asm?->isAreaSalesManager() || (int) $asm->regional_manager_id !== (int) $actor->id) {
                    throw ValidationException::withMessages([
                        'user_id' => 'Select an ASM who reports to you.',
                    ]);
                }
            }

            if ($scopeType === SalesTargetScope::Merchandiser && $userId !== null) {
                if (! in_array($userId, $scope->merchandiserIds(), true)) {
                    throw ValidationException::withMessages([
                        'user_id' => 'Select a Merchandiser in your sales region.',
                    ]);
                }
            }

            return;
        }

        if ($actor->isAreaSalesManager()) {
            if (! in_array($scopeType, [SalesTargetScope::Csr, SalesTargetScope::Merchandiser], true) || $userId === null) {
                throw ValidationException::withMessages([
                    'scope_type' => 'ASMs can set CSR and Merchandiser targets only.',
                ]);
            }

            if ($scopeType === SalesTargetScope::Csr) {
                $csr = User::query()->find($userId);

                if (! $csr?->hasRole(UserRole::CommunitySalesRepresentative->value)
                    || (int) $csr->area_sales_manager_id !== (int) $actor->id) {
                    throw ValidationException::withMessages([
                        'user_id' => 'Select a CSR who reports to you.',
                    ]);
                }
            }

            if ($scopeType === SalesTargetScope::Merchandiser) {
                if (! in_array($userId, $scope->merchandiserIds(), true)) {
                    throw ValidationException::withMessages([
                        'user_id' => 'Select a Merchandiser in your assigned states.',
                    ]);
                }
            }

            return;
        }

        if ($actor->hasRole(UserRole::Supervisor->value)) {
            if ($scopeType !== SalesTargetScope::Merchandiser || $userId === null) {
                throw ValidationException::withMessages([
                    'scope_type' => 'Supervisors can set Merchandiser targets only.',
                ]);
            }

            if (! in_array($userId, $scope->merchandiserIds(), true)) {
                throw ValidationException::withMessages([
                    'user_id' => 'Select a Merchandiser in your coverage.',
                ]);
            }

            return;
        }

        throw ValidationException::withMessages([
            'target' => 'You are not authorised to set sales targets.',
        ]);
    }
}
