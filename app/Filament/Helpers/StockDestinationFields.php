<?php

namespace App\Filament\Helpers;

use App\Models\User;
use App\Models\Warehouse;
use App\Support\WarehouseOptions;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class StockDestinationFields
{
    /**
     * @return array<int, Select>
     */
    public static function make(?User $sourceAgent = null, ?string $sourceAgentField = null): array
    {
        return [
            Select::make('to_warehouse_id')
                ->label('Destination Warehouse')
                ->options(fn (): array => WarehouseOptions::for())
                ->searchable()
                ->live()
                ->requiredWithout('to_agent_id')
                ->afterStateUpdated(fn (Set $set, $state) => $state
                    ? $set('to_agent_id', null)
                    : null),

            Select::make('to_agent_id')
                ->label('Destination Agent')
                ->options(function (Get $get) use ($sourceAgent, $sourceAgentField): array {
                    $excludeAgentId = $sourceAgent?->getKey();

                    if ($sourceAgentField) {
                        $selectedAgentId = $get($sourceAgentField);
                        $excludeAgentId = $selectedAgentId ? (int) $selectedAgentId : null;
                    }

                    return self::agentOptions($excludeAgentId ? (int) $excludeAgentId : null);
                })
                ->searchable()
                ->live()
                ->requiredWithout('to_warehouse_id')
                ->afterStateUpdated(fn (Set $set, $state) => $state
                    ? $set('to_warehouse_id', null)
                    : null),
        ];
    }

    /**
     * @return array<int|string, string>
     */
    public static function agentOptions(?int $excludeAgentId = null): array
    {
        $user = auth()->user();

        $query = User::query()
            ->where('is_active', true)
            ->whereIn('role', ['community_sales_representative', 'area_sales_manager', 'open_market', 'retail_market']);

        if ($user?->hasRole('supervisor')) {
            $query->where(function ($query) use ($user) {
                $query->where('lead_id', $user->id)
                    ->orWhere('portfolio_agent_id', $user->id);
            });
        }

        if ($excludeAgentId) {
            $query->where('id', '!=', $excludeAgentId);
        }

        return $query->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @param  array{to_warehouse_id?: int|string|null, to_agent_id?: int|string|null}  $data
     */
    public static function label(array $data): string
    {
        $warehouseId = $data['to_warehouse_id'] ?? null;

        if ($warehouseId) {
            return Warehouse::whereKey($warehouseId)->value('name') ?? 'Warehouse #'.$warehouseId;
        }

        $agentId = $data['to_agent_id'] ?? null;

        if ($agentId) {
            return User::whereKey($agentId)->value('name') ?? 'Agent #'.$agentId;
        }

        return 'the selected destination';
    }
}
