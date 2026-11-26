<?php

namespace App\Services;

use App\Enums\GoodsReceiptStatus;
use App\Enums\LandedCostAllocationMethod;
use App\Enums\LandedCostStatus;
use App\Models\GoodsReceiptNoteItem;
use App\Models\LandedCost;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockBatch;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LandedCostService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): LandedCost
    {
        self::assertViewer($actor);

        if (blank($data['purchase_order_id'] ?? null) && blank($data['shipment_id'] ?? null)) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'Select a purchase order or shipment for this landed cost.',
            ]);
        }

        $date = Carbon::parse($data['cost_date'] ?? now());

        return DB::transaction(function () use ($data, $actor, $date): LandedCost {
            $cost = LandedCost::create([
                'number' => $data['number'] ?? DocumentNumberService::next('landed_cost', $date),
                'supplier_id' => $data['supplier_id'] ?? null,
                'purchase_order_id' => $data['purchase_order_id'] ?? null,
                'shipment_id' => $data['shipment_id'] ?? null,
                'cost_date' => $date->toDateString(),
                'cost_type' => $data['cost_type'] ?? 'other',
                'description' => $data['description'] ?? 'Landed cost',
                'amount' => round((float) ($data['amount'] ?? 0), 2),
                'currency' => $data['currency'] ?? 'NGN',
                'allocation_method' => $data['allocation_method'] ?? LandedCostAllocationMethod::Value->value,
                'status' => LandedCostStatus::Draft,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            self::recalculateAllocations($cost);

            return $cost->fresh('allocations');
        });
    }

    public static function recalculateAllocations(LandedCost $cost): void
    {
        if ((float) $cost->amount <= 0) {
            return;
        }

        $order = $cost->purchase_order_id
            ? PurchaseOrder::query()->with('items')->find($cost->purchase_order_id)
            : $cost->shipment?->purchaseOrder?->load('items');

        if (! $order) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'The landed cost must be linked to a purchase order.',
            ]);
        }

        $receiptItems = GoodsReceiptNoteItem::query()
            ->whereHas('goodsReceiptNote', function ($query) use ($order): void {
                $query->where('purchase_order_id', $order->id)
                    ->where('status', GoodsReceiptStatus::Posted->value);
            })
            ->with('goodsReceiptNote')
            ->get()
            ->filter(fn (GoodsReceiptNoteItem $item): bool => (float) $item->quantity_received - (float) $item->quantity_rejected > 0);

        $method = $cost->allocation_method ?? LandedCostAllocationMethod::Value;

        $basis = $receiptItems->isNotEmpty()
            ? $receiptItems->map(fn (GoodsReceiptNoteItem $item): array => [
                'goods_receipt_note_item_id' => $item->id,
                'purchase_order_item_id' => $item->purchase_order_item_id,
                'basis' => self::basisForReceiptItem($item, $method),
            ])->filter(fn (array $row): bool => $row['basis'] > 0)->values()
            : $order->items->map(fn (PurchaseOrderItem $item): array => [
                'goods_receipt_note_item_id' => null,
                'purchase_order_item_id' => $item->id,
                'basis' => self::basisForOrderItem($item, $method),
            ])->filter(fn (array $row): bool => $row['basis'] > 0)->values();

        if ($basis->isEmpty()) {
            throw ValidationException::withMessages([
                'amount' => 'There is no received stock to allocate this landed cost against.',
            ]);
        }

        $totalBasis = round((float) $basis->sum('basis'), 2);

        if ($totalBasis <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'The allocation basis is zero.',
            ]);
        }

        $remaining = round((float) $cost->amount, 2);

        DB::transaction(function () use ($cost, $basis, $totalBasis, &$remaining): void {
            $cost->allocations()->delete();

            foreach ($basis as $index => $row) {
                $isLast = $index === $basis->count() - 1;
                $allocated = $isLast
                    ? $remaining
                    : round((float) $cost->amount * $row['basis'] / $totalBasis, 2);
                $remaining = round($remaining - $allocated, 2);

                $cost->allocations()->create([
                    'goods_receipt_note_item_id' => $row['goods_receipt_note_item_id'],
                    'purchase_order_item_id' => $row['purchase_order_item_id'],
                    'basis_amount' => round($row['basis'], 2),
                    'allocated_amount' => $allocated,
                ]);
            }
        });
    }

    public static function post(LandedCost $cost, User $actor): LandedCost
    {
        self::assertViewer($actor);

        $cost->refresh()->load('allocations');

        if (! $cost->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft landed costs can be posted.',
            ]);
        }

        if ($cost->allocations->isEmpty()) {
            self::recalculateAllocations($cost);
            $cost->refresh()->load('allocations');
        }

        if (! AccountingService::configured()) {
            throw ValidationException::withMessages([
                'status' => 'The chart of accounts is not configured.',
            ]);
        }

        DB::transaction(function () use ($cost, $actor): void {
            $entry = AccountingPostingService::postLandedCost($cost, $actor);

            if (! $entry) {
                throw ValidationException::withMessages([
                    'status' => 'The inventory and payable accounts are required before posting landed costs.',
                ]);
            }

            foreach ($cost->allocations as $allocation) {
                if (! $allocation->goods_receipt_note_item_id) {
                    continue;
                }

                $batches = StockBatch::query()
                    ->where('goods_receipt_note_item_id', $allocation->goods_receipt_note_item_id)
                    ->get();

                $totalQuantity = (float) $batches->sum('quantity_received');

                if ($totalQuantity <= 0) {
                    continue;
                }

                $perUnit = round((float) $allocation->allocated_amount / $totalQuantity, 4);

                foreach ($batches as $batch) {
                    $batch->increment('unit_cost', $perUnit);
                }
            }

            $cost->update([
                'status' => LandedCostStatus::Posted,
                'journal_entry_id' => $entry->id,
                'posted_at' => now(),
                'posted_by' => $actor->id,
            ]);
        });

        return $cost->fresh(['allocations', 'journalEntry']);
    }

    public static function cancel(LandedCost $cost, User $actor): void
    {
        self::assertViewer($actor);

        if (! $cost->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft landed costs can be cancelled.',
            ]);
        }

        $cost->update(['status' => LandedCostStatus::Cancelled]);
    }

    private static function basisForReceiptItem(GoodsReceiptNoteItem $item, LandedCostAllocationMethod $method): float
    {
        $quantity = max(0, (float) $item->quantity_received - (float) $item->quantity_rejected);

        return match ($method) {
            LandedCostAllocationMethod::Quantity => $quantity,
            LandedCostAllocationMethod::Weight => $quantity * max(1, (int) $item->grammage),
            default => $quantity * (float) $item->unit_cost,
        };
    }

    private static function basisForOrderItem(PurchaseOrderItem $item, LandedCostAllocationMethod $method): float
    {
        $quantity = max(0, (float) $item->quantity_ordered);

        return match ($method) {
            LandedCostAllocationMethod::Quantity => $quantity,
            LandedCostAllocationMethod::Weight => $quantity * max(1, (int) $item->grammage),
            default => $quantity * (float) $item->unit_price,
        };
    }

    private static function assertViewer(User $actor): void
    {
        if (! $actor->isProcurementViewer() && ! $actor->isFinanceViewer()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to manage landed costs.',
            ]);
        }
    }
}
