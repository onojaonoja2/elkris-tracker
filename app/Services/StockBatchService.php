<?php

namespace App\Services;

use App\Enums\StockBatchStatus;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\StockBatch;
use App\Models\StockBatchMovement;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StockBatchService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function receive(array $data, ?User $actor = null, ?string $referenceType = null, ?int $referenceId = null): StockBatch
    {
        $quantity = round((float) ($data['quantity'] ?? 0), 4);

        if ($quantity <= 0) {
            throw new \InvalidArgumentException('Batch quantity must be greater than zero.');
        }

        $batch = StockBatch::create([
            'warehouse_id' => $data['warehouse_id'],
            'product_type_id' => $data['product_type_id'],
            'grammage' => (int) $data['grammage'],
            'batch_number' => $data['batch_number'] ?? 'BATCH-'.now()->format('YmdHis').'-'.random_int(100, 999),
            'manufacturing_date' => $data['manufacturing_date'] ?? null,
            'expiry_date' => $data['expiry_date'] ?? null,
            'quantity_received' => $quantity,
            'quantity_remaining' => $quantity,
            'unit_cost' => round((float) ($data['unit_cost'] ?? 0), 4),
            'status' => $data['status'] ?? StockBatchStatus::Available,
            'supplier_id' => $data['supplier_id'] ?? null,
            'goods_receipt_note_item_id' => $data['goods_receipt_note_item_id'] ?? null,
        ]);

        self::recordMovement($batch, 'in', $quantity, [
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'reason' => $data['reason'] ?? 'Stock received',
            'user_id' => $actor?->id,
            'occurred_at' => $data['received_at'] ?? now(),
        ]);

        return $batch;
    }

    /**
     * @return array{quantity: float, cost: float, unit_cost: float, lines: array<int, array<string, mixed>>}
     */
    public static function consume(
        int $warehouseId,
        int $productTypeId,
        int $grammage,
        float $quantity,
        string $reason,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?User $actor = null,
        bool $fefo = true,
        ?CarbonInterface $asOf = null,
    ): array {
        $remaining = round(max(0, $quantity), 4);

        if ($remaining <= 0) {
            return ['quantity' => 0.0, 'cost' => 0.0, 'unit_cost' => 0.0, 'lines' => []];
        }

        $query = StockBatch::query()
            ->where('warehouse_id', $warehouseId)
            ->where('product_type_id', $productTypeId)
            ->where('grammage', $grammage)
            ->where('status', StockBatchStatus::Available->value)
            ->where('quantity_remaining', '>', 0)
            ->where(function ($query): void {
                $query->whereNull('expiry_date')
                    ->orWhereDate('expiry_date', '>=', today());
            })
            ->lockForUpdate();

        if ($asOf) {
            $query->whereDate('created_at', '<=', Carbon::parse($asOf)->toDateString());
        }

        if ($fefo) {
            $query->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('expiry_date')
                ->orderBy('manufacturing_date')
                ->orderBy('id');
        } else {
            $query->orderByRaw('CASE WHEN manufacturing_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('manufacturing_date')
                ->orderBy('id');
        }

        $batches = $query->get();
        $consumed = 0.0;
        $cost = 0.0;
        $lines = [];

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $take = min($remaining, (float) $batch->quantity_remaining);
            $take = round($take, 4);

            if ($take <= 0) {
                continue;
            }

            $batch->decrement('quantity_remaining', $take);

            if ((float) $batch->fresh()->quantity_remaining <= 0) {
                $batch->update(['quantity_remaining' => 0]);
            }

            $lineCost = round($take * (float) $batch->unit_cost, 2);
            $consumed += $take;
            $cost += $lineCost;

            self::recordMovement($batch, 'out', $take, [
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reason' => $reason,
                'user_id' => $actor?->id,
                'occurred_at' => now(),
            ]);

            $lines[] = [
                'stock_batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'quantity' => $take,
                'unit_cost' => (float) $batch->unit_cost,
                'total_cost' => $lineCost,
                'expiry_date' => $batch->expiry_date,
            ];

            $remaining = round($remaining - $take, 4);
        }

        return [
            'quantity' => round($consumed, 4),
            'cost' => round($cost, 2),
            'unit_cost' => $consumed > 0 ? round($cost / $consumed, 4) : 0.0,
            'lines' => $lines,
        ];
    }

    /**
     * @return Collection<int, array{stock_batch: StockBatch, quantity: float, unit_cost: float, total_cost: float}>
     */
    public static function pickFefo(
        int $warehouseId,
        int $productTypeId,
        int $grammage,
        float $quantity,
    ): Collection {
        $remaining = round(max(0, $quantity), 4);

        return StockBatch::query()
            ->where('warehouse_id', $warehouseId)
            ->where('product_type_id', $productTypeId)
            ->where('grammage', $grammage)
            ->where('status', StockBatchStatus::Available->value)
            ->where('quantity_remaining', '>', 0)
            ->where(function ($query): void {
                $query->whereNull('expiry_date')
                    ->orWhereDate('expiry_date', '>=', today());
            })
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expiry_date')
            ->orderBy('manufacturing_date')
            ->orderBy('id')
            ->get()
            ->map(function (StockBatch $batch) use (&$remaining): ?array {
                if ($remaining <= 0) {
                    return null;
                }

                $take = round(min($remaining, (float) $batch->quantity_remaining), 4);
                $remaining = round($remaining - $take, 4);

                return [
                    'stock_batch' => $batch,
                    'quantity' => $take,
                    'unit_cost' => (float) $batch->unit_cost,
                    'total_cost' => round($take * (float) $batch->unit_cost, 2),
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * @return array{quantity: float, value: float, expired_quantity: float, expired_value: float, quarantine_quantity: float, quarantine_value: float}
     */
    public static function valuation(?int $warehouseId = null): array
    {
        $query = StockBatch::query()->where('quantity_remaining', '>', 0);

        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }

        $batches = $query->get();

        $expired = $batches->filter(fn (StockBatch $batch): bool => $batch->expiry_date && $batch->expiry_date->isBefore(today()));
        $quarantine = $batches->where('status', StockBatchStatus::Quarantine);

        return [
            'quantity' => round((float) $batches->sum('quantity_remaining'), 4),
            'value' => round((float) $batches->sum(fn (StockBatch $batch): float => (float) $batch->quantity_remaining * (float) $batch->unit_cost), 2),
            'expired_quantity' => round((float) $expired->sum('quantity_remaining'), 4),
            'expired_value' => round((float) $expired->sum(fn (StockBatch $batch): float => (float) $batch->quantity_remaining * (float) $batch->unit_cost), 2),
            'quarantine_quantity' => round((float) $quarantine->sum('quantity_remaining'), 4),
            'quarantine_value' => round((float) $quarantine->sum(fn (StockBatch $batch): float => (float) $batch->quantity_remaining * (float) $batch->unit_cost), 2),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public static function reconciliation(?int $warehouseId = null): Collection
    {
        $inventoryQuery = Inventory::query()->with(['warehouse', 'productType']);

        if ($warehouseId) {
            $inventoryQuery->where('warehouse_id', $warehouseId);
        }

        $inventories = $inventoryQuery->get()->keyBy(
            fn (Inventory $inventory): string => "{$inventory->warehouse_id}-{$inventory->product_type_id}-{$inventory->grammage}"
        );

        $batchQuery = DB::table('stock_batches')
            ->where('quantity_remaining', '>', 0)
            ->selectRaw('warehouse_id, product_type_id, grammage, SUM(quantity_remaining) as batch_quantity, SUM(quantity_remaining * unit_cost) as batch_value')
            ->groupBy('warehouse_id', 'product_type_id', 'grammage');

        if ($warehouseId) {
            $batchQuery->where('warehouse_id', $warehouseId);
        }

        $batches = $batchQuery->get()->keyBy(
            fn ($row): string => "{$row->warehouse_id}-{$row->product_type_id}-{$row->grammage}"
        );

        $keys = $inventories->keys()->merge($batches->keys())->unique();

        $productTypes = ProductType::query()
            ->whereIn('id', $batches->pluck('product_type_id')->merge($inventories->pluck('product_type_id'))->unique())
            ->get()
            ->keyBy('id');

        return $keys->map(function (string $key) use ($inventories, $batches, $productTypes): array {
            [$warehouseId, $productTypeId, $grammage] = array_map('intval', explode('-', $key));
            $inventory = $inventories->get($key);
            $batch = $batches->get($key);
            $inventoryQuantity = (float) ($inventory?->quantity ?? 0);
            $batchQuantity = (float) ($batch->batch_quantity ?? 0);

            return [
                'warehouse_id' => $warehouseId,
                'warehouse' => $inventory?->warehouse?->name ?? 'Warehouse #'.$warehouseId,
                'product_type_id' => $productTypeId,
                'product' => $productTypes->get($productTypeId)?->name ?? 'Product #'.$productTypeId,
                'grammage' => $grammage,
                'inventory_quantity' => round($inventoryQuantity, 4),
                'batch_quantity' => round($batchQuantity, 4),
                'variance' => round($inventoryQuantity - $batchQuantity, 4),
                'batch_value' => round((float) ($batch->batch_value ?? 0), 2),
            ];
        })->sortBy(['warehouse', 'product', 'grammage'])->values();
    }

    /**
     * Restore batches consumed under a given source record.
     */
    public static function restoreByReference(
        string $referenceType,
        int $referenceId,
        string $reason,
        ?User $actor = null,
    ): void {
        $movements = StockBatchMovement::query()
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->where('movement_type', 'out')
            ->get()
            ->groupBy('stock_batch_id');

        foreach ($movements as $batchId => $batchMovements) {
            $quantity = round((float) $batchMovements->sum('quantity'), 4);

            if ($quantity <= 0) {
                continue;
            }

            $batch = StockBatch::query()->lockForUpdate()->find($batchId);

            if (! $batch) {
                continue;
            }

            $batch->increment('quantity_remaining', $quantity);

            self::recordMovement($batch, 'in', $quantity, [
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reason' => $reason,
                'user_id' => $actor?->id,
                'occurred_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private static function recordMovement(StockBatch $batch, string $type, float $quantity, array $extra = []): void
    {
        StockBatchMovement::create([
            'stock_batch_id' => $batch->id,
            'warehouse_id' => $batch->warehouse_id,
            'product_type_id' => $batch->product_type_id,
            'grammage' => $batch->grammage,
            'batch_number' => $batch->batch_number,
            'movement_type' => $type,
            'quantity' => $quantity,
            'unit_cost' => (float) $batch->unit_cost,
            'total_cost' => round($quantity * (float) $batch->unit_cost, 2),
            'reference_type' => $extra['reference_type'] ?? null,
            'reference_id' => $extra['reference_id'] ?? null,
            'reason' => $extra['reason'] ?? null,
            'user_id' => $extra['user_id'] ?? null,
            'occurred_at' => $extra['occurred_at'] ?? now(),
        ]);
    }
}
