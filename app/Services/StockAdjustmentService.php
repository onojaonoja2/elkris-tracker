<?php

namespace App\Services;

use App\Enums\StockAdjustmentStatus;
use App\Enums\StockAdjustmentType;
use App\Models\Inventory;
use App\Models\JournalEntry;
use App\Models\StockAdjustment;
use App\Models\StockTransaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockAdjustmentService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): StockAdjustment
    {
        if (! $actor->canRequestStockAdjustment()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to request stock adjustments.',
            ]);
        }

        $items = self::normaliseItems($data['items'] ?? []);

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one adjustment item.',
            ]);
        }

        if (blank($data['warehouse_id'] ?? null)) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'Select the warehouse to adjust.',
            ]);
        }

        $date = Carbon::parse($data['adjustment_date'] ?? now());

        return DB::transaction(function () use ($data, $actor, $items, $date): StockAdjustment {
            $adjustment = StockAdjustment::create([
                'reference' => $data['reference'] ?? 'ADJ-'.now()->format('YmdHis').'-'.random_int(100, 999),
                'adjustment_date' => $date->toDateString(),
                'warehouse_id' => $data['warehouse_id'],
                'type' => $data['type'] ?? StockAdjustmentType::Decrease->value,
                'status' => StockAdjustmentStatus::Pending,
                'reason' => $data['reason'] ?? 'Stock adjustment',
                'notes' => $data['notes'] ?? null,
                'requested_by' => $actor->id,
            ]);

            foreach ($items as $item) {
                $adjustment->items()->create($item);
            }

            return $adjustment->fresh('items');
        });
    }

    public static function approve(StockAdjustment $adjustment, User $actor): StockAdjustment
    {
        if (! $actor->canApproveStockAdjustment()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to approve stock adjustments.',
            ]);
        }

        $adjustment->refresh()->load('items');

        if (! $adjustment->isPending()) {
            throw ValidationException::withMessages([
                'status' => 'Only pending adjustments can be approved.',
            ]);
        }

        if ($adjustment->requested_by === $actor->id && ! $actor->hasRole('admin')) {
            throw ValidationException::withMessages([
                'status' => 'The person who requested an adjustment cannot approve it.',
            ]);
        }

        $threshold = (float) config('finance.stock_adjustment_approval_threshold', 0);

        if ($threshold > 0
            && $adjustment->totalCost() > $threshold
            && ! $actor->isSeniorFinanceApprover()) {
            throw ValidationException::withMessages([
                'status' => 'This stock adjustment exceeds the finance approval threshold and requires a General Accountant or Auditor.',
            ]);
        }

        return DB::transaction(function () use ($adjustment, $actor): StockAdjustment {
            $totalCost = 0.0;

            foreach ($adjustment->items as $item) {
                $quantity = round((float) $item->quantity, 4);

                if ($quantity <= 0) {
                    continue;
                }

                $inventory = Inventory::query()->firstOrCreate(
                    [
                        'warehouse_id' => $adjustment->warehouse_id,
                        'product_type_id' => $item->product_type_id,
                        'grammage' => $item->grammage,
                    ],
                    ['quantity' => 0],
                );

                if ($adjustment->type === StockAdjustmentType::Increase) {
                    Inventory::query()->whereKey($inventory->id)->lockForUpdate()->first()?->increment('quantity', (int) round($quantity));

                    $batch = StockBatchService::receive([
                        'warehouse_id' => $adjustment->warehouse_id,
                        'product_type_id' => $item->product_type_id,
                        'grammage' => $item->grammage,
                        'quantity' => $quantity,
                        'unit_cost' => (float) $item->unit_cost,
                        'batch_number' => $item->batch_number ?: 'ADJ-'.$adjustment->reference.'-'.$item->id,
                        'expiry_date' => $item->expiry_date,
                        'reason' => $adjustment->reason,
                    ], $actor, StockAdjustment::class, $adjustment->id);

                    $lineCost = round($quantity * (float) $batch->unit_cost, 2);
                } else {
                    $available = (float) Inventory::query()->whereKey($inventory->id)->lockForUpdate()->value('quantity');

                    if ($available < $quantity) {
                        throw ValidationException::withMessages([
                            'items' => "Insufficient stock for adjustment line {$item->id} (available: {$available}, requested: {$quantity}).",
                        ]);
                    }

                    $consumption = StockBatchService::consume(
                        $adjustment->warehouse_id,
                        $item->product_type_id,
                        $item->grammage,
                        $quantity,
                        $adjustment->reason,
                        StockAdjustment::class,
                        $adjustment->id,
                        $actor,
                        true,
                    );

                    Inventory::query()->whereKey($inventory->id)->decrement('quantity', (int) round($quantity));
                    $lineCost = (float) $consumption['cost'];
                }

                StockTransaction::create([
                    'type' => 'adjustment',
                    'transaction_date' => $adjustment->adjustment_date->toDateString(),
                    'product_type_id' => $item->product_type_id,
                    'product_name' => $item->productType?->name ?? 'Product',
                    'grammage' => $item->grammage,
                    'quantity' => (int) round($quantity),
                    'disbursed_to' => 'Adjustment '.$adjustment->reference.' - '.$adjustment->reason,
                    'reference_type' => StockAdjustment::class,
                    'reference_id' => $adjustment->id,
                    'user_id' => $actor->id,
                    'warehouse_id' => $adjustment->warehouse_id,
                ]);

                $totalCost += $lineCost;
            }

            $adjustment->update([
                'status' => StockAdjustmentStatus::Approved,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);

            if (AccountingService::configured()) {
                $entry = self::postToLedger($adjustment->fresh('items'), $actor, round($totalCost, 2));

                if ($entry) {
                    $adjustment->update(['journal_entry_id' => $entry->id]);
                }
            }

            return $adjustment->fresh(['items.productType', 'requester', 'approver', 'journalEntry']);
        });
    }

    public static function reject(StockAdjustment $adjustment, User $actor, string $reason): void
    {
        if (! $actor->canApproveStockAdjustment()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to reject stock adjustments.',
            ]);
        }

        if (! $adjustment->isPending()) {
            throw ValidationException::withMessages([
                'status' => 'Only pending adjustments can be rejected.',
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'A rejection reason is required.',
            ]);
        }

        $adjustment->update([
            'status' => StockAdjustmentStatus::Rejected,
            'rejection_reason' => $reason,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private static function normaliseItems(array $items): array
    {
        $normalised = [];

        foreach ($items as $item) {
            $quantity = round(max(0, (float) ($item['quantity'] ?? 0)), 4);

            if ($quantity <= 0 || blank($item['product_type_id'] ?? null) || blank($item['grammage'] ?? null)) {
                continue;
            }

            $normalised[] = [
                'product_type_id' => $item['product_type_id'],
                'grammage' => (int) $item['grammage'],
                'quantity' => $quantity,
                'unit_cost' => max(0, (float) ($item['unit_cost'] ?? 0)),
                'batch_number' => $item['batch_number'] ?? null,
                'expiry_date' => $item['expiry_date'] ?? null,
                'notes' => $item['notes'] ?? null,
            ];
        }

        return $normalised;
    }

    private static function postToLedger(StockAdjustment $adjustment, User $actor, float $totalCost): ?JournalEntry
    {
        if ($totalCost <= 0) {
            return null;
        }

        $inventory = AccountingService::accountFor('inventory');
        $adjustments = AccountingService::accountFor('inventory_adjustments');

        if (! $inventory || ! $adjustments) {
            return null;
        }

        $increase = $adjustment->type === StockAdjustmentType::Increase;
        $lines = $increase
            ? [
                ['account_id' => $inventory->id, 'description' => 'Stock adjustment increase', 'debit' => $totalCost, 'credit' => 0],
                ['account_id' => $adjustments->id, 'description' => 'Stock adjustment gain', 'debit' => 0, 'credit' => $totalCost],
            ]
            : [
                ['account_id' => $adjustments->id, 'description' => 'Stock adjustment loss', 'debit' => $totalCost, 'credit' => 0],
                ['account_id' => $inventory->id, 'description' => 'Stock adjustment decrease', 'debit' => 0, 'credit' => $totalCost],
            ];

        return AccountingService::createEntry([
            'entry_date' => $adjustment->adjustment_date,
            'description' => "Stock adjustment {$adjustment->reference}",
            'source_type' => StockAdjustment::class,
            'source_id' => $adjustment->id,
            'lines' => $lines,
        ], $actor);
    }
}
