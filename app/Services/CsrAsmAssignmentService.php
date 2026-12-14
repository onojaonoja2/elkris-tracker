<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CsrAsmAssignmentService
{
    /**
     * Active area sales managers covering the given state.
     *
     * @return Collection<int, User>
     */
    public static function activeAsmsForState(?int $stateId, ?int $regionalManagerId = null): Collection
    {
        if (! $stateId) {
            return collect();
        }

        return User::query()
            ->where('role', UserRole::AreaSalesManager->value)
            ->where('is_active', true)
            ->when($regionalManagerId, fn (Builder $query) => $query->where('regional_manager_id', $regionalManagerId))
            ->whereHas('assignedStates', fn (Builder $query) => $query->where('state_id', $stateId))
            ->orderBy('name')
            ->get();
    }

    public static function uniqueAsmForState(?int $stateId, ?int $regionalManagerId = null): ?User
    {
        $asms = self::activeAsmsForState($stateId, $regionalManagerId);

        return $asms->count() === 1 ? $asms->first() : null;
    }

    public static function asmCoversState(User $asm, ?int $stateId): bool
    {
        if (! $stateId
            || ! $asm->is_active
            || $asm->role !== UserRole::AreaSalesManager->value) {
            return false;
        }

        return $asm->assignedStates()->whereKey($stateId)->exists();
    }

    /**
     * Auto-assign a CSR when a single active ASM covers their state. Valid
     * manual assignments are preserved.
     */
    public static function assignForCsr(User $csr): bool
    {
        if (! $csr->hasRole(UserRole::CommunitySalesRepresentative->value) || ! $csr->state_id) {
            return false;
        }

        $currentId = $csr->area_sales_manager_id ? (int) $csr->area_sales_manager_id : null;
        $current = $currentId ? User::find($currentId) : null;

        if ($current && self::asmCoversState($current, (int) $csr->state_id)) {
            return false;
        }

        $targetId = self::uniqueAsmForState((int) $csr->state_id)?->id;

        if ($currentId === ($targetId ? (int) $targetId : null)) {
            return false;
        }

        $csr->update(['area_sales_manager_id' => $targetId]);

        return true;
    }

    /**
     * Reconcile CSRs after an ASM's coverage states change.
     */
    public static function syncForAsm(User $asm): int
    {
        if ($asm->role !== UserRole::AreaSalesManager->value) {
            return 0;
        }

        $stateIds = $asm->assignedStates()
            ->pluck('states.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $csrIds = User::query()
            ->where('role', UserRole::CommunitySalesRepresentative->value)
            ->where(function (Builder $query) use ($stateIds, $asm): void {
                if ($stateIds !== []) {
                    $query->whereIn('state_id', $stateIds)
                        ->orWhere('area_sales_manager_id', $asm->id);
                } else {
                    $query->where('area_sales_manager_id', $asm->id);
                }
            })
            ->pluck('id');

        $changed = 0;

        foreach ($csrIds as $csrId) {
            $csr = User::find($csrId);

            if ($csr && self::assignForCsr($csr)) {
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * Backfill/reconcile every CSR assignment.
     */
    public static function syncAll(): int
    {
        $changed = 0;

        User::query()
            ->where('role', UserRole::CommunitySalesRepresentative->value)
            ->eachById(function (User $csr) use (&$changed): void {
                if (self::assignForCsr($csr)) {
                    $changed++;
                }
            });

        return $changed;
    }

    /**
     * @return array<int|string, string>
     */
    public static function asmOptionsForCsr(User $csr, User $actor): array
    {
        if (! $csr->state_id) {
            return [];
        }

        return User::query()
            ->where('role', UserRole::AreaSalesManager->value)
            ->where('is_active', true)
            ->whereHas('assignedStates', fn (Builder $query) => $query->where('state_id', $csr->state_id))
            ->when($actor->isStateSupervisor(), fn (Builder $query) => $query->whereHas(
                'assignedStates',
                fn (Builder $query) => $query->where('state_id', $actor->state_id),
            ))
            ->when($actor->isRegionalManager(), fn (Builder $query) => $query->where('regional_manager_id', $actor->id))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public static function assignBySupervisor(User $csr, int $asmId, User $actor): void
    {
        if (! $actor->isNationalSupervisor() && ! $actor->isStateSupervisor()) {
            throw ValidationException::withMessages([
                'area_sales_manager_id' => 'Only national or state supervisors can assign CSRs to an ASM.',
            ]);
        }

        if (! $csr->hasRole(UserRole::CommunitySalesRepresentative->value)) {
            throw ValidationException::withMessages([
                'area_sales_manager_id' => 'Only community sales representatives can be assigned to an ASM.',
            ]);
        }

        if (! $csr->state_id) {
            throw ValidationException::withMessages([
                'area_sales_manager_id' => 'Assign a state to this CSR before selecting an ASM.',
            ]);
        }

        if ($actor->isStateSupervisor() && (int) $csr->state_id !== (int) $actor->state_id) {
            throw ValidationException::withMessages([
                'area_sales_manager_id' => 'You can only assign CSRs in your state.',
            ]);
        }

        $asm = User::query()
            ->whereKey($asmId)
            ->where('role', UserRole::AreaSalesManager->value)
            ->where('is_active', true)
            ->first();

        if (! $asm) {
            throw ValidationException::withMessages([
                'area_sales_manager_id' => 'Select an active Area Sales Manager.',
            ]);
        }

        if (! $asm->assignedStates()->whereKey($csr->state_id)->exists()) {
            throw ValidationException::withMessages([
                'area_sales_manager_id' => 'The selected ASM does not cover this CSR\'s state.',
            ]);
        }

        $csr->update(['area_sales_manager_id' => $asm->id]);
    }
}
