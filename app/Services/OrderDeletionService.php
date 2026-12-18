<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\StockTransferStatus;
use App\Models\AgentStock;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockTransaction;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class OrderDeletionService
{
    /**
     * Permanently delete an order, reverse every effect it had on stock and
     * balances, and purge all related records and uploaded files.
     */
    public static function delete(Order $order, int $actorId): void
    {
        $actor = User::find($actorId);

        if (! $actor || ! $order->canBeDeletedBy($actor)) {
            throw ValidationException::withMessages([
                'order' => 'Only an admin, or the EPA/Team Lead who created this undelivered order, may delete it.',
            ]);
        }

        DB::transaction(function () use ($order, $actor): void {
            $order = Order::query()
                ->with(['customer', 'products', 'assignedTo', 'user', 'invoice', 'deliveryNote'])
                ->lockForUpdate()
                ->findOrFail($order->getKey());

            if (! $order->canBeDeletedBy($actor)) {
                throw ValidationException::withMessages([
                    'order' => 'Only an admin, or the EPA/Team Lead who created this undelivered order, may delete it.',
                ]);
            }

            /** @var Collection<int, Product> $products */
            $products = $order->products;

            /** @var Collection<int, StockTransfer> $transfers */
            $transfers = StockTransfer::query()
                ->where('order_id', $order->id)
                ->lockForUpdate()
                ->get();

            $wasDelivered = $order->status === OrderStatus::Delivered;
            $deliveryFlowCompleted = $wasDelivered
                && $order->assignment_status === AssignmentStatus::Delivered
                && ! $order->is_migrated_order;

            if ($order->isStaffRaised()) {
                self::reverseStaffOrderStock($order, $products, $actor);
            } elseif ($deliveryFlowCompleted) {
                self::reverseDelivery($order, $products);
            }

            foreach ($transfers as $transfer) {
                self::reverseTransferStock($transfer);
                self::deleteTransferFiles($transfer);
                $transfer->items()->delete();
                $transfer->delete();
            }

            if ($wasDelivered && $order->customer) {
                self::reverseLifetimePurchases($order->customer, $products);
            }

            self::removeOrVoidLinkedInvoice($order, $actor);
            $order->deliveryNote?->delete();
            self::deleteOrderStockTransactions($order);
            self::deleteNotifications($order->id, $transfers->modelKeys());
            self::deleteOrderFiles($order);

            $order->delete();

            self::purgeAudits($order->id, $transfers->modelKeys());
        });
    }

    /**
     * Restore warehouse stock deducted when a staff-raised order was created.
     *
     * @param  Collection<int, Product>  $products
     */
    protected static function reverseStaffOrderStock(Order $order, Collection $products, User $actor): void
    {
        if (! $order->warehouse_id) {
            return;
        }

        foreach ($products as $product) {
            $quantity = (int) $product->quantity + (int) ($product->free_quantity ?? 0);

            if ($quantity <= 0) {
                continue;
            }

            Inventory::firstOrCreate(
                [
                    'warehouse_id' => $order->warehouse_id,
                    'product_type_id' => $product->product_type_id,
                    'grammage' => $product->grammage,
                ],
                ['quantity' => 0]
            )->increment('quantity', $quantity);
        }

        StockBatchService::restoreByReference(
            Order::class,
            $order->id,
            'Staff order #'.$order->id.' deleted',
            $actor,
        );
    }

    protected static function removeOrVoidLinkedInvoice(Order $order, User $actor): void
    {
        $invoice = $order->invoice;

        if (! $invoice instanceof Invoice || $invoice->status === InvoiceStatus::Void) {
            return;
        }

        if ($invoice->status === InvoiceStatus::Draft) {
            $invoice->delete();

            return;
        }

        if ((float) $invoice->amount_paid > 0 || (float) $invoice->amount_credited > 0 || $invoice->allocations()->exists()) {
            throw ValidationException::withMessages([
                'order' => "Cannot delete this order: invoice {$invoice->number} has payments or credits recorded. Reverse those first.",
            ]);
        }

        if ($invoice->journal_entry_id) {
            InvoiceService::void($invoice, $actor, 'Order #'.$order->id.' deleted');
        }
    }

    /**
     * Restore the stock and balance credited when an order was delivered.
     *
     * @param  Collection<int, Product>  $products
     */
    protected static function reverseDelivery(Order $order, Collection $products): void
    {
        $processor = $order->assignedTo ?? $order->user;

        if ($processor) {
            foreach ($products as $product) {
                $quantity = (int) $product->quantity + (int) ($product->free_quantity ?? 0);

                if ($quantity <= 0) {
                    continue;
                }

                $stock = AgentStock::query()
                    ->where('user_id', $processor->id)
                    ->where(function ($query) use ($product): void {
                        $query->where('product_type_id', $product->product_type_id)
                            ->orWhere('product_name', $product->product_name);
                    })
                    ->where('grammage', $product->grammage)
                    ->lockForUpdate()
                    ->first();

                if ($stock) {
                    $stock->increment('quantity', $quantity);
                } else {
                    AgentStock::create([
                        'user_id' => $processor->id,
                        'product_type_id' => $product->product_type_id,
                        'product_name' => $product->product_name,
                        'grammage' => $product->grammage,
                        'quantity' => $quantity,
                    ]);
                }
            }
        }

        $creditedUser = $order->assignedTo?->hasRole('community_sales_representative')
            ? $order->assignedTo
            : $order->user;

        if ($creditedUser) {
            $creditedUser = User::query()->lockForUpdate()->find($creditedUser->id);

            if ($creditedUser) {
                $creditedUser->forceFill([
                    'stock_balance' => max(0, (float) $creditedUser->stock_balance - (float) $order->total_price),
                ])->save();
            }
        }
    }

    /**
     * Recover stock that a warehouse dispatch moved out for this order.
     */
    protected static function reverseTransferStock(StockTransfer $transfer): void
    {
        $stockMoved = in_array($transfer->status, [
            StockTransferStatus::Dispatched,
            StockTransferStatus::Received,
            StockTransferStatus::Collected,
        ], true);

        if (! $stockMoved) {
            return;
        }

        $transfer->loadMissing('items.productType');

        foreach ($transfer->items as $item) {
            if ($transfer->from_warehouse_id) {
                Inventory::firstOrCreate(
                    [
                        'warehouse_id' => $transfer->from_warehouse_id,
                        'product_type_id' => $item->product_type_id,
                        'grammage' => $item->grammage,
                    ],
                    ['quantity' => 0]
                )->increment('quantity', $item->quantity);
            }

            if (! $transfer->to_agent_id) {
                continue;
            }

            $stock = AgentStock::query()
                ->where('user_id', $transfer->to_agent_id)
                ->where(function ($query) use ($item): void {
                    $query->where('product_type_id', $item->product_type_id)
                        ->orWhere('product_name', $item->productType?->name);
                })
                ->where('grammage', $item->grammage)
                ->lockForUpdate()
                ->first();

            if (! $stock || $stock->quantity < $item->quantity) {
                throw ValidationException::withMessages([
                    'order' => "Cannot delete this order: the destination agent no longer holds enough stock to reverse dispatch #{$transfer->id}. Reconcile the stock first.",
                ]);
            }

            $stock->decrement('quantity', $item->quantity);
        }
    }

    /**
     * @param  Collection<int, Product>  $products
     */
    protected static function reverseLifetimePurchases(Customer $customer, Collection $products): void
    {
        $purchases = $customer->lifetime_purchases ?? [];

        foreach ($products as $product) {
            $key = $product->product_name.' - '.$product->grammage.'g';

            if (! array_key_exists($key, $purchases)) {
                continue;
            }

            $purchases[$key] = max(0, (int) $purchases[$key] - (int) $product->quantity);

            if ($purchases[$key] === 0) {
                unset($purchases[$key]);
            }
        }

        $customer->update(['lifetime_purchases' => $purchases]);
    }

    /**
     * Remove stock ledger rows written for this order's deliveries and
     * warehouse dispatches.
     */
    protected static function deleteOrderStockTransactions(Order $order): void
    {
        StockTransaction::query()
            ->where(function ($query) use ($order): void {
                $query->where('disbursed_to', 'Order #'.$order->id.' delivery')
                    ->orWhere('disbursed_to', 'like', '%(Order #'.$order->id.')')
                    ->orWhere(function ($query) use ($order): void {
                        $query->where('reference_type', Order::class)
                            ->where('reference_id', $order->id);
                    });
            })
            ->delete();
    }

    /**
     * @param  array<int, int|string>  $transferIds
     */
    protected static function deleteNotifications(int $orderId, array $transferIds): void
    {
        DB::table('notifications')
            ->where(function ($query) use ($orderId, $transferIds): void {
                $query->where(function ($query) use ($orderId): void {
                    $query->where('data->resource_type', 'order')
                        ->where('data->resource_id', $orderId);
                });

                if ($transferIds !== []) {
                    $query->orWhere(function ($query) use ($transferIds): void {
                        $query->where('data->resource_type', 'stock_transfer')
                            ->whereIn('data->resource_id', $transferIds);
                    });
                }
            })
            ->delete();
    }

    protected static function deleteOrderFiles(Order $order): void
    {
        if ($order->payment_proof_path) {
            Storage::disk('s3')->delete($order->payment_proof_path);
        }
    }

    protected static function deleteTransferFiles(StockTransfer $transfer): void
    {
        if ($transfer->dispatch_papers_path) {
            $paths = json_decode($transfer->dispatch_papers_path, true);

            if (! is_array($paths)) {
                $paths = [$transfer->dispatch_papers_path];
            }

            Storage::disk(config('filament.default_filesystem_disk', 'local'))
                ->delete(array_filter($paths));
        }

        $pdfPath = storage_path('app/public/dispatch-'.$transfer->id.'.pdf');

        if (File::exists($pdfPath)) {
            File::delete($pdfPath);
        }
    }

    /**
     * @param  array<int, int|string>  $transferIds
     */
    protected static function purgeAudits(int $orderId, array $transferIds): void
    {
        $connection = config('audit.drivers.database.connection', config('database.default'));
        $table = config('audit.drivers.database.table', 'audits');

        DB::connection($connection)->table($table)
            ->where('auditable_type', Order::class)
            ->where('auditable_id', $orderId)
            ->delete();

        if ($transferIds !== []) {
            DB::connection($connection)->table($table)
                ->where('auditable_type', StockTransfer::class)
                ->whereIn('auditable_id', $transferIds)
                ->delete();
        }
    }
}
