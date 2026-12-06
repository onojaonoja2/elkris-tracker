<?php

namespace App\Services;

use App\Enums\PurchaseRequisitionStatus;
use App\Models\PurchaseRequisition;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseRequisitionService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): PurchaseRequisition
    {
        self::assertViewer($actor);

        $items = self::normaliseItems($data['items'] ?? []);

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one requisition item.',
            ]);
        }

        $date = Carbon::parse($data['request_date'] ?? now());

        return DB::transaction(function () use ($data, $actor, $items, $date): PurchaseRequisition {
            $requisition = PurchaseRequisition::create([
                'number' => $data['number'] ?? DocumentNumberService::next('purchase_requisition', $date),
                'request_date' => $date->toDateString(),
                'required_date' => isset($data['required_date']) ? Carbon::parse($data['required_date'])->toDateString() : null,
                'department' => $data['department'] ?? null,
                'requested_by' => $actor->id,
                'status' => PurchaseRequisitionStatus::Draft,
                'currency' => $data['currency'] ?? 'NGN',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($items as $item) {
                $requisition->items()->create($item);
            }

            $requisition->update([
                'total_estimated' => round((float) $requisition->items()->sum('line_total'), 2),
            ]);

            return $requisition->fresh('items');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function update(PurchaseRequisition $requisition, array $data, User $actor): PurchaseRequisition
    {
        self::assertViewer($actor);

        if (! $requisition->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft requisitions can be edited.',
            ]);
        }

        $items = self::normaliseItems($data['items'] ?? []);

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one requisition item.',
            ]);
        }

        return DB::transaction(function () use ($requisition, $data, $items): PurchaseRequisition {
            $requisition->update([
                'required_date' => isset($data['required_date']) ? Carbon::parse($data['required_date'])->toDateString() : null,
                'department' => $data['department'] ?? null,
                'currency' => $data['currency'] ?? $requisition->currency,
                'notes' => $data['notes'] ?? null,
            ]);

            $requisition->items()->delete();

            foreach ($items as $item) {
                $requisition->items()->create($item);
            }

            $requisition->update([
                'total_estimated' => round((float) $requisition->items()->sum('line_total'), 2),
            ]);

            return $requisition->fresh('items');
        });
    }

    public static function submit(PurchaseRequisition $requisition, User $actor): void
    {
        self::assertViewer($actor);

        if (! $requisition->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft requisitions can be submitted.',
            ]);
        }

        $requisition->update(['status' => PurchaseRequisitionStatus::Submitted]);
    }

    public static function approve(PurchaseRequisition $requisition, User $actor): void
    {
        self::assertApprover($actor);

        if (! $requisition->isSubmitted()) {
            throw ValidationException::withMessages([
                'status' => 'Only submitted requisitions can be approved.',
            ]);
        }

        $requisition->update([
            'status' => PurchaseRequisitionStatus::Approved,
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);
    }

    public static function reject(PurchaseRequisition $requisition, User $actor, string $reason): void
    {
        self::assertApprover($actor);

        if (! $requisition->isSubmitted()) {
            throw ValidationException::withMessages([
                'status' => 'Only submitted requisitions can be rejected.',
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'A rejection reason is required.',
            ]);
        }

        $requisition->update([
            'status' => PurchaseRequisitionStatus::Rejected,
            'rejection_reason' => $reason,
        ]);
    }

    public static function cancel(PurchaseRequisition $requisition, User $actor): void
    {
        self::assertViewer($actor);

        if (in_array($requisition->status, [PurchaseRequisitionStatus::Converted, PurchaseRequisitionStatus::Cancelled], true)) {
            throw ValidationException::withMessages([
                'status' => 'This requisition can no longer be cancelled.',
            ]);
        }

        $requisition->update(['status' => PurchaseRequisitionStatus::Cancelled]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private static function normaliseItems(array $items): array
    {
        $normalised = [];

        foreach ($items as $item) {
            $quantity = max(0, (float) ($item['quantity'] ?? 0));
            $price = max(0, (float) ($item['estimated_unit_price'] ?? 0));

            if ($quantity <= 0) {
                continue;
            }

            $normalised[] = [
                'product_type_id' => $item['product_type_id'] ?? null,
                'description' => $item['description'] ?? 'Requisition item',
                'grammage' => $item['grammage'] ?? null,
                'quantity' => $quantity,
                'estimated_unit_price' => $price,
                'notes' => $item['notes'] ?? null,
            ];
        }

        return $normalised;
    }

    private static function assertViewer(User $actor): void
    {
        if (! $actor->isProcurementViewer()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to manage purchase requisitions.',
            ]);
        }
    }

    private static function assertApprover(User $actor): void
    {
        if (! $actor->isProcurementApprover()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to approve purchase requisitions.',
            ]);
        }
    }
}
