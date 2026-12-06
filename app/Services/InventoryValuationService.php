<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\StockBatch;
use Illuminate\Support\Collection;

class InventoryValuationService
{
    /**
     * @return array<string, float|int>
     */
    public static function summary(?int $warehouseId = null): array
    {
        $batch = StockBatchService::valuation($warehouseId);

        $inventoryQuery = Inventory::query();
        if ($warehouseId) {
            $inventoryQuery->where('warehouse_id', $warehouseId);
        }

        $inventoryQuantity = (float) $inventoryQuery->sum('quantity');
        $unbatched = max(0, round($inventoryQuantity - (float) $batch['quantity'], 4));

        return array_merge($batch, [
            'inventory_quantity' => round($inventoryQuantity, 4),
            'unbatched_quantity' => $unbatched,
            'average_unit_cost' => (float) $batch['quantity'] > 0
                ? round((float) $batch['value'] / (float) $batch['quantity'], 4)
                : 0.0,
        ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public static function byWarehouse(?int $warehouseId = null): Collection
    {
        return StockBatch::query()
            ->where('quantity_remaining', '>', 0)
            ->when($warehouseId, fn ($query, $id) => $query->where('warehouse_id', $id))
            ->with('warehouse')
            ->get()
            ->groupBy('warehouse_id')
            ->map(fn (Collection $batches, int|string $warehouseId): array => [
                'warehouse_id' => (int) $warehouseId,
                'warehouse' => $batches->first()->warehouse?->name ?? 'Warehouse #'.$warehouseId,
                'quantity' => round((float) $batches->sum('quantity_remaining'), 4),
                'value' => round((float) $batches->sum(fn (StockBatch $batch): float => (float) $batch->quantity_remaining * (float) $batch->unit_cost), 2),
            ])
            ->sortBy('warehouse')
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public static function byProduct(?int $warehouseId = null): Collection
    {
        return StockBatch::query()
            ->where('quantity_remaining', '>', 0)
            ->when($warehouseId, fn ($query, $id) => $query->where('warehouse_id', $id))
            ->with('productType')
            ->get()
            ->groupBy(fn (StockBatch $batch): string => $batch->product_type_id.'-'.$batch->grammage)
            ->map(function (Collection $batches): array {
                $first = $batches->first();

                return [
                    'product_type_id' => $first->product_type_id,
                    'product' => $first->productType?->name ?? 'Product #'.$first->product_type_id,
                    'grammage' => $first->grammage,
                    'quantity' => round((float) $batches->sum('quantity_remaining'), 4),
                    'value' => round((float) $batches->sum(fn (StockBatch $batch): float => (float) $batch->quantity_remaining * (float) $batch->unit_cost), 2),
                ];
            })
            ->sortBy(['product', 'grammage'])
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public static function reconciliation(?int $warehouseId = null): Collection
    {
        return StockBatchService::reconciliation($warehouseId);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public static function expiredBatches(): Collection
    {
        return StockBatch::query()
            ->where('quantity_remaining', '>', 0)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<', today())
            ->with(['warehouse', 'productType'])
            ->orderBy('expiry_date')
            ->get()
            ->map(fn (StockBatch $batch): array => [
                'batch' => $batch,
                'warehouse' => $batch->warehouse?->name,
                'product' => $batch->productType?->name,
                'quantity' => (float) $batch->quantity_remaining,
                'value' => round((float) $batch->quantity_remaining * (float) $batch->unit_cost, 2),
                'expiry_date' => $batch->expiry_date,
            ]);
    }
}
