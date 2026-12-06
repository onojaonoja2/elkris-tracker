<?php

namespace App\Services;

use App\Enums\DamageSource;
use App\Models\DamagedInventory;
use App\Models\DamagedStockReturn;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WarehouseDamageService
{
    /**
     * Record damage against a warehouse's stock. Warehouse inventory is
     * deducted immediately and the damaged pieces are added to damaged
     * inventory in the same transaction.
     *
     * @param  array{warehouse_id?: int|string|null, items?: array<int, array<string, mixed>>}  $data
     * @return string The damage batch identifier shared by every line.
     */
    public static function record(array $data, int $managerId): string
    {
        $manager = User::find($managerId);

        if (! $manager?->canManageWarehouses()) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'Only warehouse managers can record warehouse damage.',
            ]);
        }

        $warehouseId = (int) ($data['warehouse_id'] ?? 0);

        if (
            $warehouseId <= 0
            || ! Warehouse::whereKey($warehouseId)
                ->where('manager_id', $managerId)
                ->where('is_active', true)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'You can only record damage for warehouses you manage.',
            ]);
        }

        $items = self::normaliseItems($data['items'] ?? []);

        return DB::transaction(function () use ($items, $warehouseId, $managerId): string {
            $inventories = self::lockInventoryRows($warehouseId, $items);

            $insufficient = [];

            foreach ($items as $key => $item) {
                $available = isset($inventories[$key]) ? $inventories[$key]->quantity : 0;

                if ($available < $item['quantity']) {
                    $productType = ProductType::find($item['product_type_id']);

                    $insufficient[] = "{$item['product_name']} ".ProductType::formatGrammage($productType, $item['grammage'])." (requested: {$item['quantity']}, available: {$available})";
                }
            }

            if ($insufficient !== []) {
                throw ValidationException::withMessages([
                    'items' => 'Insufficient warehouse stock: '.implode(', ', $insufficient),
                ]);
            }

            $batchId = (string) Str::uuid();

            foreach ($items as $key => $item) {
                $inventories[$key]->decrement('quantity', $item['quantity']);

                StockBatchService::consume(
                    $warehouseId,
                    $item['product_type_id'],
                    $item['grammage'],
                    (float) $item['quantity'],
                    'Warehouse damage',
                    DamagedStockReturn::class,
                    null,
                    User::find($managerId),
                    true,
                );

                $return = DamagedStockReturn::create([
                    'user_id' => $managerId,
                    'warehouse_id' => $warehouseId,
                    'product_type_id' => $item['product_type_id'],
                    'grammage' => $item['grammage'],
                    'quantity' => $item['quantity'],
                    'reason' => $item['reason'],
                    'status' => 'approved',
                    'source' => DamageSource::WarehouseDamage->value,
                    'damage_batch_id' => $batchId,
                    'approved_by' => $managerId,
                    'approved_at' => now(),
                ]);

                DamagedInventory::create([
                    'damaged_stock_return_id' => $return->id,
                    'warehouse_id' => $warehouseId,
                    'product_type_id' => $item['product_type_id'],
                    'grammage' => $item['grammage'],
                    'quantity' => $item['quantity'],
                    'status' => 'in_stock',
                ]);
            }

            return $batchId;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<string, array{product_type_id: int, product_name: string, grammage: int, quantity: int, reason: ?string}>
     */
    protected static function normaliseItems(array $lines): array
    {
        $items = [];
        $productTypeIds = [];

        foreach ($lines as $line) {
            $productTypeId = (int) ($line['product_type_id'] ?? 0);
            $grammage = (int) ($line['grammage'] ?? 0);
            $quantity = (int) ($line['quantity'] ?? 0);

            if ($productTypeId <= 0 || $grammage <= 0 || $quantity <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Every damaged item needs a product, weight and quantity greater than zero.',
                ]);
            }

            $key = "{$productTypeId}-{$grammage}";

            if (! isset($items[$key])) {
                $items[$key] = [
                    'product_type_id' => $productTypeId,
                    'product_name' => '',
                    'grammage' => $grammage,
                    'quantity' => 0,
                    'reasons' => [],
                ];
            }

            $items[$key]['quantity'] += $quantity;

            $reason = trim((string) ($line['reason'] ?? ''));

            if ($reason !== '') {
                $items[$key]['reasons'][] = $reason;
            }

            $productTypeIds[$productTypeId] = true;
        }

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one damaged item.',
            ]);
        }

        $productTypes = ProductType::query()
            ->whereIn('id', array_keys($productTypeIds))
            ->where('is_active', true)
            ->pluck('name', 'id');

        $invalidProductTypes = array_diff(array_keys($productTypeIds), $productTypes->keys()->all());

        if ($invalidProductTypes !== []) {
            throw ValidationException::withMessages([
                'items' => 'One or more selected products are not available.',
            ]);
        }

        foreach ($items as &$item) {
            $item['product_name'] = (string) $productTypes[$item['product_type_id']];
            $item['reason'] = $item['reasons'] === []
                ? null
                : implode('; ', array_unique($item['reasons']));

            unset($item['reasons']);
        }

        return $items;
    }

    /**
     * @param  array<string, array{product_type_id: int, product_name: string, grammage: int, quantity: int, reason: ?string}>  $items
     * @return Collection<string, Inventory>
     */
    protected static function lockInventoryRows(int $warehouseId, array $items): Collection
    {
        return Inventory::query()
            ->where('warehouse_id', $warehouseId)
            ->where(function ($query) use ($items): void {
                foreach ($items as $item) {
                    $query->orWhere(function ($sub) use ($item): void {
                        $sub->where('product_type_id', $item['product_type_id'])
                            ->where('grammage', $item['grammage']);
                    });
                }
            })
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (Inventory $inventory): string => "{$inventory->product_type_id}-{$inventory->grammage}");
    }
}
