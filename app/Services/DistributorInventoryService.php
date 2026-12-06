<?php

namespace App\Services;

use App\Models\DamagedStockReturn;
use App\Models\DistributorInventory;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\StockTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DistributorInventoryService
{
    public static function syncFromCount(StockCount $record): void
    {
        if (! $record->distributor_id) {
            return;
        }

        DB::transaction(function () use ($record): void {
            if ($record->is_additional_count) {
                foreach ($record->items as $item) {
                    self::incrementInventory(
                        $record->distributor_id,
                        (int) $item->product_type_id,
                        (int) $item->grammage,
                        (int) $item->quantity,
                    );

                    self::logTransaction(
                        $record->distributor_id,
                        $item,
                        'received',
                        (int) ($record->user_id ?? $record->approved_by),
                        'Additional distributor count #'.$record->id,
                    );
                }

                return;
            }

            DistributorInventory::query()
                ->where('distributor_id', $record->distributor_id)
                ->delete();

            foreach ($record->items as $item) {
                DistributorInventory::query()->create([
                    'distributor_id' => $record->distributor_id,
                    'product_type_id' => $item->product_type_id,
                    'grammage' => $item->grammage,
                    'quantity' => $item->quantity,
                ]);
            }
        });
    }

    public static function deductForSale(SalesRecord $record): void
    {
        if (! $record->distributor_id) {
            return;
        }

        DB::transaction(function () use ($record): void {
            foreach ($record->products ?? [] as $product) {
                $productType = self::resolveProductType($product);
                $quantity = (int) ($product['quantity'] ?? 0);

                if (! $productType || $quantity <= 0) {
                    continue;
                }

                $inventory = DistributorInventory::query()
                    ->where('distributor_id', $record->distributor_id)
                    ->where('product_type_id', $productType->id)
                    ->where('grammage', (int) $product['grammage'])
                    ->lockForUpdate()
                    ->first();

                if (! $inventory || $inventory->quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'products' => 'Insufficient distributor inventory for '.$productType->name.' (available: '.($inventory?->quantity ?? 0).').',
                    ]);
                }
            }

            foreach ($record->products ?? [] as $product) {
                $productType = self::resolveProductType($product);
                $quantity = (int) ($product['quantity'] ?? 0);

                if (! $productType || $quantity <= 0) {
                    continue;
                }

                DistributorInventory::query()
                    ->where('distributor_id', $record->distributor_id)
                    ->where('product_type_id', $productType->id)
                    ->where('grammage', (int) $product['grammage'])
                    ->decrement('quantity', $quantity);

                self::logTransaction(
                    $record->distributor_id,
                    $product,
                    'disbursed',
                    (int) $record->agent_id,
                    'Distributor sale #'.$record->id,
                );
            }
        });
    }

    public static function restoreForSale(SalesRecord $record): void
    {
        if (! $record->distributor_id) {
            return;
        }

        DB::transaction(function () use ($record): void {
            foreach ($record->products ?? [] as $product) {
                $productType = self::resolveProductType($product);
                $quantity = (int) ($product['quantity'] ?? 0);

                if (! $productType || $quantity <= 0) {
                    continue;
                }

                self::incrementInventory(
                    $record->distributor_id,
                    $productType->id,
                    (int) $product['grammage'],
                    $quantity,
                );

                self::logTransaction(
                    $record->distributor_id,
                    $product,
                    'received',
                    (int) $record->agent_id,
                    'Distributor sale #'.$record->id.' reversed',
                );
            }
        });
    }

    public static function reduceForDamagedReturn(DamagedStockReturn $record): void
    {
        if (! $record->distributor_id) {
            return;
        }

        DB::transaction(function () use ($record): void {
            $inventory = DistributorInventory::query()
                ->where('distributor_id', $record->distributor_id)
                ->where('product_type_id', $record->product_type_id)
                ->where('grammage', $record->grammage)
                ->lockForUpdate()
                ->first();

            if (! $inventory || $inventory->quantity < $record->quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'The distributor does not have enough stock for this damaged return.',
                ]);
            }

            $inventory->decrement('quantity', $record->quantity);

            StockTransaction::query()->create([
                'type' => 'disbursed',
                'transaction_date' => now()->toDateString(),
                'product_type_id' => $record->product_type_id,
                'product_name' => $record->productType?->name ?? 'Unknown',
                'grammage' => $record->grammage,
                'quantity' => $record->quantity,
                'disbursed_to' => 'Damaged return #'.$record->id,
                'user_id' => $record->supervisor_approved_by ?? $record->user_id,
                'distributor_id' => $record->distributor_id,
            ]);
        });
    }

    private static function incrementInventory(int $distributorId, int $productTypeId, int $grammage, int $quantity): void
    {
        DistributorInventory::query()
            ->firstOrCreate(
                [
                    'distributor_id' => $distributorId,
                    'product_type_id' => $productTypeId,
                    'grammage' => $grammage,
                ],
                ['quantity' => 0],
            )
            ->increment('quantity', $quantity);
    }

    private static function logTransaction(int $distributorId, StockCountItem|array $item, string $type, int $userId, string $description): void
    {
        $productTypeId = is_array($item) ? ($item['product_type_id'] ?? null) : $item->product_type_id;
        $productName = is_array($item) ? ($item['product_name'] ?? null) : $item->product_name;
        $grammage = is_array($item) ? ($item['grammage'] ?? 0) : $item->grammage;
        $quantity = is_array($item) ? ($item['quantity'] ?? 0) : $item->quantity;

        StockTransaction::query()->create([
            'type' => $type,
            'transaction_date' => now()->toDateString(),
            'product_type_id' => $productTypeId,
            'product_name' => $productName ?? ProductType::find($productTypeId)?->name ?? 'Unknown',
            'grammage' => (int) $grammage,
            'quantity' => (int) $quantity,
            'disbursed_to' => $description,
            'user_id' => $userId,
            'distributor_id' => $distributorId,
        ]);
    }

    private static function resolveProductType(array $product): ?ProductType
    {
        if (! empty($product['product_type_id'])) {
            return ProductType::find($product['product_type_id']);
        }

        return ProductType::query()->where('name', $product['product_name'] ?? null)->first();
    }
}
