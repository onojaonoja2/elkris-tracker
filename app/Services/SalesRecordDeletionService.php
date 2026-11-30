<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\StockTransferStatus;
use App\Enums\VoucherStatus;
use App\Models\AccountingPeriod;
use App\Models\AgentStock;
use App\Models\CreditCollection;
use App\Models\CreditNote;
use App\Models\Inventory;
use App\Models\PaymentVoucher;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\StockTransaction;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\VoucherAllocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SalesRecordDeletionService
{
    /**
     * Permanently delete a sales record and reverse every effect it had on
     * stock, balances, invoices, vouchers, collections and uploaded files.
     */
    public static function delete(SalesRecord $record, int $actorId, string $reason): void
    {
        $actor = User::find($actorId);

        if (! $actor?->hasRole('admin')) {
            throw ValidationException::withMessages([
                'sales_record' => 'Only an admin may permanently delete a sales record.',
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reason for deleting the sales record is required.',
            ]);
        }

        DB::transaction(function () use ($record, $actor, $reason): void {
            $record = SalesRecord::query()
                ->with([
                    'agent',
                    'stockTransfer.items.productType',
                    'invoice.lines',
                    'invoice.journalEntry',
                    'invoice.creditNotes.lines',
                    'invoice.creditNotes.journalEntry',
                    'collections.paymentVoucher.journalEntry',
                    'collections.paymentVoucher.allocations.invoice',
                ])
                ->lockForUpdate()
                ->findOrFail($record->getKey());

            self::assertAccountingPeriodIsOpen($record);

            $collectionIds = $record->collections->modelKeys();
            $transferIds = $record->stockTransfer ? [$record->stockTransfer->id] : [];

            if ($record->status !== 'rejected') {
                self::reverseStock($record, $actor, $reason);
            }

            self::reverseStockTransfer($record, $actor, $reason);

            self::reverseAgentBalance($record);

            self::reverseCollections($record, $actor, $reason);

            self::reverseCreditNotes($record, $actor, $reason);

            self::reverseInvoice($record, $actor, $reason);

            self::deleteStockTransactions($record);

            self::deleteNotifications($record->id, $collectionIds, $transferIds);

            self::deleteFiles($record);

            $record->delete();

            self::purgeAudits($record->id, $collectionIds, $transferIds);
        });
    }

    protected static function assertAccountingPeriodIsOpen(SalesRecord $record): void
    {
        $hasPostedDocuments = ($record->invoice?->journalEntry?->isPosted() ?? false)
            || $record->invoice?->creditNotes->contains(
                fn (CreditNote $note): bool => $note->journalEntry?->isPosted() ?? false,
            )
            || $record->collections->contains(
                fn (CreditCollection $collection): bool => $collection->paymentVoucher?->journalEntry?->isPosted() ?? false,
            );

        if (! $hasPostedDocuments) {
            return;
        }

        if (! AccountingPeriod::query()->exists()) {
            return;
        }

        if (! AccountingService::periodIsOpenFor(now())) {
            throw ValidationException::withMessages([
                'accounting_period' => 'Cannot delete this sales record because the current accounting period is closed. Reopen it first so the reversals can be posted.',
            ]);
        }
    }

    protected static function reverseStock(SalesRecord $record, User $actor, string $reason): void
    {
        if ($record->stock_deducted_at === null) {
            return;
        }

        $lines = self::productLines($record);

        if ($lines === []) {
            return;
        }

        if ($record->agent_type === 'warehouse_manager') {
            self::restoreWarehouseInventory($record->warehouse_id, $lines);
            StockBatchService::restoreByReference(
                SalesRecord::class,
                $record->id,
                "Sales record SR-{$record->id} deleted: {$reason}",
                $actor,
            );

            return;
        }

        if ($record->stockTransfer) {
            return;
        }

        self::incrementAgentStock($record->agent_id, $lines);
    }

    protected static function reverseStockTransfer(SalesRecord $record, User $actor, string $reason): void
    {
        $transfer = $record->stockTransfer;

        if (! $transfer) {
            return;
        }

        $transfer->loadMissing('items.productType');

        $status = $transfer->status;

        if ($status === StockTransferStatus::Collected) {
            throw ValidationException::withMessages([
                'stock' => "Cannot delete this sales record because transfer #{$transfer->id} is marked as collected. Reconcile the transfer first.",
            ]);
        }

        if (in_array($status, [StockTransferStatus::Received, StockTransferStatus::Dispatched], true)) {
            $fullLines = $transfer->items->map(fn ($item): array => [
                'product_type_id' => $item->product_type_id,
                'product_name' => $item->productType?->name ?? 'Unknown',
                'grammage' => (int) $item->grammage,
                'quantity' => (int) $item->quantity,
            ])->all();

            $acceptedLines = $transfer->items->map(fn ($item): array => [
                'product_type_id' => $item->product_type_id,
                'product_name' => $item->productType?->name ?? 'Unknown',
                'grammage' => (int) $item->grammage,
                'quantity' => max(0, (int) $item->quantity - (int) $item->rejected_quantity),
            ])->all();

            self::restoreWarehouseInventory($transfer->from_warehouse_id, $fullLines);

            if ($status === StockTransferStatus::Received) {
                if ($transfer->to_agent_id) {
                    self::decrementAgentStock($transfer->to_agent_id, $acceptedLines, $transfer->id);
                }

                if ($transfer->to_warehouse_id) {
                    self::decrementWarehouseInventory($transfer->to_warehouse_id, $acceptedLines, $transfer->id);
                }
            }

            StockBatchService::restoreByReference(
                StockTransfer::class,
                $transfer->id,
                "Sales record SR-{$record->id} deleted: {$reason}",
                $actor,
            );

            StockBatchService::restoreByReference(
                SalesRecord::class,
                $record->id,
                "Sales record SR-{$record->id} deleted: {$reason}",
                $actor,
            );
        }

        self::deleteTransferFiles($transfer);
        $transfer->items()->delete();
        $transfer->delete();
    }

    protected static function reverseAgentBalance(SalesRecord $record): void
    {
        if ($record->status !== 'approved') {
            return;
        }

        if ($record->is_credit && $record->credit_status !== 'collected') {
            return;
        }

        if (! $record->agent_id) {
            return;
        }

        $agent = User::query()->lockForUpdate()->find($record->agent_id);

        if (! $agent) {
            return;
        }

        $agent->forceFill([
            'stock_balance' => max(0, (float) $agent->stock_balance - (float) $record->total_value),
        ])->save();
    }

    protected static function reverseCollections(SalesRecord $record, User $actor, string $reason): void
    {
        foreach ($record->collections as $collection) {
            $voucher = $collection->paymentVoucher;

            if ($voucher) {
                if ($voucher->status === VoucherStatus::Posted) {
                    if ($voucher->journalEntry?->isPosted()) {
                        AccountingService::reverse(
                            $voucher->journalEntry,
                            $actor,
                            "Sales record SR-{$record->id} deleted: {$reason}",
                        );
                    }

                    self::releaseInvoicePayments($voucher);

                    $voucher->update([
                        'status' => VoucherStatus::Cancelled,
                        'notes' => self::appendNote(
                            $voucher->notes,
                            "Collection for sales record SR-{$record->id} deleted by admin: {$reason}",
                        ),
                    ]);
                } elseif ($voucher->isDraft()) {
                    $voucher->allocations()->delete();
                    $voucher->delete();
                }
            }

            if ($collection->payment_proof_path) {
                Storage::disk('s3')->delete($collection->payment_proof_path);
            }

            $collection->delete();
        }
    }

    protected static function releaseInvoicePayments(PaymentVoucher $voucher): void
    {
        foreach ($voucher->allocations as $allocation) {
            if (! $allocation instanceof VoucherAllocation || ! $allocation->invoice) {
                continue;
            }

            $invoice = $allocation->invoice;
            $invoice->update([
                'amount_paid' => max(0, (float) $invoice->amount_paid - (float) $allocation->amount),
            ]);
            $invoice->syncFinancialState();
        }
    }

    protected static function reverseCreditNotes(SalesRecord $record, User $actor, string $reason): void
    {
        $invoice = $record->invoice;

        if (! $invoice) {
            return;
        }

        foreach ($invoice->creditNotes as $creditNote) {
            if ($creditNote->status === DocumentStatus::Posted) {
                if ($creditNote->journalEntry?->isPosted()) {
                    AccountingService::reverse(
                        $creditNote->journalEntry,
                        $actor,
                        "Sales record SR-{$record->id} deleted: {$reason}",
                    );
                }

                $creditNote->update(['status' => DocumentStatus::Void]);

                $invoice->update([
                    'amount_credited' => max(0, (float) $invoice->amount_credited - (float) $creditNote->total),
                ]);
                $invoice->syncFinancialState();

                continue;
            }

            if ($creditNote->isDraft()) {
                $creditNote->lines()->delete();
                $creditNote->delete();
            }
        }
    }

    protected static function reverseInvoice(SalesRecord $record, User $actor, string $reason): void
    {
        $invoice = $record->invoice;

        if (! $invoice) {
            return;
        }

        $invoice->update([
            'notes' => self::appendNote(
                $invoice->notes,
                "Sales record SR-{$record->id} deleted by admin on ".now()->format('d/m/Y H:i').": {$reason}",
            ),
        ]);

        if ($invoice->status === InvoiceStatus::Draft) {
            $invoice->lines()->delete();
            $invoice->delete();

            return;
        }

        if ($invoice->status === InvoiceStatus::Void) {
            return;
        }

        if ($invoice->journalEntry?->isPosted()) {
            InvoiceService::void($invoice, $actor, "Sales record SR-{$record->id} deleted: {$reason}");

            return;
        }

        $invoice->update([
            'status' => InvoiceStatus::Void,
            'voided_at' => now(),
            'voided_by' => $actor->id,
            'void_reason' => "Sales record SR-{$record->id} deleted: {$reason}",
            'balance' => 0,
        ]);
    }

    /**
     * @return array<int, array{product_type_id: ?int, product_name: string, grammage: int, quantity: int}>
     */
    protected static function productLines(SalesRecord $record): array
    {
        $lines = [];

        foreach ($record->products ?? [] as $product) {
            $quantity = (int) ($product['quantity'] ?? 0);

            if ($quantity <= 0) {
                continue;
            }

            $productName = (string) ($product['product_name'] ?? 'Unknown');
            $productTypeId = isset($product['product_type_id']) && $product['product_type_id']
                ? (int) $product['product_type_id']
                : ProductType::query()->where('name', $productName)->value('id');

            $key = ($productTypeId ?: 'name:'.$productName).'|'.(int) ($product['grammage'] ?? 0);

            if (! isset($lines[$key])) {
                $lines[$key] = [
                    'product_type_id' => $productTypeId,
                    'product_name' => $productName,
                    'grammage' => (int) ($product['grammage'] ?? 0),
                    'quantity' => 0,
                ];
            }

            $lines[$key]['quantity'] += $quantity;
        }

        return array_values($lines);
    }

    /**
     * @param  array<int, array{product_type_id: ?int, product_name: string, grammage: int, quantity: int}>  $lines
     */
    protected static function incrementAgentStock(?int $agentId, array $lines): void
    {
        if (! $agentId) {
            return;
        }

        foreach ($lines as $line) {
            if ($line['quantity'] <= 0) {
                continue;
            }

            AgentStock::query()->firstOrCreate(
                [
                    'user_id' => $agentId,
                    'product_type_id' => $line['product_type_id'],
                    'product_name' => $line['product_name'],
                    'grammage' => $line['grammage'],
                ],
                ['quantity' => 0],
            )->increment('quantity', $line['quantity']);
        }
    }

    /**
     * @param  array<int, array{product_type_id: ?int, product_name: string, grammage: int, quantity: int}>  $lines
     */
    protected static function decrementAgentStock(int $agentId, array $lines, int $transferId): void
    {
        foreach ($lines as $line) {
            if ($line['quantity'] <= 0) {
                continue;
            }

            $stocks = AgentStock::query()
                ->where('user_id', $agentId)
                ->where(function ($query) use ($line): void {
                    if ($line['product_type_id']) {
                        $query->where('product_type_id', $line['product_type_id'])
                            ->orWhere('product_name', $line['product_name']);
                    } else {
                        $query->where('product_name', $line['product_name']);
                    }
                })
                ->where('grammage', $line['grammage'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $available = (int) $stocks->sum('quantity');

            if ($available < $line['quantity']) {
                throw ValidationException::withMessages([
                    'stock' => "Cannot delete this sales record: the agent no longer holds enough stock to reverse transfer #{$transferId}. Reconcile the stock first.",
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
    }

    /**
     * @param  array<int, array{product_type_id: ?int, product_name: string, grammage: int, quantity: int}>  $lines
     */
    protected static function restoreWarehouseInventory(?int $warehouseId, array $lines): void
    {
        if (! $warehouseId) {
            return;
        }

        foreach ($lines as $line) {
            if ($line['quantity'] <= 0 || ! $line['product_type_id']) {
                continue;
            }

            Inventory::query()->firstOrCreate(
                [
                    'warehouse_id' => $warehouseId,
                    'product_type_id' => $line['product_type_id'],
                    'grammage' => $line['grammage'],
                ],
                ['quantity' => 0],
            )->increment('quantity', $line['quantity']);
        }
    }

    /**
     * @param  array<int, array{product_type_id: ?int, product_name: string, grammage: int, quantity: int}>  $lines
     */
    protected static function decrementWarehouseInventory(int $warehouseId, array $lines, int $transferId): void
    {
        foreach ($lines as $line) {
            if ($line['quantity'] <= 0 || ! $line['product_type_id']) {
                continue;
            }

            $inventory = Inventory::query()
                ->where('warehouse_id', $warehouseId)
                ->where('product_type_id', $line['product_type_id'])
                ->where('grammage', $line['grammage'])
                ->lockForUpdate()
                ->first();

            $available = (int) ($inventory?->quantity ?? 0);

            if ($available < $line['quantity']) {
                throw ValidationException::withMessages([
                    'stock' => "Cannot delete this sales record: destination warehouse #{$warehouseId} no longer holds enough stock to reverse transfer #{$transferId}. Reconcile the stock first.",
                ]);
            }

            $inventory->decrement('quantity', $line['quantity']);
        }
    }

    protected static function deleteStockTransactions(SalesRecord $record): void
    {
        StockTransaction::query()
            ->where('disbursed_to', 'like', '%Sales #'.$record->id.')%')
            ->orWhere('disbursed_to', 'like', '%Sales #'.$record->id.' %')
            ->delete();
    }

    /**
     * @param  array<int, int|string>  $collectionIds
     * @param  array<int, int|string>  $transferIds
     */
    protected static function deleteNotifications(int $salesRecordId, array $collectionIds, array $transferIds): void
    {
        DB::table('notifications')
            ->where(function ($query) use ($salesRecordId, $collectionIds, $transferIds): void {
                $query->where(function ($query) use ($salesRecordId): void {
                    $query->where('data->resource_type', 'sales_record')
                        ->where('data->resource_id', $salesRecordId);
                });

                if ($transferIds !== []) {
                    $query->orWhere(function ($query) use ($transferIds): void {
                        $query->where('data->resource_type', 'stock_transfer')
                            ->whereIn('data->resource_id', $transferIds);
                    });
                }

                if ($collectionIds !== []) {
                    $query->orWhere(function ($query) use ($collectionIds): void {
                        $query->where('data->resource_type', 'credit_collection')
                            ->whereIn('data->resource_id', $collectionIds);
                    });
                }
            })
            ->delete();
    }

    protected static function deleteFiles(SalesRecord $record): void
    {
        $paths = array_filter([
            $record->receipt_path,
            $record->credit_authorization_path,
            $record->payment_proof_path,
        ]);

        if ($paths !== []) {
            Storage::disk('s3')->delete($paths);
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
     * @param  array<int, int|string>  $collectionIds
     * @param  array<int, int|string>  $transferIds
     */
    protected static function purgeAudits(int $salesRecordId, array $collectionIds, array $transferIds): void
    {
        $connection = config('audit.drivers.database.connection', config('database.default'));
        $table = config('audit.drivers.database.table', 'audits');

        DB::connection($connection)->table($table)
            ->where('auditable_type', SalesRecord::class)
            ->where('auditable_id', $salesRecordId)
            ->delete();

        if ($collectionIds !== []) {
            DB::connection($connection)->table($table)
                ->where('auditable_type', CreditCollection::class)
                ->whereIn('auditable_id', $collectionIds)
                ->delete();
        }

        if ($transferIds !== []) {
            DB::connection($connection)->table($table)
                ->where('auditable_type', StockTransfer::class)
                ->whereIn('auditable_id', $transferIds)
                ->delete();
        }
    }

    protected static function appendNote(?string $existing, string $note): string
    {
        return trim(($existing ? $existing."\n" : '').$note);
    }
}
