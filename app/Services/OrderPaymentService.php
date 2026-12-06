<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderPaymentService
{
    public static function verify(Order $order, User $actor): void
    {
        if (! $actor->isFinanceViewer()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to verify order payments.',
            ]);
        }

        if (! $order->requiresPaymentVerification()) {
            throw ValidationException::withMessages([
                'status' => 'This order does not require payment verification.',
            ]);
        }

        if (! $order->hasPaymentProof()) {
            throw ValidationException::withMessages([
                'status' => 'A payment proof must be uploaded before verification.',
            ]);
        }

        if ($order->hasVerifiedPayment()) {
            throw ValidationException::withMessages([
                'status' => 'This order payment has already been verified.',
            ]);
        }

        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Delivered], true)) {
            throw ValidationException::withMessages([
                'status' => 'This order can no longer be verified.',
            ]);
        }

        DB::transaction(function () use ($order, $actor): void {
            if ($order->stock_source === 'warehouse') {
                $warehouseId = (int) $order->warehouse_id;

                if ($warehouseId <= 0) {
                    throw ValidationException::withMessages([
                        'warehouse_id' => 'This order has no fulfilment warehouse.',
                    ]);
                }

                if ($order->status !== OrderStatus::Pending) {
                    throw ValidationException::withMessages([
                        'status' => 'Only pending orders can be routed to a warehouse.',
                    ]);
                }

                OrderAssignmentService::routeOrderToWarehouse(
                    $order,
                    $warehouseId,
                    $order->assigned_to ?? $order->user_id,
                    $actor->id,
                );
            } else {
                $fulfiller = $order->assignedTo ?? $order->user;

                if (! $fulfiller || ! OrderAssignmentService::hasSufficientStock($fulfiller, $order)) {
                    throw ValidationException::withMessages([
                        'status' => 'The assigned CSR does not have enough stock at hand to fulfil this order.',
                    ]);
                }
            }

            $order->update([
                'payment_verified_at' => now(),
                'payment_verified_by' => $actor->id,
                'payment_rejection_reason' => null,
                'status' => OrderStatus::Assigned,
                'assignment_status' => AssignmentStatus::Accepted,
            ]);

            NotificationService::notifyUser(
                $order->assigned_to ?? $order->user_id,
                'csr_order_payment_verified',
                'Order payment verified',
                "Payment for Order #{$order->id} has been verified. You can now proceed with delivery.",
                $order->id,
                'order',
            );
        });
    }

    public static function reject(Order $order, User $actor, string $reason): void
    {
        if (! $actor->isFinanceViewer()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to reject order payments.',
            ]);
        }

        if (! $order->requiresPaymentVerification()) {
            throw ValidationException::withMessages([
                'status' => 'This order does not require payment verification.',
            ]);
        }

        if ($order->hasVerifiedPayment()) {
            throw ValidationException::withMessages([
                'status' => 'This order payment has already been verified.',
            ]);
        }

        $order->update([
            'payment_verified_at' => null,
            'payment_verified_by' => null,
            'payment_rejection_reason' => $reason,
        ]);

        NotificationService::notifyUser(
            $order->assigned_to ?? $order->user_id,
            'csr_order_payment_rejected',
            'Order payment rejected',
            "Payment for Order #{$order->id} was rejected: {$reason}",
            $order->id,
            'order',
        );
    }
}
