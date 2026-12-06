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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesTargetService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): SalesTarget
    {
        $scope = SalesScope::for($actor);

        if (! $actor->canManageSalesTargets() && ! $actor->isRegionalManager() && ! $actor->isAreaSalesManager()) {
            throw ValidationException::withMessages([
                'target' => 'You are not authorised to set sales targets.',
            ]);
        }

        $scopeType = SalesTargetScope::from((string) ($data['scope_type'] ?? SalesTargetScope::National->value));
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

        if (in_array($scopeType, [SalesTargetScope::Asm, SalesTargetScope::Csr], true) && ! $userId) {
            throw ValidationException::withMessages(['user_id' => 'Select the person this target applies to.']);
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

        $isMaster = $actor->canManageSalesTargets();

        $masterTargetExists = SalesTarget::query()
            ->where('is_master_target', true)
            ->where('status', SalesTargetStatus::Active->value)
            ->forScope($scopeType, $salesRegionId, $stateId, $userId)
            ->forPeriod((string) $periodStart, (string) $periodEnd)
            ->exists();

        $status = $isMaster || ! $masterTargetExists
            ? SalesTargetStatus::Active
            : SalesTargetStatus::PendingApproval;

        return DB::transaction(function () use (
            $data,
            $actor,
            $scopeType,
            $salesRegionId,
            $stateId,
            $userId,
            $periodStart,
            $periodEnd,
            $status,
            $isMaster,
        ): SalesTarget {
            $existing = SalesTarget::query()
                ->where('status', SalesTargetStatus::Active->value)
                ->forScope($scopeType, $salesRegionId, $stateId, $userId)
                ->forPeriod((string) $periodStart, (string) $periodEnd)
                ->latest('id')
                ->first();

            $target = SalesTarget::create([
                'scope_type' => $scopeType->value,
                'sales_region_id' => $salesRegionId,
                'state_id' => $stateId,
                'user_id' => $userId,
                'period_type' => $data['period_type'] ?? SalesTargetPeriod::Monthly->value,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'target_amount' => max(0, (float) ($data['target_amount'] ?? 0)),
                'target_units' => filled($data['target_units'] ?? null) ? max(0, (float) $data['target_units']) : null,
                'status' => $status->value,
                'is_master_target' => $isMaster,
                'created_by' => $actor->id,
                'approved_by' => $status === SalesTargetStatus::Active && $isMaster ? $actor->id : null,
                'approved_at' => $status === SalesTargetStatus::Active && $isMaster ? now() : null,
                'supersedes_target_id' => $existing?->id,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($status === SalesTargetStatus::Active) {
                SalesTarget::query()
                    ->whereKey($existing?->id)
                    ->update(['status' => SalesTargetStatus::Superseded->value]);
            }

            if ($isMaster) {
                SalesTarget::query()
                    ->where('status', SalesTargetStatus::PendingApproval->value)
                    ->forScope($scopeType, $salesRegionId, $stateId, $userId)
                    ->forPeriod((string) $periodStart, (string) $periodEnd)
                    ->update(['status' => SalesTargetStatus::Superseded->value]);
            }

            return $target->fresh();
        });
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

        if ($actor->isRegionalManager()) {
            if (! in_array($scopeType, [SalesTargetScope::State, SalesTargetScope::Asm], true)) {
                throw ValidationException::withMessages([
                    'scope_type' => 'Regional managers can set state and ASM targets only.',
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

            return;
        }

        if ($actor->isAreaSalesManager()) {
            if ($scopeType !== SalesTargetScope::Csr || $userId === null) {
                throw ValidationException::withMessages([
                    'scope_type' => 'ASMs can set CSR targets only.',
                ]);
            }

            $csr = User::query()->find($userId);

            if (! $csr?->hasRole(UserRole::CommunitySalesRepresentative->value)
                || (int) $csr->area_sales_manager_id !== (int) $actor->id) {
                throw ValidationException::withMessages([
                    'user_id' => 'Select a CSR who reports to you.',
                ]);
            }

            return;
        }

        throw ValidationException::withMessages([
            'target' => 'You are not authorised to set sales targets.',
        ]);
    }
}
