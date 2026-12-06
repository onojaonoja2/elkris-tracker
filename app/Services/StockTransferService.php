<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\StockTransferStatus;
use App\Models\AgentStock;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\StockTransaction;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\ProductTypeOptions;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockTransferService
{
    /**
     * Validate that the warehouse has enough stock for the given lines.
     *
     * @param  array<int, array{product_type_id: ?int, product_name: ?string, grammage: int, quantity: int}>  $lines
     */
    public static function assertWarehouseStockAvailable(int $warehouseId, array $lines): void
    {
        $inventories = Inventory::where('warehouse_id', $warehouseId)
            ->where(function ($query) use ($lines) {
                foreach ($lines as $line) {
                    $query->orWhere(function ($q) use ($line) {
                        $q->where('product_type_id', $line['product_type_id'])
                            ->where('grammage', $line['grammage']);
                    });
                }
            })
            ->get()
            ->keyBy(fn (Inventory $inventory) => "{$inventory->warehouse_id}-{$inventory->product_type_id}-{$inventory->grammage}");

        $insufficient = [];

        foreach ($lines as $line) {
            $key = "{$warehouseId}-{$line['product_type_id']}-{$line['grammage']}";
            $available = $inventories[$key]->quantity ?? 0;

            if ($available < $line['quantity']) {
                $productType = isset($line['product_type_id']) ? ProductType::find($line['product_type_id']) : ProductType::where('name', $line['product_name'] ?? null)->first();
                $insufficient[] = ($line['product_name'] ?? 'Unknown').' '.ProductType::formatGrammage($productType, (int) $line['grammage'])." (requested: {$line['quantity']}, available: {$available})";
            }
        }

        if (! empty($insufficient)) {
            throw ValidationException::withMessages([
                'items' => 'Insufficient warehouse stock: '.implode(', ', $insufficient),
            ]);
        }
    }

    /**
     * Notify the warehouse manager that a dispatch is needed for a transfer.
     */
    public static function notifyWarehouseManager(StockTransfer $transfer): void
    {
        $managerId = Warehouse::whereKey($transfer->from_warehouse_id)->value('manager_id');

        if (! $managerId) {
            return;
        }

        NotificationService::notifyUser(
            $managerId,
            'stock_dispatch_requested',
            'Stock dispatch requested',
            "Dispatch #{$transfer->id} ({$transfer->source_name}) is awaiting dispatch from your warehouse.",
            $transfer->id,
            'stock_transfer'
        );
    }

    /**
     * Dispatch a requested transfer from the warehouse manager's dashboard.
     *
     * Locks the warehouse inventory rows, validates availability, deducts the
     * stock and marks the transfer as dispatched. For sales orders the goods
     * are handed to the sales agent's stock immediately so that delivery can
     * be confirmed from stock at hand later.
     */
    public static function dispatchByWarehouse(StockTransfer $record, int $dispatcherId): void
    {
        DB::transaction(function () use ($record, $dispatcherId) {
            $record = StockTransfer::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($record->status, [StockTransferStatus::Requested, StockTransferStatus::Approved], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only requested or approved transfers can be dispatched.',
                ]);
            }

            $warehouseId = $record->from_warehouse_id;

            if (! $warehouseId) {
                throw ValidationException::withMessages([
                    'status' => 'This transfer has no source warehouse.',
                ]);
            }

            $record->load('items.productType');

            $lines = $record->items->map(fn ($item): array => [
                'product_type_id' => $item->product_type_id,
                'product_name' => $item->productType?->name ?? 'Unknown',
                'grammage' => $item->grammage,
                'quantity' => $item->quantity,
            ])->all();

            if ($record->to_agent_id) {
                ProductTypeOptions::assertAgentVisibleLines($lines);
            }

            $inventories = Inventory::where('warehouse_id', $warehouseId)
                ->where(function ($query) use ($lines) {
                    foreach ($lines as $line) {
                        $query->orWhere(function ($q) use ($line) {
                            $q->where('product_type_id', $line['product_type_id'])
                                ->where('grammage', $line['grammage']);
                        });
                    }
                })
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (Inventory $inventory) => "{$inventory->warehouse_id}-{$inventory->product_type_id}-{$inventory->grammage}");

            $insufficient = [];

            foreach ($lines as $line) {
                $key = "{$warehouseId}-{$line['product_type_id']}-{$line['grammage']}";
                $available = $inventories[$key]->quantity ?? 0;

                if ($available < $line['quantity']) {
                    $productType = isset($line['product_type_id']) ? ProductType::find($line['product_type_id']) : ProductType::where('name', $line['product_name'] ?? null)->first();
                    $insufficient[] = "{$line['product_name']} ".ProductType::formatGrammage($productType, (int) $line['grammage'])." (requested: {$line['quantity']}, available: {$available})";
                }
            }

            if (! empty($insufficient)) {
                throw ValidationException::withMessages([
                    'status' => 'Insufficient warehouse stock: '.implode(', ', $insufficient),
                ]);
            }

            foreach ($lines as $line) {
                $key = "{$warehouseId}-{$line['product_type_id']}-{$line['grammage']}";

                $inventories[$key]->decrement('quantity', $line['quantity']);

                $consumption = StockBatchService::consume(
                    $warehouseId,
                    $line['product_type_id'],
                    $line['grammage'],
                    (float) $line['quantity'],
                    'Stock transfer dispatch',
                    StockTransfer::class,
                    $record->id,
                    auth()->user(),
                    true,
                );

                $item = $record->items->first(fn (StockTransferItem $candidate): bool => (int) $candidate->product_type_id === (int) $line['product_type_id']
                    && (int) $candidate->grammage === (int) $line['grammage']);

                $item?->update([
                    'unit_cost' => $consumption['unit_cost'],
                    'total_cost' => $consumption['cost'],
                ]);

                StockTransaction::create([
                    'type' => 'disbursed',
                    'transaction_date' => now()->toDateString(),
                    'product_type_id' => $line['product_type_id'],
                    'product_name' => $line['product_name'],
                    'grammage' => $line['grammage'],
                    'quantity' => $line['quantity'],
                    'disbursed_to' => $record->to_agent_id
                        ? "Dispatched to Agent #{$record->to_agent_id} ({$record->source_name})"
                        : "Dispatched ({$record->source_name})",
                    'user_id' => $record->to_agent_id ?? $dispatcherId,
                    'warehouse_id' => $warehouseId,
                ]);

                if ($record->source_type === 'sales_order' && $record->to_agent_id) {
                    AgentStock::firstOrCreate(
                        [
                            'user_id' => $record->to_agent_id,
                            'product_type_id' => $line['product_type_id'],
                            'product_name' => $line['product_name'],
                            'grammage' => $line['grammage'],
                        ],
                        ['quantity' => 0]
                    )->increment('quantity', $line['quantity']);
                }
            }

            $record->update([
                'status' => StockTransferStatus::Dispatched,
                'dispatched_by' => $dispatcherId,
            ]);
        });
    }

    public static function receive(StockTransfer $record, array $items): void
    {
        DB::transaction(function () use ($record, $items) {
            $record->load('items.productType');

            $alreadyDispatched = $record->status === StockTransferStatus::Dispatched;

            foreach ($items as $itemData) {
                $item = $record->items->firstWhere('id', $itemData['item_id']);
                if (! $item) {
                    continue;
                }

                $accepted = (int) ($itemData['accepted_quantity'] ?? $item->quantity);
                $rejected = (int) ($itemData['rejected_quantity'] ?? 0);

                $item->update([
                    'rejected_quantity' => $rejected,
                    'rejection_reason' => $rejected > 0 ? ($itemData['rejection_reason'] ?? null) : null,
                ]);

                $accepted = min($accepted, $item->quantity);

                if ($accepted > 0) {
                    if ($record->to_warehouse_id) {
                        Inventory::firstOrCreate(
                            [
                                'warehouse_id' => $record->to_warehouse_id,
                                'product_type_id' => $item->product_type_id,
                                'grammage' => $item->grammage,
                            ],
                            ['quantity' => 0]
                        )->increment('quantity', $accepted);

                        StockBatchService::receive([
                            'warehouse_id' => $record->to_warehouse_id,
                            'product_type_id' => $item->product_type_id,
                            'grammage' => $item->grammage,
                            'quantity' => $accepted,
                            'unit_cost' => (float) $item->unit_cost,
                            'batch_number' => 'TRF-'.$record->id.'-'.$item->id,
                            'reason' => 'Stock transfer received',
                            'received_at' => now(),
                        ], auth()->user(), StockTransfer::class, $record->id);
                    }

                    if ($record->to_agent_id && $record->source_type !== 'sales_order') {
                        AgentStock::firstOrCreate(
                            [
                                'user_id' => $record->to_agent_id,
                                'product_type_id' => $item->product_type_id,
                                'product_name' => $item->productType?->name ?? 'Unknown',
                                'grammage' => $item->grammage,
                            ],
                            ['quantity' => 0]
                        )->increment('quantity', $accepted);
                    }
                }
            }

            if (! $alreadyDispatched && $record->from_warehouse_id) {
                $inventories = Inventory::where(function ($q) use ($record) {
                    foreach ($record->items as $item) {
                        $q->orWhere(function ($sub) use ($record, $item) {
                            $sub->where('warehouse_id', $record->from_warehouse_id)
                                ->where('product_type_id', $item->product_type_id)
                                ->where('grammage', $item->grammage);
                        });
                    }
                })->get()->keyBy(fn ($inv) => "{$inv->warehouse_id}-{$inv->product_type_id}-{$inv->grammage}");

                foreach ($record->items as $item) {
                    $key = "{$record->from_warehouse_id}-{$item->product_type_id}-{$item->grammage}";
                    if (isset($inventories[$key])) {
                        $deductQty = max(0, $item->quantity - $item->rejected_quantity);
                        $inventories[$key]->decrement('quantity', $deductQty);

                        $consumption = StockBatchService::consume(
                            $record->from_warehouse_id,
                            $item->product_type_id,
                            $item->grammage,
                            (float) $deductQty,
                            'Stock transfer receipt',
                            StockTransfer::class,
                            $record->id,
                            auth()->user(),
                            true,
                        );

                        $item->update([
                            'unit_cost' => $consumption['unit_cost'],
                            'total_cost' => $consumption['cost'],
                        ]);
                    }
                }
            }

            if (! $alreadyDispatched && $record->from_agent_id) {
                $agentStocks = AgentStock::where('user_id', $record->from_agent_id)
                    ->whereIn('grammage', $record->items->pluck('grammage'))
                    ->get()->keyBy(fn ($s) => "{$s->user_id}-{$s->product_type_id}-{$s->grammage}");

                foreach ($record->items as $item) {
                    $key = "{$record->from_agent_id}-{$item->product_type_id}-{$item->grammage}";
                    $stock = $agentStocks[$key] ?? AgentStock::where('user_id', $record->from_agent_id)
                        ->where('product_name', $item->productType?->name ?? 'Unknown')
                        ->where('grammage', $item->grammage)
                        ->first();

                    if ($stock) {
                        $deductQty = max(0, $item->quantity - $item->rejected_quantity);
                        $stock->decrement('quantity', $deductQty);
                    }
                }
            }

            $record->update([
                'status' => StockTransferStatus::Received,
                'received_by' => auth()->id(),
                'received_at' => now(),
            ]);
        });
    }

    public static function approve(StockTransfer $record, bool $validateInventory = false): void
    {
        DB::transaction(function () use ($record, $validateInventory) {
            if ($record->to_agent_id) {
                $record->loadMissing('items');

                ProductTypeOptions::assertAgentVisibleLines(
                    $record->items->map(fn ($item): array => [
                        'product_type_id' => $item->product_type_id,
                        'grammage' => $item->grammage,
                    ])->all()
                );
            }

            if ($validateInventory) {
                $insufficientItems = [];

                $record->load('items.productType');

                $inventories = Inventory::where(function ($q) use ($record) {
                    foreach ($record->items as $item) {
                        $q->orWhere(function ($sub) use ($record, $item) {
                            $sub->where('warehouse_id', $record->from_warehouse_id)
                                ->where('product_type_id', $item->product_type_id)
                                ->where('grammage', $item->grammage);
                        });
                    }
                })->get()->keyBy(fn ($inv) => "{$inv->warehouse_id}-{$inv->product_type_id}-{$inv->grammage}");

                foreach ($record->items as $item) {
                    $key = "{$record->from_warehouse_id}-{$item->product_type_id}-{$item->grammage}";
                    $available = isset($inventories[$key]) ? $inventories[$key]->quantity : 0;

                    if ($available < $item->quantity) {
                        $productName = $item->productType?->name ?? 'Unknown';
                        $insufficientItems[] = "{$productName} ".ProductType::formatGrammage($item->productType, (int) $item->grammage)." (requested: {$item->quantity}, available: {$available})";
                    }
                }

                if (! empty($insufficientItems)) {
                    Notification::make()
                        ->title('Insufficient stock in warehouse')
                        ->body('The following items have insufficient stock:'.PHP_EOL.implode(PHP_EOL, $insufficientItems))
                        ->danger()
                        ->send();

                    return;
                }
            }

            $record->update([
                'status' => StockTransferStatus::Approved,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);
        });
    }

    public static function reject(StockTransfer $record, string $reason): void
    {
        DB::transaction(function () use ($record, $reason) {
            $record->update([
                'status' => StockTransferStatus::Cancelled,
                'rejection_reason' => $reason,
            ]);
        });
    }

    /**
     * Cancel a transfer. When the transfer was already dispatched, the
     * deducted stock is returned to the source warehouse before the transfer
     * is marked as cancelled.
     */
    public static function cancel(StockTransfer $record, ?string $reason = null, ?int $actorId = null): void
    {
        DB::transaction(function () use ($record, $reason, $actorId) {
            $record = StockTransfer::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if ($record->isSalesRecordRequest()) {
                throw ValidationException::withMessages([
                    'status' => 'Sales record stock requests cannot be cancelled here.',
                ]);
            }

            if (! in_array($record->status, [
                StockTransferStatus::Draft,
                StockTransferStatus::Requested,
                StockTransferStatus::Approved,
                StockTransferStatus::Dispatched,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft, requested, approved or dispatched transfers can be cancelled.',
                ]);
            }

            if ($record->status === StockTransferStatus::Dispatched) {
                self::restoreDispatchedStock($record, $actorId);
            }

            $record->update([
                'status' => StockTransferStatus::Cancelled,
                'rejection_reason' => $reason ?? $record->rejection_reason,
            ]);
        });
    }

    /**
     * Return stock that was deducted when the transfer was dispatched.
     */
    private static function restoreDispatchedStock(StockTransfer $record, ?int $actorId): void
    {
        $record->load('items.productType');

        if ($record->order_id) {
            $order = $record->order()->first();

            if ($order?->status === OrderStatus::Delivered) {
                throw ValidationException::withMessages([
                    'status' => 'This dispatch belongs to an order that has already been delivered and cannot be cancelled.',
                ]);
            }
        }

        $transactionUserId = $actorId ?? auth()->id() ?? $record->dispatched_by ?? $record->requested_by;

        if ($record->from_warehouse_id) {
            foreach ($record->items as $item) {
                $inventory = Inventory::where([
                    'warehouse_id' => $record->from_warehouse_id,
                    'product_type_id' => $item->product_type_id,
                    'grammage' => $item->grammage,
                ])->lockForUpdate()->first();

                if (! $inventory) {
                    $inventory = Inventory::create([
                        'warehouse_id' => $record->from_warehouse_id,
                        'product_type_id' => $item->product_type_id,
                        'grammage' => $item->grammage,
                        'quantity' => 0,
                    ]);
                }

                $inventory->increment('quantity', $item->quantity);

                if ($transactionUserId) {
                    StockTransaction::create([
                        'type' => 'received',
                        'transaction_date' => now()->toDateString(),
                        'product_type_id' => $item->product_type_id,
                        'product_name' => $item->productType?->name ?? 'Unknown',
                        'grammage' => $item->grammage,
                        'quantity' => $item->quantity,
                        'disbursed_to' => "Dispatch #{$record->id} cancelled — stock returned",
                        'user_id' => $transactionUserId,
                        'warehouse_id' => $record->from_warehouse_id,
                    ]);
                }
            }
        }

        if ($record->source_type === 'sales_order' && $record->to_agent_id) {
            foreach ($record->items as $item) {
                $stock = AgentStock::where([
                    'user_id' => $record->to_agent_id,
                    'product_type_id' => $item->product_type_id,
                    'grammage' => $item->grammage,
                ])->lockForUpdate()->first();

                if (! $stock) {
                    continue;
                }

                if ($stock->quantity < $item->quantity) {
                    throw ValidationException::withMessages([
                        'status' => 'The destination agent has already used this stock, so the dispatch can no longer be cancelled.',
                    ]);
                }

                $stock->decrement('quantity', $item->quantity);
            }
        }
    }

    /**
     * Collect stock from an agent and immediately move it to a destination.
     *
     * @param  array<int, array{product_type_id: int, product_name?: string, grammage: int, quantity: int}>  $items
     * @param  array{to_warehouse_id?: int|string|null, to_agent_id?: int|string|null}  $destination
     */
    public static function collectToDestination(User $agent, array $items, array $destination, ?string $notes = null): ?StockTransfer
    {
        $items = array_values(array_filter(
            $items,
            fn (array $item): bool => (int) ($item['quantity'] ?? 0) > 0
        ));

        if ($items === []) {
            return null;
        }

        $destination = self::normalizeDestination($destination, $agent);

        return DB::transaction(function () use ($agent, $items, $destination, $notes): StockTransfer {
            $transfer = StockTransfer::create([
                'from_agent_id' => $agent->getKey(),
                'requested_by' => auth()->id(),
                'notes' => $notes,
            ]);

            self::collect($transfer, $items);
            self::reassign($transfer, $destination);

            return $transfer->fresh();
        });
    }

    public static function collect(StockTransfer $record, array $items): void
    {
        ProductTypeOptions::assertAgentVisibleLines($items);

        DB::transaction(function () use ($record, $items) {
            if (! $record->from_agent_id) {
                throw ValidationException::withMessages([
                    'items' => 'The source agent is required to collect stock.',
                ]);
            }

            $record->update([
                'status' => StockTransferStatus::Collected,
                'collected_by' => auth()->id(),
                'collected_at' => now(),
                'source_type' => 'agent_collection',
            ]);

            foreach ($items as $itemData) {
                $quantity = (int) ($itemData['quantity'] ?? 0);

                if ($quantity <= 0) {
                    continue;
                }

                $productType = ProductType::find($itemData['product_type_id'] ?? null);
                $productName = $itemData['product_name'] ?? $productType?->name ?? 'Unknown';

                $agentStock = AgentStock::where([
                    'user_id' => $record->from_agent_id,
                    'product_name' => $productName,
                    'grammage' => $itemData['grammage'],
                ])->lockForUpdate()->first();

                $available = (int) ($agentStock?->quantity ?? 0);

                if ($available < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient stock for {$productName} "
                            .ProductType::formatGrammage($productType, (int) $itemData['grammage'])
                            ." (requested: {$quantity}, available: {$available}).",
                    ]);
                }

                $agentStock->decrement('quantity', $quantity);

                $record->items()->create([
                    'product_type_id' => $itemData['product_type_id'],
                    'grammage' => $itemData['grammage'],
                    'quantity' => $quantity,
                ]);
            }
        });
    }

    public static function reassign(StockTransfer $record, array $data): void
    {
        DB::transaction(function () use ($record, $data) {
            $record->load('items.productType');

            $destination = self::normalizeDestination($data, $record->fromAgent);
            $toWarehouseId = $destination['to_warehouse_id'];
            $toAgentId = $destination['to_agent_id'];

            if ($record->from_agent_id && $record->status !== StockTransferStatus::Collected) {
                foreach ($record->items as $item) {
                    $stock = AgentStock::where([
                        'user_id' => $record->from_agent_id,
                        'product_name' => $item->productType?->name ?? 'Unknown',
                        'grammage' => $item->grammage,
                    ])->first();

                    if ($stock) {
                        $stock->decrement('quantity', $item->quantity);
                    }

                    StockTransaction::create([
                        'type' => 'disbursed',
                        'transaction_date' => now()->toDateString(),
                        'product_type_id' => $item->product_type_id,
                        'product_name' => $item->productType?->name ?? 'Unknown',
                        'grammage' => $item->grammage,
                        'quantity' => $item->quantity,
                        'disbursed_to' => $toWarehouseId
                            ? 'Warehouse #'.$toWarehouseId
                            : ($toAgentId ? 'Agent #'.$toAgentId : 'Unknown'),
                        'user_id' => $record->from_agent_id,
                        'warehouse_id' => $toWarehouseId,
                    ]);
                }
            }

            foreach ($record->items as $item) {
                $accepted = $item->quantity;

                if ($accepted > 0) {
                    if ($toWarehouseId) {
                        Inventory::firstOrCreate(
                            [
                                'warehouse_id' => $toWarehouseId,
                                'product_type_id' => $item->product_type_id,
                                'grammage' => $item->grammage,
                            ],
                            ['quantity' => 0]
                        )->increment('quantity', $accepted);

                        StockTransaction::create([
                            'type' => 'received',
                            'transaction_date' => now()->toDateString(),
                            'product_type_id' => $item->product_type_id,
                            'product_name' => $item->productType?->name ?? 'Unknown',
                            'grammage' => $item->grammage,
                            'quantity' => $accepted,
                            'disbursed_to' => 'Collected from Agent #'.$record->from_agent_id,
                            'user_id' => auth()->id(),
                            'warehouse_id' => $toWarehouseId,
                        ]);
                    }

                    if ($toAgentId) {
                        AgentStock::firstOrCreate(
                            [
                                'user_id' => $toAgentId,
                                'product_type_id' => $item->product_type_id,
                                'product_name' => $item->productType?->name ?? 'Unknown',
                                'grammage' => $item->grammage,
                            ],
                            ['quantity' => 0]
                        )->increment('quantity', $accepted);
                    }
                }
            }

            $record->update([
                'status' => StockTransferStatus::Received,
                'received_by' => auth()->id(),
                'received_at' => now(),
                'to_warehouse_id' => $toWarehouseId ?? $record->to_warehouse_id,
                'to_agent_id' => $toAgentId ?? $record->to_agent_id,
            ]);
        });
    }

    /**
     * @param  array{to_warehouse_id?: int|string|null, to_agent_id?: int|string|null}  $destination
     * @return array{to_warehouse_id: ?int, to_agent_id: ?int}
     */
    private static function normalizeDestination(array $destination, ?User $sourceAgent = null): array
    {
        $toWarehouseId = filled($destination['to_warehouse_id'] ?? null)
            ? (int) $destination['to_warehouse_id']
            : null;
        $toAgentId = filled($destination['to_agent_id'] ?? null)
            ? (int) $destination['to_agent_id']
            : null;

        if (($toWarehouseId && $toAgentId) || (! $toWarehouseId && ! $toAgentId)) {
            throw ValidationException::withMessages([
                'to_warehouse_id' => 'Select exactly one destination: a warehouse or an agent.',
            ]);
        }

        if ($toWarehouseId && ! Warehouse::whereKey($toWarehouseId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'to_warehouse_id' => 'Select an active destination warehouse.',
            ]);
        }

        if ($toAgentId) {
            if ($sourceAgent && $toAgentId === (int) $sourceAgent->getKey()) {
                throw ValidationException::withMessages([
                    'to_agent_id' => 'The destination agent must be different from the source agent.',
                ]);
            }

            if (! User::whereKey($toAgentId)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages([
                    'to_agent_id' => 'Select an active destination agent.',
                ]);
            }
        }

        return [
            'to_warehouse_id' => $toWarehouseId,
            'to_agent_id' => $toAgentId,
        ];
    }
}
