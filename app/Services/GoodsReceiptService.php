<?php

namespace App\Services;

use App\Enums\GoodsReceiptStatus;
use App\Enums\StockBatchStatus;
use App\Models\GoodsReceiptNote;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\StockBatch;
use App\Models\StockBatchMovement;
use App\Models\StockTransaction;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GoodsReceiptService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): GoodsReceiptNote
    {
        self::assertCreator($actor);

        $order = PurchaseOrder::query()->with(['supplier', 'items'])->find($data['purchase_order_id'] ?? null);

        if (! $order) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'Select a valid purchase order.',
            ]);
        }

        if (! $order->canReceive()) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'This purchase order is not open for receiving.',
            ]);
        }

        $warehouseId = (int) ($data['warehouse_id'] ?? $order->warehouse_id ?? 0);

        if ($warehouseId <= 0 || ! Warehouse::query()->whereKey($warehouseId)->exists()) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'Select the warehouse receiving this delivery.',
            ]);
        }

        $items = self::normaliseItems($data['items'] ?? [], $order);

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one received item.',
            ]);
        }

        $date = Carbon::parse($data['received_date'] ?? now());

        return DB::transaction(function () use ($data, $actor, $order, $warehouseId, $items, $date): GoodsReceiptNote {
            $receipt = GoodsReceiptNote::create([
                'number' => $data['number'] ?? DocumentNumberService::next('goods_receipt_note', $date),
                'purchase_order_id' => $order->id,
                'supplier_id' => $order->supplier_id,
                'warehouse_id' => $warehouseId,
                'received_date' => $date->toDateString(),
                'status' => GoodsReceiptStatus::Draft,
                'received_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            foreach ($items as $item) {
                $receipt->items()->create($item);
            }

            return $receipt->fresh(['items.productType', 'purchaseOrder', 'supplier', 'warehouse']);
        });
    }

    public static function post(GoodsReceiptNote $receipt, User $actor): GoodsReceiptNote
    {
        self::assertReceiver($actor);

        $receipt->refresh()->load(['items.productType', 'purchaseOrder.items']);

        if (! $receipt->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft goods receipt notes can be posted.',
            ]);
        }

        $order = $receipt->purchaseOrder;

        if (! $order || ! $order->canReceive()) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'The purchase order is not open for receiving.',
            ]);
        }

        return DB::transaction(function () use ($receipt, $actor, $order): GoodsReceiptNote {
            foreach ($receipt->items as $item) {
                $orderItem = $item->purchase_order_item_id
                    ? $order->items->firstWhere('id', $item->purchase_order_item_id)
                    : null;

                if (! $orderItem) {
                    throw ValidationException::withMessages([
                        'items' => 'Every receipt line must be linked to a purchase order line.',
                    ]);
                }

                $accepted = round((float) $item->quantity_received - (float) $item->quantity_rejected, 2);

                if ($accepted <= 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Every receipt line needs an accepted quantity greater than zero.',
                    ]);
                }

                if ($accepted > $orderItem->remainingQuantity() + 0.005) {
                    throw ValidationException::withMessages([
                        'items' => "Receipt for {$item->description} exceeds the remaining ordered quantity.",
                    ]);
                }

                if (! $item->product_type_id || ! $item->grammage) {
                    throw ValidationException::withMessages([
                        'items' => 'Every received product must have a product type and grammage.',
                    ]);
                }

                $inventory = Inventory::query()->firstOrCreate(
                    [
                        'warehouse_id' => $receipt->warehouse_id,
                        'product_type_id' => $item->product_type_id,
                        'grammage' => $item->grammage,
                    ],
                    ['quantity' => 0],
                );

                $inventory->increment('quantity', (int) round($accepted));

                $productType = $item->productType ?? ProductType::find($item->product_type_id);

                StockTransaction::create([
                    'type' => 'received',
                    'transaction_date' => $receipt->received_date->toDateString(),
                    'product_type_id' => $item->product_type_id,
                    'product_name' => $productType?->name ?? $item->description,
                    'grammage' => $item->grammage,
                    'quantity' => (int) round($accepted),
                    'disbursed_to' => 'GRN '.$receipt->number,
                    'reference_type' => GoodsReceiptNote::class,
                    'reference_id' => $receipt->id,
                    'user_id' => $actor->id,
                    'warehouse_id' => $receipt->warehouse_id,
                ]);

                $batch = StockBatch::create([
                    'warehouse_id' => $receipt->warehouse_id,
                    'product_type_id' => $item->product_type_id,
                    'grammage' => $item->grammage,
                    'batch_number' => $item->batch_number ?: 'GRN-'.$receipt->number.'-'.$item->id,
                    'manufacturing_date' => $item->manufacturing_date,
                    'expiry_date' => $item->expiry_date,
                    'quantity_received' => $accepted,
                    'quantity_remaining' => $accepted,
                    'unit_cost' => (float) $item->unit_cost,
                    'status' => $item->batch_status ?? StockBatchStatus::Available,
                    'supplier_id' => $receipt->supplier_id,
                    'goods_receipt_note_item_id' => $item->id,
                ]);

                StockBatchMovement::create([
                    'stock_batch_id' => $batch->id,
                    'warehouse_id' => $batch->warehouse_id,
                    'product_type_id' => $batch->product_type_id,
                    'grammage' => $batch->grammage,
                    'batch_number' => $batch->batch_number,
                    'movement_type' => 'in',
                    'quantity' => $accepted,
                    'unit_cost' => (float) $batch->unit_cost,
                    'total_cost' => round($accepted * (float) $batch->unit_cost, 2),
                    'reference_type' => GoodsReceiptNote::class,
                    'reference_id' => $receipt->id,
                    'reason' => 'Goods receipt',
                    'user_id' => $actor->id,
                    'occurred_at' => now(),
                ]);

                $orderItem->increment('quantity_received', $accepted);
            }

            $receipt->update([
                'status' => GoodsReceiptStatus::Posted,
                'received_by' => $actor->id,
            ]);

            PurchaseOrderService::refreshReceiptStatus($order);

            if (AccountingService::configured()) {
                $entry = AccountingPostingService::postGoodsReceipt($receipt->fresh('items'), $actor);

                if ($entry) {
                    $receipt->update(['journal_entry_id' => $entry->id]);
                }
            }

            return $receipt->fresh(['items.productType', 'purchaseOrder', 'supplier', 'warehouse', 'journalEntry']);
        });
    }

    public static function cancel(GoodsReceiptNote $receipt, User $actor): void
    {
        self::assertReceiver($actor);

        if (! $receipt->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft goods receipt notes can be cancelled.',
            ]);
        }

        $receipt->update(['status' => GoodsReceiptStatus::Cancelled]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private static function normaliseItems(array $items, PurchaseOrder $order): array
    {
        $normalised = [];

        foreach ($items as $item) {
            $orderItem = $order->items->firstWhere('id', $item['purchase_order_item_id'] ?? null);

            if (! $orderItem) {
                continue;
            }

            $received = max(0, (float) ($item['quantity_received'] ?? 0));
            $rejected = max(0, (float) ($item['quantity_rejected'] ?? 0));

            if ($received <= 0) {
                continue;
            }

            $normalised[] = [
                'purchase_order_item_id' => $orderItem->id,
                'product_type_id' => $item['product_type_id'] ?? $orderItem->product_type_id,
                'description' => $item['description'] ?? $orderItem->description,
                'grammage' => $item['grammage'] ?? $orderItem->grammage,
                'quantity_received' => $received,
                'quantity_rejected' => min($rejected, $received),
                'unit_cost' => max(0, (float) ($item['unit_cost'] ?? $orderItem->unit_price)),
                'batch_number' => $item['batch_number'] ?? null,
                'manufacturing_date' => $item['manufacturing_date'] ?? null,
                'expiry_date' => $item['expiry_date'] ?? null,
                'batch_status' => $item['batch_status'] ?? StockBatchStatus::Available->value,
                'notes' => $item['notes'] ?? null,
            ];
        }

        return $normalised;
    }

    private static function assertCreator(User $actor): void
    {
        if (! $actor->canCreateGoodsReceipts()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to create goods receipt notes.',
            ]);
        }
    }

    private static function assertReceiver(User $actor): void
    {
        if (! $actor->isProcurementReceiver()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to receive procurement stock.',
            ]);
        }
    }
}
