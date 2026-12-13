<?php

namespace App\Support;

use App\Models\State;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;

class AccountantScope
{
    private ?int $salesRegionId = null;

    /**
     * @var array<int, int>
     */
    private array $stateIds = [];

    /**
     * @var array<int, int>
     */
    private array $warehouseIds = [];

    /**
     * @var array<int, int>
     */
    private array $agentIds = [];

    private bool $scoped = false;

    public function __construct(private readonly User $user)
    {
        $isScopedAccountant = $user->hasRole('accountant') && $user->sales_region_id !== null;

        if (! $isScopedAccountant) {
            return;
        }

        $this->scoped = true;
        $this->salesRegionId = (int) $user->sales_region_id;
        $this->stateIds = State::query()
            ->where('sales_region_id', $this->salesRegionId)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $this->warehouseIds = Warehouse::query()
            ->whereIn('state_id', $this->stateIds)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $this->agentIds = User::query()
            ->whereIn('role', ['community_sales_representative', 'area_sales_manager', 'merchandiser', 'open_market', 'retail_market'])
            ->whereIn('state_id', $this->stateIds)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public static function for(User $user): self
    {
        return new self($user);
    }

    public function isScoped(): bool
    {
        return $this->scoped;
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
    public function warehouseIds(): array
    {
        return $this->warehouseIds;
    }

    /**
     * @return array<int, int>
     */
    public function agentIds(): array
    {
        return $this->agentIds;
    }

    public function applyToSalesRecords(Builder $query): Builder
    {
        if (! $this->scoped) {
            return $query;
        }

        return $query->where(function (Builder $query): void {
            $query->whereIn('state_id', $this->stateIds)
                ->orWhereHas('agent', fn (Builder $query) => $query->whereIn('state_id', $this->stateIds));
        });
    }

    public function applyToCustomers(Builder $query): Builder
    {
        if (! $this->scoped) {
            return $query;
        }

        return $query->whereIn('state_id', $this->stateIds);
    }

    public function applyToOrders(Builder $query): Builder
    {
        if (! $this->scoped) {
            return $query;
        }

        return $query->where(function (Builder $query): void {
            $query->whereHas('customer', fn (Builder $query) => $query->whereIn('state_id', $this->stateIds))
                ->orWhereHas('assignedTo', fn (Builder $query) => $query->whereIn('state_id', $this->stateIds))
                ->orWhereHas('user', fn (Builder $query) => $query->whereIn('state_id', $this->stateIds));
        });
    }

    public function applyToUsers(Builder $query): Builder
    {
        if (! $this->scoped) {
            return $query;
        }

        return $query->whereIn('state_id', $this->stateIds);
    }

    public function applyToStockTransfers(Builder $query): Builder
    {
        if (! $this->scoped) {
            return $query;
        }

        return $query->where(function (Builder $query): void {
            $query->whereIn('from_warehouse_id', $this->warehouseIds)
                ->orWhereIn('to_warehouse_id', $this->warehouseIds)
                ->orWhereIn('from_agent_id', $this->agentIds)
                ->orWhereIn('to_agent_id', $this->agentIds);
        });
    }

    public function applyToStockCounts(Builder $query): Builder
    {
        if (! $this->scoped) {
            return $query;
        }

        return $query->where(function (Builder $query): void {
            $query->whereIn('user_id', $this->agentIds)
                ->orWhereIn('warehouse_id', $this->warehouseIds)
                ->orWhereHas('distributor', fn (Builder $query) => $query->whereIn('state_id', $this->stateIds));
        });
    }

    public function applyToDamagedReturns(Builder $query): Builder
    {
        if (! $this->scoped) {
            return $query;
        }

        return $query->where(function (Builder $query): void {
            $query->whereIn('user_id', $this->agentIds)
                ->orWhereIn('warehouse_id', $this->warehouseIds)
                ->orWhereHas('distributor', fn (Builder $query) => $query->whereIn('state_id', $this->stateIds));
        });
    }

    public function applyToInventory(Builder $query): Builder
    {
        if (! $this->scoped) {
            return $query;
        }

        return $query->whereIn('warehouse_id', $this->warehouseIds);
    }

    public function applyToStockTransactions(Builder $query): Builder
    {
        if (! $this->scoped) {
            return $query;
        }

        return $query->where(function (Builder $query): void {
            $query->whereIn('warehouse_id', $this->warehouseIds)
                ->orWhereIn('user_id', $this->agentIds)
                ->orWhereHas('distributor', fn (Builder $query) => $query->whereIn('state_id', $this->stateIds));
        });
    }
}
