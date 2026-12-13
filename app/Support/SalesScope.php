<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\SalesRecord;
use App\Models\State;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class SalesScope
{
    private bool $national;

    private ?int $salesRegionId = null;

    /**
     * @var array<int, int>
     */
    private array $stateIds = [];

    /**
     * @var array<int, int>
     */
    private array $asmIds = [];

    /**
     * @var array<int, int>
     */
    private array $csrIds = [];

    /**
     * @var array<int, int>
     */
    private array $merchandiserIds = [];

    public function __construct(private readonly User $user)
    {
        $this->national = $user->canViewNationalSales();

        if ($this->national) {
            $this->stateIds = State::query()
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->asmIds = User::query()
                ->where('role', UserRole::AreaSalesManager->value)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->csrIds = User::query()
                ->where('role', UserRole::CommunitySalesRepresentative->value)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->merchandiserIds = User::query()
                ->where('role', UserRole::Merchandiser->value)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            return;
        }

        if ($user->isRegionalManager()) {
            $this->salesRegionId = $user->currentSalesRegionId();

            $this->stateIds = State::query()
                ->when($this->salesRegionId, fn (Builder $query) => $query->where('sales_region_id', $this->salesRegionId))
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->asmIds = User::query()
                ->where('role', UserRole::AreaSalesManager->value)
                ->whereHas('assignedStates', fn (Builder $query) => $query->when(
                    $this->salesRegionId,
                    fn (Builder $query) => $query->where('sales_region_id', $this->salesRegionId),
                ))
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->csrIds = User::query()
                ->where('role', UserRole::CommunitySalesRepresentative->value)
                ->whereHas('state', fn (Builder $query) => $query->when(
                    $this->salesRegionId,
                    fn (Builder $query) => $query->where('sales_region_id', $this->salesRegionId),
                ))
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->merchandiserIds = User::query()
                ->where('role', UserRole::Merchandiser->value)
                ->whereHas('state', fn (Builder $query) => $query->when(
                    $this->salesRegionId,
                    fn (Builder $query) => $query->where('sales_region_id', $this->salesRegionId),
                ))
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            return;
        }

        if ($user->isAreaSalesManager()) {
            $this->stateIds = $user->assignedStates()
                ->pluck('states.id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->asmIds = [(int) $user->id];

            $this->csrIds = User::query()
                ->where('role', UserRole::CommunitySalesRepresentative->value)
                ->where('area_sales_manager_id', $user->id)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->merchandiserIds = User::query()
                ->where('role', UserRole::Merchandiser->value)
                ->whereIn('state_id', $this->stateIds)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            return;
        }

        if ($user->isStateSupervisor()) {
            $this->stateIds = $user->state_id ? [(int) $user->state_id] : [];

            $this->asmIds = User::query()
                ->where('role', UserRole::AreaSalesManager->value)
                ->when(
                    $user->state_id,
                    fn (Builder $query) => $query->whereHas('assignedStates', fn (Builder $query) => $query->where('state_id', $user->state_id)),
                )
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->csrIds = User::query()
                ->where('role', UserRole::CommunitySalesRepresentative->value)
                ->where('state_id', $user->state_id)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $this->merchandiserIds = User::query()
                ->where('role', UserRole::Merchandiser->value)
                ->where('state_id', $user->state_id)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            return;
        }

        if ($user->hasRole(UserRole::CommunitySalesRepresentative->value)) {
            $this->stateIds = $user->state_id ? [(int) $user->state_id] : [];
            $this->csrIds = [(int) $user->id];
        }
    }

    public static function for(User $user): self
    {
        return new self($user);
    }

    public function isNational(): bool
    {
        return $this->national;
    }

    public function salesRegionId(): ?int
    {
        return $this->salesRegionId;
    }

    /**
     * @return array<int, int>
     */
    public function stateIds(): array
    {
        return $this->stateIds;
    }

    /**
     * @return array<int, int>
     */
    public function asmIds(): array
    {
        return $this->asmIds;
    }

    /**
     * @return array<int, int>
     */
    public function csrIds(): array
    {
        return $this->csrIds;
    }

    /**
     * @return array<int, int>
     */
    public function merchandiserIds(): array
    {
        return $this->merchandiserIds;
    }

    public function applyToSalesRecords(Builder $query): Builder
    {
        if ($this->national) {
            return $query;
        }

        if ($this->salesRegionId !== null) {
            return $query->where(function (Builder $query): void {
                $query->where('sales_records.sales_region_id', $this->salesRegionId)
                    ->orWhere(function (Builder $query): void {
                        $query->whereNull('sales_records.sales_region_id')
                            ->whereHas('agent.state', fn (Builder $query) => $query
                                ->where('sales_region_id', $this->salesRegionId));
                    });
            });
        }

        if ($this->user->isAreaSalesManager()) {
            return $query->where(function (Builder $query): void {
                $query->where('sales_records.area_sales_manager_id', $this->user->id)
                    ->orWhere('sales_records.agent_id', $this->user->id)
                    ->orWhere(function (Builder $query): void {
                        $query->whereNull('sales_records.area_sales_manager_id')
                            ->whereIn('sales_records.agent_id', $this->csrIds);
                    });
            });
        }

        if ($this->user->isStateSupervisor()) {
            return $query->where(function (Builder $query): void {
                $query->where('sales_records.state_id', $this->user->state_id)
                    ->orWhere(function (Builder $query): void {
                        $query->whereNull('sales_records.state_id')
                            ->whereHas('agent', fn (Builder $query) => $query
                                ->where('state_id', $this->user->state_id));
                    });
            });
        }

        if ($this->user->hasRole(UserRole::CommunitySalesRepresentative->value)) {
            return $query->where('sales_records.agent_id', $this->user->id);
        }

        return $query->whereRaw('1 = 0');
    }

    public function applyToUsers(Builder $query): Builder
    {
        if ($this->national) {
            return $query;
        }

        if ($this->salesRegionId !== null) {
            return $query->where(function (Builder $query): void {
                $query->where('sales_region_id', $this->salesRegionId)
                    ->orWhereHas('state', fn (Builder $query) => $query
                        ->where('sales_region_id', $this->salesRegionId))
                    ->orWhereHas('assignedStates', fn (Builder $query) => $query
                        ->where('sales_region_id', $this->salesRegionId));
            });
        }

        if ($this->user->isAreaSalesManager()) {
            return $query->where(function (Builder $query): void {
                $query->whereKey($this->user->id)
                    ->orWhere('area_sales_manager_id', $this->user->id);
            });
        }

        if ($this->user->isStateSupervisor()) {
            return $query->where('state_id', $this->user->state_id);
        }

        if ($this->user->hasRole(UserRole::CommunitySalesRepresentative->value)) {
            return $query->whereKey($this->user->id);
        }

        return $query->whereRaw('1 = 0');
    }

    public function applyToStates(Builder $query): Builder
    {
        if ($this->national) {
            return $query;
        }

        if ($this->stateIds !== []) {
            return $query->whereIn('id', $this->stateIds);
        }

        return $query->whereRaw('1 = 0');
    }

    public function salesRecordsQuery(): Builder
    {
        return $this->applyToSalesRecords(SalesRecord::query());
    }
}
