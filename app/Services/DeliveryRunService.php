<?php

namespace App\Services;

use App\Enums\DeliveryRunStatus;
use App\Enums\DeliveryStopStatus;
use App\Enums\OrderStatus;
use App\Enums\StockTransferStatus;
use App\Models\DeliveryRun;
use App\Models\DeliveryStop;
use App\Models\Order;
use App\Models\ProofOfDelivery;
use App\Models\StockTransfer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryRunService
{
    /**
     * @return array<int, string>
     */
    public static function eligibleOrders(): array
    {
        return Order::query()
            ->whereIn('status', [
                OrderStatus::Pending,
                OrderStatus::Assigned,
                OrderStatus::Dispatched,
            ])
            ->whereDoesntHave('deliveryStops', fn ($query) => $query->whereHas(
                'deliveryRun',
                fn ($query) => $query->whereIn('status', [
                    DeliveryRunStatus::Planned,
                    DeliveryRunStatus::Dispatched,
                    DeliveryRunStatus::Completed,
                ]),
            ))
            ->with('customer')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (Order $order): array => [
                $order->id => "#{$order->id} - ".($order->customer?->customer_name ?? 'Customer').' ('.$order->status->getLabel().')',
            ])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function eligibleStockTransfers(): array
    {
        return StockTransfer::query()
            ->whereIn('status', [
                StockTransferStatus::Approved,
                StockTransferStatus::Dispatched,
            ])
            ->whereDoesntHave('deliveryStops', fn ($query) => $query->whereHas(
                'deliveryRun',
                fn ($query) => $query->whereIn('status', [
                    DeliveryRunStatus::Planned,
                    DeliveryRunStatus::Dispatched,
                    DeliveryRunStatus::Completed,
                ]),
            ))
            ->with(['fromWarehouse', 'toWarehouse', 'toAgent'])
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (StockTransfer $transfer): array => [
                $transfer->id => "#{$transfer->id} - ".self::transferLabel($transfer),
            ])
            ->all();
    }

    public static function addOrderStop(DeliveryRun $run, int $orderId): DeliveryStop
    {
        if (! $run->isPlanned()) {
            throw ValidationException::withMessages([
                'delivery_run' => 'Stops can only be added to a planned delivery run.',
            ]);
        }

        $order = Order::findOrFail($orderId);

        if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::Assigned, OrderStatus::Dispatched], true)) {
            throw ValidationException::withMessages([
                'order_id' => 'This order is not available for delivery.',
            ]);
        }

        if ($order->deliveryStops()->whereHas('deliveryRun', fn ($query) => $query->whereIn('status', [
            DeliveryRunStatus::Planned,
            DeliveryRunStatus::Dispatched,
            DeliveryRunStatus::Completed,
        ]))->exists()) {
            throw ValidationException::withMessages([
                'order_id' => 'This order is already on a delivery run.',
            ]);
        }

        return $run->stops()->create([
            'sequence' => self::nextSequence($run),
            'deliverable_type' => Order::class,
            'deliverable_id' => $order->id,
            'status' => DeliveryStopStatus::Pending,
        ]);
    }

    public static function addStockTransferStop(DeliveryRun $run, int $transferId): DeliveryStop
    {
        if (! $run->isPlanned()) {
            throw ValidationException::withMessages([
                'delivery_run' => 'Stops can only be added to a planned delivery run.',
            ]);
        }

        $transfer = StockTransfer::findOrFail($transferId);

        if (! in_array($transfer->status, [StockTransferStatus::Approved, StockTransferStatus::Dispatched], true)) {
            throw ValidationException::withMessages([
                'stock_transfer_id' => 'This stock transfer is not available for delivery.',
            ]);
        }

        if ($transfer->deliveryStops()->whereHas('deliveryRun', fn ($query) => $query->whereIn('status', [
            DeliveryRunStatus::Planned,
            DeliveryRunStatus::Dispatched,
            DeliveryRunStatus::Completed,
        ]))->exists()) {
            throw ValidationException::withMessages([
                'stock_transfer_id' => 'This stock transfer is already on a delivery run.',
            ]);
        }

        return $run->stops()->create([
            'sequence' => self::nextSequence($run),
            'deliverable_type' => StockTransfer::class,
            'deliverable_id' => $transfer->id,
            'status' => DeliveryStopStatus::Pending,
        ]);
    }

    public static function dispatch(DeliveryRun $run): void
    {
        if (! $run->isPlanned()) {
            throw ValidationException::withMessages([
                'status' => 'Only planned delivery runs can be dispatched.',
            ]);
        }

        $run->update([
            'status' => DeliveryRunStatus::Dispatched,
            'dispatched_at' => now(),
        ]);
    }

    public static function complete(DeliveryRun $run): void
    {
        if (! $run->isDispatched()) {
            throw ValidationException::withMessages([
                'status' => 'Only dispatched delivery runs can be completed.',
            ]);
        }

        if ($run->stops()->where('status', DeliveryStopStatus::Pending)->exists()) {
            throw ValidationException::withMessages([
                'status' => 'All delivery stops must be resolved before the run is completed.',
            ]);
        }

        $run->update([
            'status' => DeliveryRunStatus::Completed,
            'completed_at' => now(),
        ]);
    }

    public static function cancel(DeliveryRun $run, string $reason): void
    {
        if (! $run->canBeEdited()) {
            throw ValidationException::withMessages([
                'status' => 'Only planned or dispatched delivery runs can be cancelled.',
            ]);
        }

        DB::transaction(function () use ($run, $reason): void {
            if ($run->isDispatched()) {
                $run->stops()
                    ->where('status', DeliveryStopStatus::Pending->value)
                    ->get()
                    ->each(fn (DeliveryStop $stop) => $stop->update([
                        'status' => DeliveryStopStatus::Returned,
                        'failure_reason' => 'Delivery run cancelled: '.$reason,
                    ]));
            }

            $run->update([
                'status' => DeliveryRunStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
        });
    }

    public static function markStopDelivered(DeliveryStop $stop, array $data, int $userId): ProofOfDelivery
    {
        if (! $stop->isPending()) {
            throw ValidationException::withMessages([
                'status' => 'Only pending stops can be marked as delivered.',
            ]);
        }

        if (! $stop->deliveryRun->isDispatched()) {
            throw ValidationException::withMessages([
                'status' => 'The delivery run must be dispatched before a stop can be completed.',
            ]);
        }

        $filePath = is_array($data['file_path'] ?? null)
            ? (reset($data['file_path']) ?: null)
            : ($data['file_path'] ?? null);

        $originalName = is_array($data['original_name'] ?? null)
            ? (reset($data['original_name']) ?: null)
            : ($data['original_name'] ?? null);

        if (! $filePath) {
            throw ValidationException::withMessages([
                'file_path' => 'A proof of delivery file is required.',
            ]);
        }

        return DB::transaction(function () use ($stop, $data, $filePath, $originalName, $userId): ProofOfDelivery {
            $proof = $stop->proofOfDelivery()->updateOrCreate(
                ['delivery_stop_id' => $stop->id],
                [
                    'file_path' => $filePath,
                    'original_name' => $originalName,
                    'received_by_name' => $data['received_by_name'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'captured_by' => $userId,
                    'captured_at' => now(),
                ],
            );

            $stop->update([
                'status' => DeliveryStopStatus::Delivered,
                'delivered_at' => now(),
                'recipient_name' => $data['received_by_name'] ?? $stop->recipient_name,
                'failure_reason' => null,
            ]);

            self::completeIfAllResolved($stop->deliveryRun);

            return $proof;
        });
    }

    public static function markStopFailed(DeliveryStop $stop, string $reason): void
    {
        if (! $stop->isPending() || ! $stop->deliveryRun->isDispatched()) {
            throw ValidationException::withMessages([
                'status' => 'Only pending stops on a dispatched run can be marked as failed.',
            ]);
        }

        DB::transaction(function () use ($stop, $reason): void {
            $stop->update([
                'status' => DeliveryStopStatus::Failed,
                'failure_reason' => $reason,
            ]);

            self::completeIfAllResolved($stop->deliveryRun);
        });
    }

    public static function markStopReturned(DeliveryStop $stop, string $reason): void
    {
        if (! $stop->isPending() || ! $stop->deliveryRun->isDispatched()) {
            throw ValidationException::withMessages([
                'status' => 'Only pending stops on a dispatched run can be marked as returned.',
            ]);
        }

        DB::transaction(function () use ($stop, $reason): void {
            $stop->update([
                'status' => DeliveryStopStatus::Returned,
                'failure_reason' => $reason,
            ]);

            self::completeIfAllResolved($stop->deliveryRun);
        });
    }

    public static function nextSequence(DeliveryRun $run): int
    {
        return (int) $run->stops()->max('sequence') + 1;
    }

    private static function completeIfAllResolved(?DeliveryRun $run): void
    {
        if (! $run?->isDispatched()) {
            return;
        }

        if ($run->stops()->where('status', DeliveryStopStatus::Pending)->exists()) {
            return;
        }

        $run->update([
            'status' => DeliveryRunStatus::Completed,
            'completed_at' => now(),
        ]);
    }

    private static function transferLabel(StockTransfer $transfer): string
    {
        $destination = $transfer->toWarehouse?->name
            ?? $transfer->toAgent?->name
            ?? 'Destination';

        $origin = $transfer->fromWarehouse?->name ?? 'Warehouse';

        return "{$origin} to {$destination}";
    }
}
