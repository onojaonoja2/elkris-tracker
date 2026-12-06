<?php

namespace App\Services;

use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseRequisitionStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequisition;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrderService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): PurchaseOrder
    {
        self::assertCreator($actor);

        $items = self::normaliseItems($data['items'] ?? []);

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one purchase order item.',
            ]);
        }

        if (blank($data['supplier_id'] ?? null)) {
            throw ValidationException::withMessages([
                'supplier_id' => 'Select a supplier.',
            ]);
        }

        $date = Carbon::parse($data['order_date'] ?? now());

        return DB::transaction(function () use ($data, $actor, $items, $date): PurchaseOrder {
            $order = PurchaseOrder::create([
                'number' => $data['number'] ?? DocumentNumberService::next('purchase_order', $date),
                'supplier_id' => $data['supplier_id'],
                'purchase_requisition_id' => $data['purchase_requisition_id'] ?? null,
                'warehouse_id' => $data['warehouse_id'] ?? null,
                'order_date' => $date->toDateString(),
                'expected_delivery_date' => isset($data['expected_delivery_date'])
                    ? Carbon::parse($data['expected_delivery_date'])->toDateString()
                    : null,
                'status' => PurchaseOrderStatus::Draft,
                'currency' => $data['currency'] ?? 'NGN',
                'payment_terms' => $data['payment_terms'] ?? null,
                'delivery_terms' => $data['delivery_terms'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            foreach ($items as $item) {
                $order->items()->create($item);
            }

            self::recalculateTotals($order);

            return $order->fresh(['items', 'supplier']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function update(PurchaseOrder $order, array $data, User $actor): PurchaseOrder
    {
        self::assertCreator($actor);

        if (! $order->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft purchase orders can be edited.',
            ]);
        }

        $items = self::normaliseItems($data['items'] ?? []);

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one purchase order item.',
            ]);
        }

        return DB::transaction(function () use ($order, $data, $items): PurchaseOrder {
            $order->update([
                'supplier_id' => $data['supplier_id'] ?? $order->supplier_id,
                'warehouse_id' => $data['warehouse_id'] ?? $order->warehouse_id,
                'expected_delivery_date' => isset($data['expected_delivery_date'])
                    ? Carbon::parse($data['expected_delivery_date'])->toDateString()
                    : null,
                'currency' => $data['currency'] ?? $order->currency,
                'payment_terms' => $data['payment_terms'] ?? null,
                'delivery_terms' => $data['delivery_terms'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $order->items()->delete();

            foreach ($items as $item) {
                $order->items()->create($item);
            }

            self::recalculateTotals($order);

            return $order->fresh(['items', 'supplier']);
        });
    }

    public static function submit(PurchaseOrder $order, User $actor): void
    {
        self::assertSubmitter($actor);

        if (! $order->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft purchase orders can be submitted for approval.',
            ]);
        }

        if ($order->items()->count() === 0) {
            throw ValidationException::withMessages([
                'items' => 'A purchase order must have at least one item.',
            ]);
        }

        $order->update(['status' => PurchaseOrderStatus::PendingApproval]);
    }

    public static function approve(PurchaseOrder $order, User $actor): void
    {
        self::assertApprover($actor);

        if (! $order->isPendingApproval()) {
            throw ValidationException::withMessages([
                'status' => 'Only purchase orders pending approval can be approved.',
            ]);
        }

        if ($order->created_by === $actor->id && ! $actor->hasRole('admin')) {
            throw ValidationException::withMessages([
                'status' => 'The person who created a purchase order cannot approve it.',
            ]);
        }

        $threshold = (float) config('procurement.po_approval_threshold', 0);

        if ($threshold > 0
            && (float) $order->total > $threshold
            && ! $actor->hasAnyRole(['admin', 'general_manager', 'general_accountant', 'auditor'])) {
            throw ValidationException::withMessages([
                'status' => 'This purchase order exceeds the approval threshold and requires the General Manager, General Accountant or Auditor.',
            ]);
        }

        $order->update([
            'status' => PurchaseOrderStatus::Approved,
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);
    }

    public static function reject(PurchaseOrder $order, User $actor, string $reason): void
    {
        self::assertApprover($actor);

        if (! $order->isPendingApproval()) {
            throw ValidationException::withMessages([
                'status' => 'Only purchase orders pending approval can be rejected.',
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'A rejection reason is required.',
            ]);
        }

        $order->update([
            'status' => PurchaseOrderStatus::Rejected,
            'rejection_reason' => $reason,
        ]);
    }

    public static function send(PurchaseOrder $order, User $actor): void
    {
        self::assertSender($actor);

        if ($order->status !== PurchaseOrderStatus::Approved) {
            throw ValidationException::withMessages([
                'status' => 'Only approved purchase orders can be sent to the supplier.',
            ]);
        }

        $order->update(['status' => PurchaseOrderStatus::Sent]);
    }

    public static function close(PurchaseOrder $order, User $actor): void
    {
        self::assertManager($actor);

        if (! in_array($order->status, [
            PurchaseOrderStatus::Received,
            PurchaseOrderStatus::PartiallyReceived,
        ], true)) {
            throw ValidationException::withMessages([
                'status' => 'Only received or partially received orders can be closed.',
            ]);
        }

        $order->update(['status' => PurchaseOrderStatus::Closed]);
    }

    public static function cancel(PurchaseOrder $order, User $actor): void
    {
        self::assertManager($actor);

        $order->loadMissing('items');

        if ($order->items->contains(fn (PurchaseOrderItem $item): bool => (float) $item->quantity_received > 0)) {
            throw ValidationException::withMessages([
                'status' => 'Purchase orders with received stock cannot be cancelled.',
            ]);
        }

        if (in_array($order->status, [PurchaseOrderStatus::Cancelled, PurchaseOrderStatus::Closed], true)) {
            throw ValidationException::withMessages([
                'status' => 'This purchase order can no longer be cancelled.',
            ]);
        }

        $order->update(['status' => PurchaseOrderStatus::Cancelled]);
    }

    public static function createFromRequisition(PurchaseRequisition $requisition, array $data, User $actor): PurchaseOrder
    {
        self::assertCreator($actor);

        if (! $requisition->isApproved()) {
            throw ValidationException::withMessages([
                'status' => 'Only approved requisitions can be converted to a purchase order.',
            ]);
        }

        $existing = PurchaseOrder::query()
            ->where('purchase_requisition_id', $requisition->id)
            ->whereNotIn('status', [PurchaseOrderStatus::Cancelled, PurchaseOrderStatus::Rejected])
            ->exists();

        if ($existing) {
            throw ValidationException::withMessages([
                'status' => 'This requisition already has a purchase order.',
            ]);
        }

        $requisition->loadMissing('items');

        return DB::transaction(function () use ($requisition, $data, $actor): PurchaseOrder {
            $order = self::create(array_merge($data, [
                'purchase_requisition_id' => $requisition->id,
                'items' => $requisition->items->map(fn ($item): array => [
                    'product_type_id' => $item->product_type_id,
                    'description' => $item->description,
                    'grammage' => $item->grammage,
                    'quantity_ordered' => $item->quantity,
                    'unit_price' => $item->estimated_unit_price,
                    'tax_rate' => 0,
                ])->all(),
            ]), $actor);

            $requisition->update(['status' => PurchaseRequisitionStatus::Converted]);

            return $order;
        });
    }

    public static function refreshReceiptStatus(PurchaseOrder $order): void
    {
        $order->refresh()->load('items');

        if (! in_array($order->status, [
            PurchaseOrderStatus::Approved,
            PurchaseOrderStatus::Sent,
            PurchaseOrderStatus::PartiallyReceived,
            PurchaseOrderStatus::Received,
        ], true)) {
            return;
        }

        $anyReceived = $order->items->contains(fn (PurchaseOrderItem $item): bool => (float) $item->quantity_received > 0);
        $fullyReceived = $order->items->isNotEmpty()
            && $order->items->every(fn (PurchaseOrderItem $item): bool => (float) $item->quantity_received >= (float) $item->quantity_ordered);

        $status = match (true) {
            $fullyReceived => PurchaseOrderStatus::Received,
            $anyReceived => PurchaseOrderStatus::PartiallyReceived,
            default => $order->status,
        };

        if ($status !== $order->status) {
            $order->update(['status' => $status]);
        }
    }

    public static function recalculateTotals(PurchaseOrder $order): void
    {
        $order->loadMissing('items');

        $subtotal = round((float) $order->items->sum(fn (PurchaseOrderItem $item): float => (float) $item->quantity_ordered * (float) $item->unit_price), 2);
        $taxTotal = round((float) $order->items->sum('tax_amount'), 2);

        $order->update([
            'subtotal' => $subtotal,
            'tax_total' => $taxTotal,
            'total' => round($subtotal + $taxTotal, 2),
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
            $quantity = max(0, (float) ($item['quantity_ordered'] ?? 0));
            $price = max(0, (float) ($item['unit_price'] ?? 0));

            if ($quantity <= 0) {
                continue;
            }

            $normalised[] = [
                'product_type_id' => $item['product_type_id'] ?? null,
                'description' => $item['description'] ?? 'Purchase item',
                'grammage' => $item['grammage'] ?? null,
                'quantity_ordered' => $quantity,
                'unit_price' => $price,
                'tax_rate' => max(0, (float) ($item['tax_rate'] ?? 0)),
            ];
        }

        return $normalised;
    }

    private static function assertCreator(User $actor): void
    {
        if (! $actor->isProcurementCreator()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to create or edit purchase orders.',
            ]);
        }
    }

    private static function assertSubmitter(User $actor): void
    {
        if (! $actor->isProcurementCreator() && ! $actor->isProcurementApprover()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to submit purchase orders.',
            ]);
        }
    }

    private static function assertSender(User $actor): void
    {
        if (! $actor->isProcurementCreator()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to send purchase orders.',
            ]);
        }
    }

    private static function assertManager(User $actor): void
    {
        if (! $actor->isProcurementManager()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to close or cancel purchase orders.',
            ]);
        }
    }

    private static function assertApprover(User $actor): void
    {
        if (! $actor->isProcurementApprover()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to manage purchase orders.',
            ]);
        }
    }
}
