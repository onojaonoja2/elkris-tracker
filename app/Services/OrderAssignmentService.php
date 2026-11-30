<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\OrderStatus;
use App\Enums\StockTransferStatus;
use App\Events\OrderAssigned;
use App\Events\OrderAssignmentAccepted;
use App\Events\OrderAssignmentRejected;
use App\Models\AgentStock;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\StockTransaction;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class OrderAssignmentService
{
    /**
     * Builds the query used to locate an agent's stock for a given order
     * product, matching by product type when available and falling back to
     * the product name.
     */
    public static function stockQueryForProduct(User $user, Product $product): Builder
    {
        return AgentStock::query()
            ->where('user_id', $user->id)
            ->where(function (Builder $query) use ($product) {
                $query->where('product_type_id', $product->product_type_id)
                    ->orWhere('product_name', $product->product_name);
            })
            ->where('grammage', $product->grammage);
    }

    /**
     * Aggregate the stock required to fulfil every line on an order,
     * combining repeated product/weight lines so they cannot bypass the check.
     *
     * @return array<int, array{product_type_id: ?int, product_name: string, grammage: int, quantity: int}>
     */
    public static function requiredStockLines(Order $order): array
    {
        $order->loadMissing('products');

        $lines = [];

        foreach ($order->products as $product) {
            $quantity = (int) $product->quantity + (int) ($product->free_quantity ?? 0);

            if ($quantity <= 0) {
                continue;
            }

            $key = ($product->product_type_id ?: 'name:'.$product->product_name).'|'.(int) $product->grammage;

            if (! isset($lines[$key])) {
                $lines[$key] = [
                    'product_type_id' => $product->product_type_id,
                    'product_name' => $product->product_name,
                    'grammage' => (int) $product->grammage,
                    'quantity' => 0,
                ];
            }

            $lines[$key]['quantity'] += $quantity;
        }

        return array_values($lines);
    }

    /**
     * Returns each product line the agent cannot currently fulfil.
     *
     * @return array<int, array{product_type_id: ?int, product_name: string, grammage: int, required: int, available: int}>
     */
    public static function stockShortages(User $user, Order $order, bool $lockForUpdate = false): array
    {
        $shortages = [];

        foreach (static::requiredStockLines($order) as $line) {
            $query = static::stockQueryForLine($user, $line);

            if ($lockForUpdate) {
                $query->lockForUpdate();
            }

            $available = (int) $query->sum('quantity');

            if ($available < $line['quantity']) {
                $shortages[] = [
                    'product_type_id' => $line['product_type_id'],
                    'product_name' => $line['product_name'],
                    'grammage' => $line['grammage'],
                    'required' => $line['quantity'],
                    'available' => $available,
                ];
            }
        }

        return $shortages;
    }

    /**
     * Determines whether an agent currently holds enough stock to deliver
     * every item on an order.
     */
    public static function hasSufficientStock(User $user, Order $order): bool
    {
        return static::stockShortages($user, $order) === [];
    }

    /**
     * @throws ValidationException
     */
    public static function assertSufficientStock(User $user, Order $order, bool $lockForUpdate = false): void
    {
        $shortages = static::stockShortages($user, $order, $lockForUpdate);

        if ($shortages === []) {
            return;
        }

        $details = collect($shortages)
            ->map(function (array $shortage): string {
                $productType = $shortage['product_type_id']
                    ? ProductType::find($shortage['product_type_id'])
                    : ProductType::where('name', $shortage['product_name'])->first();

                return $shortage['product_name'].' '.ProductType::formatGrammage($productType, (int) $shortage['grammage'])
                    ." (required {$shortage['required']}, available {$shortage['available']})";
            })
            ->implode('; ');

        throw ValidationException::withMessages([
            'stock' => "Insufficient stock for: {$details}.",
        ]);
    }

    /**
     * @param  array{product_type_id: ?int, product_name: string, grammage: int, quantity: int}  $line
     */
    protected static function stockQueryForLine(User $user, array $line): Builder
    {
        return AgentStock::query()
            ->where('user_id', $user->id)
            ->where(function (Builder $query) use ($line) {
                if ($line['product_type_id']) {
                    $query->where('product_type_id', $line['product_type_id'])
                        ->orWhere('product_name', $line['product_name']);
                } else {
                    $query->where('product_name', $line['product_name']);
                }
            })
            ->where('grammage', $line['grammage']);
    }

    public static function assignToCsr(Order $order, User $csr, ?string $notes = null): void
    {
        static::assertSufficientStock($csr, $order);

        DB::transaction(function () use ($order, $csr, $notes) {
            $order->update([
                'assigned_to' => $csr->id,
                'assigned_by' => auth()->id(),
                'assigned_at' => now(),
                'assignment_status' => AssignmentStatus::Assigned,
                'assignment_notes' => $notes,
                'status' => OrderStatus::Assigned,
            ]);

            OrderAssigned::dispatch($order, $csr);
        });
    }

    public static function acceptAssignment(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->getKey());

            $csr = $order->assignedTo;

            if (! $csr) {
                throw ValidationException::withMessages([
                    'assignment' => 'This order is not assigned to a CSR.',
                ]);
            }

            static::assertSufficientStock($csr, $order, true);

            $order->update([
                'assignment_status' => AssignmentStatus::Accepted,
            ]);

            OrderAssignmentAccepted::dispatch($order);
        });
    }

    public static function rejectAssignment(Order $order, ?string $reason = null): void
    {
        DB::transaction(function () use ($order, $reason) {
            $order->update([
                'assigned_to' => null,
                'assigned_by' => null,
                'assigned_at' => null,
                'assignment_status' => AssignmentStatus::None,
                'assignment_notes' => $reason,
                'status' => OrderStatus::Pending,
            ]);

            OrderAssignmentRejected::dispatch($order);
        });
    }

    /**
     * Route a pending order to a warehouse for fulfillment.
     *
     * Validates warehouse availability, stamps the order's stock source, and
     * creates a requested dispatch (StockTransfer) linked to the order so the
     * warehouse manager can dispatch it and its progress can be tracked.
     */
    public static function routeOrderToWarehouse(Order $order, int $warehouseId, ?int $fulfillerId = null, ?int $requestedBy = null): StockTransfer
    {
        return DB::transaction(function () use ($order, $warehouseId, $fulfillerId, $requestedBy) {
            $order = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($order->status !== OrderStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending orders can be routed to a warehouse.',
                ]);
            }

            if ($order->products->isEmpty()) {
                throw ValidationException::withMessages([
                    'status' => 'This order has no products to fulfill.',
                ]);
            }

            $alreadyRouted = StockTransfer::where('order_id', $order->id)
                ->whereNotIn('status', [StockTransferStatus::Cancelled])
                ->exists();

            if ($alreadyRouted) {
                throw ValidationException::withMessages([
                    'status' => 'This order already has an active warehouse dispatch request.',
                ]);
            }

            $lines = $order->products->map(fn (Product $product): array => [
                'product_type_id' => $product->product_type_id,
                'product_name' => $product->product_name,
                'grammage' => $product->grammage,
                'quantity' => $product->quantity,
            ])->all();

            StockTransferService::assertWarehouseStockAvailable($warehouseId, $lines);

            $order->update([
                'stock_source' => 'warehouse',
                'warehouse_id' => $warehouseId,
            ]);

            $transfer = StockTransfer::create([
                'from_warehouse_id' => $warehouseId,
                'to_agent_id' => $fulfillerId ?? $order->user_id,
                'requested_by' => $requestedBy ?? auth()->id(),
                'status' => StockTransferStatus::Requested,
                'source_type' => 'sales_order',
                'source_name' => "Order #{$order->id}",
                'order_id' => $order->id,
            ]);

            foreach ($order->products as $product) {
                $transfer->items()->create([
                    'product_type_id' => $product->product_type_id,
                    'grammage' => $product->grammage,
                    'quantity' => $product->quantity,
                ]);
            }

            StockTransferService::notifyWarehouseManager($transfer);

            return $transfer;
        });
    }

    public static function attachPaymentProof(Order $order, string $path, int $uploadedBy): void
    {
        DB::transaction(function () use ($order, $path, $uploadedBy) {
            $order->update([
                'payment_proof_path' => $path,
                'payment_proof_uploaded_by' => $uploadedBy,
                'payment_proof_uploaded_at' => now(),
                'payment_verified_at' => $order->requiresPaymentVerification() ? null : $order->payment_verified_at,
                'payment_verified_by' => $order->requiresPaymentVerification() ? null : $order->payment_verified_by,
                'payment_rejection_reason' => $order->requiresPaymentVerification() ? null : $order->payment_rejection_reason,
            ]);
        });
    }

    /**
     * Replace an existing payment proof with a corrected upload.
     * The previous file is removed from storage.
     */
    public static function replacePaymentProof(Order $order, string $path, int $uploadedBy): void
    {
        DB::transaction(function () use ($order, $path, $uploadedBy) {
            if (! $order->hasPaymentProof()) {
                throw ValidationException::withMessages([
                    'payment_proof_path' => 'No payment proof has been uploaded yet.',
                ]);
            }

            $oldPath = $order->payment_proof_path;

            $order->update([
                'payment_proof_path' => $path,
                'payment_proof_uploaded_by' => $uploadedBy,
                'payment_proof_uploaded_at' => now(),
                'payment_verified_at' => $order->requiresPaymentVerification() ? null : $order->payment_verified_at,
                'payment_verified_by' => $order->requiresPaymentVerification() ? null : $order->payment_verified_by,
                'payment_rejection_reason' => $order->requiresPaymentVerification() ? null : $order->payment_rejection_reason,
            ]);

            if ($oldPath && $oldPath !== $path) {
                Storage::disk('s3')->delete($oldPath);
            }
        });
    }

    public static function confirmDeliveryByCsr(Order $order): void
    {
        if (! $order->hasPaymentProof()) {
            throw ValidationException::withMessages([
                'payment_proof' => 'A payment proof must be uploaded before this order can be marked as delivered.',
            ]);
        }

        if (! $order->isPaymentClearedForDelivery()) {
            throw ValidationException::withMessages([
                'payment' => 'This order payment must be verified before delivery.',
            ]);
        }

        DB::transaction(function () use ($order) {
            $processor = $order->assignedTo;

            if ($processor) {
                static::deductStockForOrder($processor, $order);
                $processor->increment('stock_balance', $order->total_price);
            }

            $order->update([
                'status' => OrderStatus::Delivered,
                'assignment_status' => AssignmentStatus::Delivered,
            ]);
        });
    }

    /**
     * Mark any order as delivered through the proper delivery flow.
     *
     * Assigned orders are routed to the CSR or sales confirmation path based
     * on the assignee's role, keeping status and assignment status in sync so
     * every dashboard reflects the delivery. Unassigned orders must name the
     * sales personnel who handled the delivery; the order is assigned to them
     * before the sales confirmation path runs.
     */
    public static function markOrderDelivered(Order $order, ?User $salesHandler = null, ?int $actorId = null): void
    {
        $order->refresh();

        if ($order->status === OrderStatus::Delivered && $order->assignment_status === AssignmentStatus::Delivered) {
            throw ValidationException::withMessages([
                'status' => 'This order has already been marked as delivered.',
            ]);
        }

        if (! $order->hasPaymentProof()) {
            throw ValidationException::withMessages([
                'payment_proof' => 'A payment proof must be uploaded before this order can be marked as delivered.',
            ]);
        }

        $assignee = $order->assignedTo;

        if ($assignee) {
            if ($assignee->hasRole('community_sales_representative')) {
                static::confirmDeliveryByCsr($order);
            } else {
                static::confirmDeliveryBySales($order);
            }

            return;
        }

        if (! $salesHandler || ! $salesHandler->hasRole('sales')) {
            throw ValidationException::withMessages([
                'delivered_by_sales' => 'Select the sales personnel who handled the delivery.',
            ]);
        }

        DB::transaction(function () use ($order, $salesHandler, $actorId) {
            $order->update([
                'assigned_to' => $salesHandler->id,
                'assigned_by' => $actorId ?? auth()->id(),
                'assigned_at' => now(),
                'assignment_status' => AssignmentStatus::Accepted,
            ]);
        });

        static::confirmDeliveryBySales($order->fresh());
    }

    /**
     * Sync helper for order edit forms: when an edit leaves an order with a
     * delivered status but an out-of-sync assignment status, run it through
     * the delivery flow. Migrated and already-synced orders are no-ops.
     */
    public static function completeDeliveredEdit(Order $order, mixed $handlerId): void
    {
        $order->refresh();

        if ($order->is_migrated_order
            || $order->status !== OrderStatus::Delivered
            || $order->assignment_status === AssignmentStatus::Delivered) {
            return;
        }

        $handler = filled($handlerId) ? User::find($handlerId) : null;

        static::markOrderDelivered($order, $handler, auth()->id());
    }

    public static function confirmDeliveryBySales(Order $order): void
    {
        if (! $order->hasPaymentProof()) {
            throw ValidationException::withMessages([
                'payment_proof' => 'A payment proof must be uploaded before this order can be marked as delivered.',
            ]);
        }

        DB::transaction(function () use ($order) {
            $processor = $order->assignedTo;

            if ($processor) {
                static::deductStockForOrder($processor, $order);
            }

            $creator = $order->user;
            if ($creator) {
                $creator->increment('stock_balance', $order->total_price);
            }

            $order->update([
                'status' => OrderStatus::Delivered,
                'assignment_status' => AssignmentStatus::Delivered,
            ]);
        });
    }

    /**
     * Deduct the aggregated order quantities from the processor's stock and
     * write one stock-ledger row per order line.
     */
    protected static function deductStockForOrder(User $processor, Order $order): void
    {
        foreach (static::requiredStockLines($order) as $line) {
            $stocks = static::stockQueryForLine($processor, $line)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $available = (int) $stocks->sum('quantity');

            if ($available < $line['quantity']) {
                $productType = $line['product_type_id']
                    ? ProductType::find($line['product_type_id'])
                    : ProductType::where('name', $line['product_name'])->first();

                throw ValidationException::withMessages([
                    'stock' => 'Insufficient stock for '.$line['product_name'].' ('.ProductType::formatGrammage($productType, (int) $line['grammage'])."). Available: {$available}, required: {$line['quantity']}.",
                ]);
            }

            $remaining = $line['quantity'];

            foreach ($stocks as $stock) {
                if ($remaining <= 0) {
                    break;
                }

                $take = min($remaining, (int) $stock->quantity);

                if ($take <= 0) {
                    continue;
                }

                $stock->decrement('quantity', $take);
                $remaining -= $take;
            }
        }

        foreach ($order->products as $product) {
            $quantity = (int) $product->quantity + (int) ($product->free_quantity ?? 0);

            if ($quantity <= 0) {
                continue;
            }

            StockTransaction::create([
                'type' => 'disbursed',
                'transaction_date' => now()->toDateString(),
                'product_type_id' => $product->product_type_id,
                'product_name' => $product->product_name,
                'grammage' => $product->grammage,
                'quantity' => $quantity,
                'disbursed_to' => 'Order #'.$order->id.' delivery',
                'user_id' => $processor->id,
            ]);
        }
    }
}
