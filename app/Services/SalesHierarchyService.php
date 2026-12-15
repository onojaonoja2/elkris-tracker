<?php

namespace App\Services;

use App\Enums\SupervisorScope;
use App\Enums\UserRole;
use App\Models\State;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class SalesHierarchyService
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data, User $actor, ?User $record = null): array
    {
        $role = (string) ($data['role'] ?? $record?->role ?? '');

        if ($role === UserRole::Supervisor->value) {
            return self::prepareSupervisor($data);
        }

        if ($role === UserRole::RegionalManager->value) {
            return self::prepareRegionalManager($data, $actor);
        }

        if ($role === UserRole::AreaSalesManager->value) {
            return self::prepareAreaSalesManager($data, $actor, $record);
        }

        if ($role === UserRole::CommunitySalesRepresentative->value) {
            return self::prepareCsr($data, $actor, $record);
        }

        if ($role === UserRole::Merchandiser->value) {
            return self::prepareMerchandiser($data, $actor, $record);
        }

        unset(
            $data['regional_manager_id'],
            $data['area_sales_manager_id'],
            $data['sales_region_id'],
        );

        if ($role !== UserRole::Supervisor->value) {
            $data['supervisor_scope'] = null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function prepareSupervisor(array $data): array
    {
        $scope = $data['supervisor_scope'] ?? SupervisorScope::National->value;
        $data['supervisor_scope'] = $scope;

        if ($scope === SupervisorScope::State->value && blank($data['state_id'] ?? null)) {
            throw ValidationException::withMessages([
                'state_id' => 'Select the state this supervisor will cover.',
            ]);
        }

        unset(
            $data['sales_region_id'],
            $data['regional_manager_id'],
            $data['area_sales_manager_id'],
        );

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function prepareRegionalManager(array $data, User $actor): array
    {
        if (! $actor->canManageSalesHierarchy()) {
            throw ValidationException::withMessages([
                'role' => 'Only a sales master can create a Regional Manager.',
            ]);
        }

        if (blank($data['sales_region_id'] ?? null)) {
            throw ValidationException::withMessages([
                'sales_region_id' => 'Select the North or South sales region.',
            ]);
        }

        unset(
            $data['regional_manager_id'],
            $data['area_sales_manager_id'],
            $data['supervisor_scope'],
        );

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function prepareAreaSalesManager(array $data, User $actor, ?User $record): array
    {
        $regionalManagerId = $actor->isRegionalManager()
            ? $actor->id
            : (int) ($data['regional_manager_id'] ?? $record?->regional_manager_id ?? 0);

        $regionalManager = User::query()
            ->whereKey($regionalManagerId)
            ->where('role', UserRole::RegionalManager->value)
            ->first();

        if (! $regionalManager) {
            throw ValidationException::withMessages([
                'regional_manager_id' => 'Select the Regional Manager this ASM reports to.',
            ]);
        }

        if ($actor->isRegionalManager() && (int) $regionalManager->id !== (int) $actor->id) {
            throw ValidationException::withMessages([
                'regional_manager_id' => 'You can only create ASMs for your own region.',
            ]);
        }

        $stateIds = collect($data['assignedStates'] ?? $record?->assignedStates()->pluck('states.id') ?? [])
            ->map(fn ($id): int => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($stateIds->isEmpty()) {
            throw ValidationException::withMessages([
                'assignedStates' => 'Assign at least one state to this ASM.',
            ]);
        }

        $states = State::query()->whereIn('id', $stateIds)->get();

        if ($states->count() !== $stateIds->count()) {
            throw ValidationException::withMessages([
                'assignedStates' => 'One or more selected states could not be found.',
            ]);
        }

        if ($states->contains(fn (State $state): bool => (int) $state->sales_region_id !== (int) $regionalManager->sales_region_id)) {
            throw ValidationException::withMessages([
                'assignedStates' => 'All ASM states must belong to the Regional Manager\'s sales region.',
            ]);
        }

        $data['regional_manager_id'] = $regionalManager->id;
        $data['sales_region_id'] = $regionalManager->sales_region_id;
        $data['supervisor_scope'] = null;
        $data['area_sales_manager_id'] = null;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function prepareMerchandiser(array $data, User $actor, ?User $record): array
    {
        $stateId = $actor->isStateSupervisor()
            ? (int) $actor->state_id
            : (int) ($data['state_id'] ?? $record?->state_id ?? 0);

        if (! $stateId) {
            throw ValidationException::withMessages([
                'state_id' => 'Select the merchandiser\'s state.',
            ]);
        }

        if ($actor->isStateSupervisor() && $stateId !== (int) $actor->state_id) {
            throw ValidationException::withMessages([
                'state_id' => 'You can only manage merchandisers in your assigned state.',
            ]);
        }

        if ($actor->isAreaSalesManager() && ! $actor->assignedStates()->whereKey($stateId)->exists()) {
            throw ValidationException::withMessages([
                'state_id' => 'Select a state covered by your ASM assignment.',
            ]);
        }

        $state = State::query()->find($stateId);

        if ($actor->isRegionalManager()) {
            $regionId = $actor->currentSalesRegionId();

            if (! $state || ($regionId !== null && (int) $state->sales_region_id !== (int) $regionId)) {
                throw ValidationException::withMessages([
                    'state_id' => 'You can only create merchandisers in your sales region.',
                ]);
            }
        }

        unset($data['regional_manager_id'], $data['area_sales_manager_id']);

        $data['state_id'] = $stateId;
        $data['sales_region_id'] = $state?->sales_region_id;
        $data['supervisor_scope'] = null;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function prepareCsr(array $data, User $actor, ?User $record): array
    {
        $stateId = $actor->isStateSupervisor()
            ? (int) $actor->state_id
            : (int) ($data['state_id'] ?? $record?->state_id ?? 0);

        if (! $stateId) {
            throw ValidationException::withMessages([
                'state_id' => 'Select the CSR\'s state.',
            ]);
        }

        if ($actor->isStateSupervisor() && $stateId !== (int) $actor->state_id) {
            throw ValidationException::withMessages([
                'state_id' => 'You can only manage CSRs in your assigned state.',
            ]);
        }

        $explicitAsmId = $actor->isAreaSalesManager()
            ? (int) $actor->id
            : (filled($data['area_sales_manager_id'] ?? null) ? (int) $data['area_sales_manager_id'] : null);

        $asm = null;

        if ($explicitAsmId) {
            $asm = User::query()
                ->whereKey($explicitAsmId)
                ->where('role', UserRole::AreaSalesManager->value)
                ->first();
        } elseif ($record?->area_sales_manager_id) {
            $existing = User::query()
                ->whereKey($record->area_sales_manager_id)
                ->where('role', UserRole::AreaSalesManager->value)
                ->first();

            if ($existing && $existing->assignedStates()->whereKey($stateId)->exists()) {
                $asm = $existing;
            }
        }

        if (! $asm) {
            $asm = CsrAsmAssignmentService::uniqueAsmForState(
                $stateId,
                $actor->isRegionalManager() ? (int) $actor->id : null,
            );
        }

        if (! $asm) {
            throw ValidationException::withMessages([
                'area_sales_manager_id' => 'Select the ASM this CSR reports to.',
            ]);
        }

        $coversState = $asm->assignedStates()->whereKey($stateId)->exists();

        if (! $coversState) {
            throw ValidationException::withMessages([
                'area_sales_manager_id' => 'The selected ASM does not cover this state.',
            ]);
        }

        if ($actor->isRegionalManager() && (int) $asm->regional_manager_id !== (int) $actor->id) {
            throw ValidationException::withMessages([
                'area_sales_manager_id' => 'Select an ASM from your region.',
            ]);
        }

        $state = State::query()->find($stateId);

        $data['area_sales_manager_id'] = $asm->id;
        $data['regional_manager_id'] = null;
        $data['sales_region_id'] = $state?->sales_region_id;
        $data['supervisor_scope'] = null;

        return $data;
    }
}
