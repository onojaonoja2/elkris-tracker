<?php

namespace App\Services;

use App\Enums\PriceTier;
use App\Enums\StockTransferStatus;
use App\Models\AgentStock;
use App\Models\CreditCollection;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\StockTransaction;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\ProductLinePricing;
use App\Support\ProductTypeOptions;
use App\Support\SalesScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SalesRecordService
{
    /**
     * Create a sales record and immediately deduct the agent's stock.
     *
     * @param  array<string, mixed>  $data
     */
    public static function submitSale(array $data, ?int $agentId = null): SalesRecord
    {
        $agentId ??= auth()->id();

        $agent = User::find($agentId);

        $data = self::applyPriceTierToProducts($data);

        $isWarehouseRole = $agent
            && in_array($agent->getPrimaryRole(), ['open_market', 'retail_market'], true);
        $isMerchandiser = $agent?->hasRole('merchandiser') ?? false;

        $stockSource = $data['stock_source']
            ?? ($isMerchandiser && $agent?->distributor_id
                ? 'distributor'
                : ($isWarehouseRole ? 'warehouse' : 'held'));

        if ($stockSource === 'warehouse' && $agent?->isRegionalManager()) {
            return self::submitWarehouseDirectSale($data, $agentId);
        }

        $data = self::linkCreditCustomer($data, $agentId);

        return DB::transaction(function () use ($data, $agentId, $stockSource, $isMerchandiser) {
            if ($stockSource === 'distributor') {
                return self::submitDistributorFulfilledSale($data, $agentId);
            }

            if ($stockSource === 'warehouse' && $isMerchandiser) {
                return self::submitMerchandiserWarehouseSale($data, $agentId);
            }

            if ($stockSource === 'warehouse') {
                return self::submitWarehouseFulfilledSale($data, $agentId);
            }

            $products = $data['products'] ?? [];

            ProductTypeOptions::assertAgentVisibleLines($products);

            foreach ($products as $product) {
                $productName = $product['product_name'] ?? null;
                $grammage = $product['grammage'] ?? null;
                $quantity = (int) ($product['quantity'] ?? 0);

                if (! $productName || ! $grammage || $quantity <= 0) {
                    continue;
                }

                $agentStock = AgentStock::where('user_id', $agentId)
                    ->where('product_name', $productName)
                    ->where('grammage', $grammage)
                    ->lockForUpdate()
                    ->first();

                if (! $agentStock || $agentStock->quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'products' => 'Insufficient stock for '.$productName.' ('.ProductType::formatGrammage(ProductType::where('name', $productName)->first(), (int) $grammage).'). Available: '.($agentStock?->quantity ?? 0),
                    ]);
                }
            }

            // All stock checks passed — perform deductions and create record.
            foreach ($products as $product) {
                $productName = $product['product_name'] ?? null;
                $grammage = $product['grammage'] ?? null;
                $quantity = (int) ($product['quantity'] ?? 0);

                if (! $productName || ! $grammage || $quantity <= 0) {
                    continue;
                }

                AgentStock::where('user_id', $agentId)
                    ->where('product_name', $productName)
                    ->where('grammage', $grammage)
                    ->lockForUpdate()
                    ->first()
                    ?->decrement('quantity', $quantity);
            }

            $isCredit = ! empty($data['is_credit']);

            $recordData = array_merge($data, [
                'agent_id' => $agentId,
                'agent_type' => $data['agent_type'] ?? auth()->user()?->getPrimaryRole(),
                'status' => 'pending',
                'stock_source' => 'held',
                'stock_deducted_at' => now(),
                'total_value' => self::computeTotalValue($products),
                'is_credit' => $isCredit,
                'credit_status' => $isCredit ? 'pending_payment' : null,
            ]);

            return SalesRecord::create($recordData);
        });
    }

    /**
     * Create an open/retail market sale fulfilled from a warehouse.
     *
     * Locks the warehouse inventory rows, verifies availability (blocking the
     * submission when stock is insufficient), and creates the sales record plus
     * an automatic stock request (StockTransfer) that is fulfilled on approval.
     *
     * @param  array<string, mixed>  $data
     */
    protected static function submitWarehouseFulfilledSale(array $data, int $agentId): SalesRecord
    {
        $warehouseId = $data['warehouse_id'] ?? null;

        if (! $warehouseId) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'Please select the warehouse fulfilling this request.',
            ]);
        }

        $products = $data['products'] ?? [];

        $lines = self::resolveProductLines($products);

        ProductTypeOptions::assertAgentVisibleLines($lines);

        $inventories = self::lockInventoryRows($warehouseId, $lines);

        $insufficient = self::insufficientInventoryLines($warehouseId, $inventories, $lines);

        if (! empty($insufficient)) {
            throw ValidationException::withMessages([
                'products' => 'Insufficient warehouse stock: '.implode(', ', $insufficient),
            ]);
        }

        $isCredit = ! empty($data['is_credit']);

        $record = SalesRecord::create(array_merge($data, [
            'agent_id' => $agentId,
            'agent_type' => $data['agent_type'] ?? User::find($agentId)?->getPrimaryRole(),
            'warehouse_id' => $warehouseId,
            'status' => 'pending',
            'stock_source' => 'warehouse',
            'stock_deducted_at' => null,
            'total_value' => self::computeTotalValue($products),
            'is_credit' => $isCredit,
            'credit_status' => $isCredit ? 'pending_payment' : null,
        ]));

        $transfer = StockTransfer::create([
            'from_warehouse_id' => $warehouseId,
            'to_agent_id' => $agentId,
            'requested_by' => $agentId,
            'sales_record_id' => $record->id,
            'status' => StockTransferStatus::Requested,
            'source_type' => 'sales_record',
            'source_name' => "Sales #{$record->id}",
        ]);

        foreach ($lines as $line) {
            StockTransferItem::create([
                'stock_transfer_id' => $transfer->id,
                'product_type_id' => $line['product_type_id'],
                'grammage' => $line['grammage'],
                'quantity' => $line['quantity'],
            ]);
        }

        StockTransferService::notifyWarehouseManager($transfer);

        return $record;
    }

    /**
     * Create a merchandiser sale fulfilled directly from the assigned
     * distributor's approved inventory.
     *
     * @param  array<string, mixed>  $data
     */
    protected static function submitDistributorFulfilledSale(array $data, int $agentId): SalesRecord
    {
        $agent = User::find($agentId);

        if (! $agent?->isMerchandiser() || ! $agent->distributor_id) {
            throw ValidationException::withMessages([
                'distributor_id' => 'This merchandiser is not assigned to a distributor.',
            ]);
        }

        $isCredit = ! empty($data['is_credit']);

        $record = SalesRecord::create(array_merge($data, [
            'agent_id' => $agentId,
            'agent_type' => 'merchandiser',
            'distributor_id' => $agent->distributor_id,
            'warehouse_id' => null,
            'status' => 'pending',
            'stock_source' => 'distributor',
            'stock_deducted_at' => now(),
            'total_value' => self::computeTotalValue($data['products'] ?? []),
            'is_credit' => $isCredit,
            'credit_status' => $isCredit ? 'pending_payment' : null,
        ]));

        DistributorInventoryService::deductForSale($record);

        return $record;
    }

    /**
     * Create a merchandiser sale fulfilled directly from an accessible mini
     * warehouse. The warehouse is the merchandiser's state mini warehouse, or
     * the regional manager's mini warehouse for that region.
     *
     * @param  array<string, mixed>  $data
     */
    protected static function submitMerchandiserWarehouseSale(array $data, int $agentId): SalesRecord
    {
        $agent = User::find($agentId);

        if (! $agent?->isMerchandiser()) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'Only merchandisers can use this mini-warehouse sale flow.',
            ]);
        }

        $warehouse = Warehouse::miniForAgent($agent);

        if (! $warehouse) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'No mini warehouse is available for your location.',
            ]);
        }

        $lines = self::resolveProductLines($data['products'] ?? []);
        ProductTypeOptions::assertAgentVisibleLines($lines);
        $inventories = self::lockInventoryRows($warehouse->id, $lines);
        $insufficient = self::insufficientInventoryLines($warehouse->id, $inventories, $lines);

        if (! empty($insufficient)) {
            throw ValidationException::withMessages([
                'products' => 'Insufficient mini warehouse stock: '.implode(', ', $insufficient),
            ]);
        }

        $isCredit = ! empty($data['is_credit']);

        $record = SalesRecord::create(array_merge($data, [
            'agent_id' => $agentId,
            'agent_type' => 'merchandiser',
            'warehouse_id' => $warehouse->id,
            'status' => 'pending',
            'stock_source' => 'warehouse',
            'stock_deducted_at' => now(),
            'total_value' => self::computeTotalValue($data['products'] ?? []),
            'is_credit' => $isCredit,
            'credit_status' => $isCredit ? 'pending_payment' : null,
        ]));

        foreach ($lines as $line) {
            $key = "{$warehouse->id}-{$line['product_type_id']}-{$line['grammage']}";
            $inventories[$key]->decrement('quantity', $line['quantity']);

            StockTransaction::create([
                'type' => 'disbursed',
                'transaction_date' => now()->toDateString(),
                'product_type_id' => $line['product_type_id'],
                'product_name' => $line['product_name'],
                'grammage' => $line['grammage'],
                'quantity' => $line['quantity'],
                'disbursed_to' => 'Mini warehouse sale #'.$record->id,
                'user_id' => $agentId,
                'warehouse_id' => $warehouse->id,
            ]);
        }

        return $record;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected static function applyPriceTierToProducts(array $data): array
    {
        $priceTier = $data['price_tier'] ?? PriceTier::Retail->value;

        if (is_array($data['products'] ?? null)) {
            $data['products'] = array_map(function ($product) use ($priceTier) {
                if (is_array($product)) {
                    $product['price_tier'] = $product['price_tier'] ?? $priceTier;

                    $unitPrice = (float) ($product['price'] ?? 0);

                    if ($unitPrice <= 0 && filled($product['carton_price'] ?? null) && (float) $product['carton_price'] > 0) {
                        $productType = ProductType::query()->where('name', $product['product_name'] ?? null)->first();
                        $grammage = (int) ($product['grammage'] ?? 0);
                        $cartonQuantity = (int) ($product['carton_quantity'] ?? 0)
                            ?: ($productType?->cartonQuantityFor($grammage) ?? 1);
                        $derived = ProductLinePricing::resolveUnitPrice(
                            null,
                            (float) $product['carton_price'],
                            $cartonQuantity,
                        );

                        if ($derived !== null) {
                            $product['price'] = $derived;
                        }
                    }
                }

                return $product;
            }, $data['products']);
        }

        unset($data['price_tier']);

        return $data;
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @return array<int, array<string, mixed>>
     */
    protected static function resolveProductLines(array $products): array
    {
        $lines = [];

        foreach ($products as $product) {
            $productName = $product['product_name'] ?? null;
            $grammage = (int) ($product['grammage'] ?? 0);
            $quantity = (int) ($product['quantity'] ?? 0);
            $cartons = array_key_exists('cartons', $product) ? (int) $product['cartons'] : null;
            $pieces = array_key_exists('pieces', $product) ? (int) $product['pieces'] : null;

            if (! $productName || $grammage <= 0) {
                continue;
            }

            $productType = ProductType::where('name', $productName)->first();

            if (! $productType) {
                throw ValidationException::withMessages([
                    'products' => "Product '{$productName}' could not be matched to a product type.",
                ]);
            }

            $cartonQuantity = (int) ($product['carton_quantity'] ?? 0);
            $cartonQuantity = $cartonQuantity > 0
                ? $cartonQuantity
                : ($productType->cartonQuantityFor($grammage) ?? 1);

            if ($quantity <= 0 && (($cartons ?? 0) + ($pieces ?? 0)) > 0) {
                $quantity = ProductLinePricing::quantityFromCartons(
                    (int) $cartons,
                    (int) $pieces,
                    $cartonQuantity,
                );
            }

            if ($quantity <= 0) {
                continue;
            }

            $lines[] = [
                'product_name' => $productName,
                'product_type_id' => $productType->id,
                'grammage' => $grammage,
                'quantity' => $quantity,
                'cartons' => $cartons,
                'pieces' => $pieces,
                'carton_quantity' => $cartonQuantity,
                'price' => (float) ($product['price'] ?? 0),
                'carton_price' => $product['carton_price'] ?? null,
            ];
        }

        return $lines;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    protected static function lockInventoryRows(int $warehouseId, array $lines): Collection
    {
        $query = Inventory::where('warehouse_id', $warehouseId)->lockForUpdate();

        $query->where(function (Builder $q) use ($lines) {
            foreach ($lines as $line) {
                $q->orWhere(function (Builder $sub) use ($line) {
                    $sub->where('product_type_id', $line['product_type_id'])
                        ->where('grammage', $line['grammage']);
                });
            }
        });

        return $query->get()->keyBy(
            fn (Inventory $inventory) => "{$inventory->warehouse_id}-{$inventory->product_type_id}-{$inventory->grammage}"
        );
    }

    /**
     * @param  Collection<string, Inventory>  $inventories
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, string>
     */
    protected static function insufficientInventoryLines(int $warehouseId, Collection $inventories, array $lines): array
    {
        $insufficient = [];

        foreach ($lines as $line) {
            $key = "{$warehouseId}-{$line['product_type_id']}-{$line['grammage']}";
            $available = isset($inventories[$key]) ? $inventories[$key]->quantity : 0;

            if ($available < $line['quantity']) {
                $productType = isset($line['product_type_id']) ? ProductType::find($line['product_type_id']) : ProductType::where('name', $line['product_name'] ?? null)->first();
                $insufficient[] = "{$line['product_name']} ".ProductType::formatGrammage($productType, (int) $line['grammage'])." (requested: {$line['quantity']}, available: {$available})";
            }
        }

        return $insufficient;
    }

    /**
     * Create a direct sale from a warehouse managed by the seller.
     *
     * Unlike agent office sales, stock is deducted from the warehouse
     * inventory immediately (pending accountant approval), mirroring an
     * over-the-counter sale. Rejection restores the warehouse inventory.
     *
     * @param  array<string, mixed>  $data
     */
    public static function submitWarehouseDirectSale(array $data, int $sellerId): SalesRecord
    {
        $data = self::applyPriceTierToProducts($data);

        $seller = User::find($sellerId);

        $canSellDirectly = $seller && $seller->hasAnyRole([
            'warehouse_manager',
            'regional_manager',
            'area_sales_manager',
            'merchandiser',
        ]);

        if (! $canSellDirectly) {
            throw ValidationException::withMessages([
                'agent_id' => 'You are not permitted to record direct warehouse sales.',
            ]);
        }

        $warehouseId = (int) ($data['warehouse_id'] ?? 0);

        if ($warehouseId <= 0) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'Select the warehouse for this sale.',
            ]);
        }

        $warehouse = Warehouse::with('state')->find($warehouseId);

        if ($seller?->isMerchandiser()) {
            $miniWarehouse = Warehouse::miniForAgent($seller);

            if (! $miniWarehouse || (int) $miniWarehouse->id !== $warehouseId) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'You can only sell from the mini warehouse available to your location.',
                ]);
            }
        } elseif (! $warehouse || ((int) $warehouse->manager_id !== $sellerId
            && (int) $warehouse->regional_manager_id !== $sellerId)) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'You can only sell from warehouses you manage or are in charge of.',
            ]);
        }

        $data = self::linkCreditCustomer($data, $sellerId);

        return DB::transaction(function () use ($data, $sellerId, $seller, $warehouse, $warehouseId) {
            $products = $data['products'] ?? [];

            $lines = self::resolveProductLines($products);

            if (empty($lines)) {
                throw ValidationException::withMessages([
                    'products' => 'Add at least one product to this sale.',
                ]);
            }

            $inventories = self::lockInventoryRows($warehouseId, $lines);

            $insufficient = self::insufficientInventoryLines($warehouseId, $inventories, $lines);

            if (! empty($insufficient)) {
                throw ValidationException::withMessages([
                    'products' => 'Insufficient warehouse stock: '.implode(', ', $insufficient),
                ]);
            }

            $isCredit = ! empty($data['is_credit']);

            $record = SalesRecord::create(array_merge($data, [
                'agent_id' => $sellerId,
                'agent_type' => $seller?->getPrimaryRole() ?? 'warehouse_manager',
                'warehouse_id' => $warehouseId,
                'state_id' => $warehouse?->state_id,
                'sales_region_id' => $warehouse?->state?->sales_region_id,
                'status' => 'pending',
                'stock_source' => 'warehouse',
                'stock_deducted_at' => now(),
                'total_value' => self::computeTotalValue($products),
                'is_credit' => $isCredit,
                'credit_status' => $isCredit ? 'pending_payment' : null,
            ]));

            foreach ($lines as $line) {
                $key = "{$warehouseId}-{$line['product_type_id']}-{$line['grammage']}";

                $inventories[$key]->decrement('quantity', $line['quantity']);

                StockBatchService::consume(
                    $warehouseId,
                    (int) $line['product_type_id'],
                    (int) $line['grammage'],
                    (float) $line['quantity'],
                    'Warehouse direct sale',
                    SalesRecord::class,
                    $record->id,
                    User::find($sellerId),
                    true,
                );

                StockTransaction::create([
                    'type' => 'disbursed',
                    'transaction_date' => now()->toDateString(),
                    'product_type_id' => $line['product_type_id'],
                    'product_name' => $line['product_name'],
                    'grammage' => $line['grammage'],
                    'quantity' => $line['quantity'],
                    'disbursed_to' => "Warehouse direct sale (Sales #{$record->id})",
                    'user_id' => $sellerId,
                    'warehouse_id' => $warehouseId,
                ]);
            }

            return $record;
        });
    }

    /**
     * Approve a pending sales record. Stock has already moved at submission.
     *
     * @param  array<string, mixed>  $data
     */
    public static function approve(SalesRecord $record, array $data, int $accountantId): void
    {
        self::assertFinanceActor($accountantId);

        if ($record->isMerchandiserSale()) {
            throw ValidationException::withMessages([
                'status' => 'Accountants may only flag merchandiser sales for ASM clarification.',
            ]);
        }

        DB::transaction(function () use ($record, $data, $accountantId) {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($record->status, ['pending', 'receipt_uploaded'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending sales records can be approved.',
                ]);
            }

            if ($record->requiresSupervisorApproval() && $record->supervisor_verified_at === null) {
                throw ValidationException::withMessages([
                    'status' => 'This sales record must be approved by the supervisor first.',
                ]);
            }

            if (! $record->is_credit && $record->agent_id) {
                $record->agent?->increment('stock_balance', $record->total_value);
            }

            if ($record->requiresWarehouseAllocation()) {
                self::allocateWarehouseStock($record, $accountantId);
            }

            $record->update([
                'status' => 'approved',
                'accountant_verified_at' => now(),
                'accountant_verified_by' => $accountantId,
                'accountant_notes' => $data['accountant_notes'] ?? null,
                'stock_deducted_at' => $record->requiresWarehouseAllocation()
                    ? now()
                    : $record->stock_deducted_at,
                'credit_status' => $record->is_credit && blank($record->credit_status)
                    ? 'pending_payment'
                    : $record->credit_status,
            ]);

            if (config('finance.auto_post', true)
                && AccountingService::configured()
                && AccountingService::periodIsOpenFor($record->created_at ?? now())) {
                InvoiceService::createFromSalesRecord($record->fresh(), User::find($accountantId));
            }
        });
    }

    /**
     * Approve a pending CSR sales record, forwarding it to the accountant for final approval.
     */
    public static function supervisorApprove(SalesRecord $record, ?string $notes, int $supervisorId): void
    {
        DB::transaction(function () use ($record, $notes, $supervisorId) {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($record->status, ['pending', 'receipt_uploaded'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending sales records can be approved.',
                ]);
            }

            if (! $record->requiresSupervisorApproval()) {
                throw ValidationException::withMessages([
                    'status' => 'Only CSR or ASM sales records can be approved by the supervisor.',
                ]);
            }

            if ($record->agent?->isAreaSalesManager()) {
                $supervisor = User::find($supervisorId);

                if (! $supervisor?->hasRole('supervisor') || (int) $supervisor->id === (int) $record->agent_id) {
                    throw ValidationException::withMessages([
                        'status' => 'Only a supervisor may approve an ASM sales record.',
                    ]);
                }
            }

            if ($record->supervisor_verified_at !== null) {
                throw ValidationException::withMessages([
                    'status' => 'This sales record has already been approved by the supervisor.',
                ]);
            }

            $record->update([
                'supervisor_verified_at' => now(),
                'supervisor_verified_by' => $supervisorId,
                'supervisor_notes' => $notes,
            ]);
        });
    }

    /**
     * Final field approval for a merchandiser sale. Any scoped Supervisor,
     * ASM or RM may approve. The accountant may only flag these records.
     */
    public static function fieldApproveMerchandiserSale(SalesRecord $record, ?string $notes, int $approverId): void
    {
        $approver = User::find($approverId);

        if (! $approver) {
            throw ValidationException::withMessages([
                'status' => 'Approver could not be found.',
            ]);
        }

        if (! $approver->hasAnyRole(['admin', 'supervisor', 'regional_manager', 'area_sales_manager'])) {
            throw ValidationException::withMessages([
                'status' => 'Only a Supervisor, ASM or Regional Manager may approve merchandiser sales.',
            ]);
        }

        if (! $record->isMerchandiserSale()) {
            throw ValidationException::withMessages([
                'status' => 'Only merchandiser sales use field approval.',
            ]);
        }

        if (! $approver->hasRole('admin')) {
            $scopedMerchandisers = SalesScope::for($approver)->merchandiserIds();

            if (! in_array((int) $record->agent_id, $scopedMerchandisers, true)) {
                throw ValidationException::withMessages([
                    'status' => 'This merchandiser is outside your supervisory scope.',
                ]);
            }
        }

        DB::transaction(function () use ($record, $notes, $approver): void {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($record->status, ['pending', 'receipt_uploaded'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending merchandiser sales can be approved.',
                ]);
            }

            if ($record->field_approved_at !== null) {
                throw ValidationException::withMessages([
                    'status' => 'This merchandiser sale has already been approved.',
                ]);
            }

            if ($record->isFlaggedByAccountant()) {
                throw ValidationException::withMessages([
                    'status' => 'This sale is flagged by the accountant. Resolve the flag before approval.',
                ]);
            }

            if (! $record->is_credit && $record->agent_id) {
                $record->agent?->increment('stock_balance', $record->total_value);
            }

            $record->update([
                'status' => 'approved',
                'field_approved_by' => $approver->id,
                'field_approved_at' => now(),
                'field_approval_role' => $approver->getPrimaryRole(),
                'supervisor_notes' => $notes,
                'credit_status' => $record->is_credit && blank($record->credit_status)
                    ? 'pending_payment'
                    : $record->credit_status,
            ]);

            if (config('finance.auto_post', true)
                && AccountingService::configured()
                && AccountingService::periodIsOpenFor($record->created_at ?? now())) {
                InvoiceService::createFromSalesRecord($record->fresh(), $approver);
            }
        });
    }

    public static function fieldRejectMerchandiserSale(SalesRecord $record, string $reason, int $approverId): void
    {
        $approver = User::find($approverId);

        if (! $approver?->hasAnyRole(['admin', 'supervisor', 'regional_manager', 'area_sales_manager'])) {
            throw ValidationException::withMessages([
                'status' => 'Only a Supervisor, ASM or Regional Manager may reject merchandiser sales.',
            ]);
        }

        if (! $record->isMerchandiserSale()) {
            throw ValidationException::withMessages([
                'status' => 'Only merchandiser sales use field rejection.',
            ]);
        }

        if (! $approver->hasRole('admin') && ! in_array((int) $record->agent_id, SalesScope::for($approver)->merchandiserIds(), true)) {
            throw ValidationException::withMessages([
                'status' => 'This merchandiser is outside your supervisory scope.',
            ]);
        }

        DB::transaction(function () use ($record, $reason, $approver): void {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($record->status, ['pending', 'receipt_uploaded'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending merchandiser sales can be rejected.',
                ]);
            }

            if ($record->stock_deducted_at !== null) {
                self::restoreStock($record);
            }

            $record->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'field_rejected_by' => $approver->id,
                'field_rejected_at' => now(),
                'field_approval_role' => $approver->getPrimaryRole(),
            ]);
        });
    }

    public static function flagMerchandiserSale(SalesRecord $record, string $reason, int $accountantId): void
    {
        self::assertFinanceActor($accountantId);

        if (! $record->isMerchandiserSale()) {
            throw ValidationException::withMessages([
                'status' => 'Only merchandiser sales can be flagged for ASM clarification.',
            ]);
        }

        DB::transaction(function () use ($record, $reason, $accountantId): void {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if ($record->status === 'rejected') {
                throw ValidationException::withMessages([
                    'status' => 'A rejected sale cannot be flagged.',
                ]);
            }

            $record->update([
                'accountant_flagged_by' => $accountantId,
                'accountant_flagged_at' => now(),
                'accountant_flag_reason' => $reason,
                'accountant_flag_resolved_by' => null,
                'accountant_flag_resolved_at' => null,
                'accountant_flag_resolution_notes' => null,
            ]);
        });

        $asmId = User::query()
            ->where('role', 'area_sales_manager')
            ->whereHas('assignedStates', fn (Builder $query) => $query->whereKey($record->agent?->state_id))
            ->value('id');

        if ($asmId) {
            NotificationService::notifyUser(
                (int) $asmId,
                'merchandiser_sale_flagged',
                'Merchandiser sale flagged',
                "Sale #{$record->id} was flagged by the accountant for clarification.",
                $record->id,
                'sales_record',
            );
        }
    }

    public static function resolveMerchandiserFlag(SalesRecord $record, string $notes, int $resolverId): void
    {
        $resolver = User::find($resolverId);

        if (! $resolver?->hasAnyRole(['admin', 'supervisor', 'regional_manager', 'area_sales_manager'])) {
            throw ValidationException::withMessages([
                'status' => 'Only a Supervisor, ASM or Regional Manager may resolve a merchandiser flag.',
            ]);
        }

        $record = SalesRecord::query()->whereKey($record->getKey())->firstOrFail();

        if (! $record->isMerchandiserSale() || ! $record->isFlaggedByAccountant()) {
            throw ValidationException::withMessages([
                'status' => 'This record has no active merchandiser flag.',
            ]);
        }

        if (! $resolver->hasRole('admin') && ! in_array((int) $record->agent_id, SalesScope::for($resolver)->merchandiserIds(), true)) {
            throw ValidationException::withMessages([
                'status' => 'This merchandiser is outside your supervisory scope.',
            ]);
        }

        $record->update([
            'accountant_flag_resolved_by' => $resolverId,
            'accountant_flag_resolved_at' => now(),
            'accountant_flag_resolution_notes' => $notes,
        ]);
    }

    /**
     * Reject a pending CSR sales record and restore deducted stock.
     */
    public static function supervisorReject(SalesRecord $record, string $reason, int $supervisorId): void
    {
        DB::transaction(function () use ($record, $reason, $supervisorId) {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($record->status, ['pending', 'receipt_uploaded'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending sales records can be rejected.',
                ]);
            }

            if (! $record->requiresSupervisorApproval()) {
                throw ValidationException::withMessages([
                    'status' => 'Only CSR or ASM sales records can be rejected by the supervisor.',
                ]);
            }

            if ($record->agent?->isAreaSalesManager()) {
                $supervisor = User::find($supervisorId);

                if (! $supervisor?->hasRole('supervisor') || (int) $supervisor->id === (int) $record->agent_id) {
                    throw ValidationException::withMessages([
                        'status' => 'Only a supervisor may reject an ASM sales record.',
                    ]);
                }
            }

            if ($record->stock_deducted_at !== null) {
                self::restoreStock($record);
            }

            $record->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'supervisor_verified_at' => now(),
                'supervisor_verified_by' => $supervisorId,
            ]);
        });
    }

    /**
     * Reject a pending sales record and restore deducted stock.
     */
    public static function reject(SalesRecord $record, string $reason, int $accountantId): void
    {
        self::assertFinanceActor($accountantId);

        if ($record->isMerchandiserSale()) {
            throw ValidationException::withMessages([
                'status' => 'Accountants may only flag merchandiser sales for ASM clarification.',
            ]);
        }

        DB::transaction(function () use ($record, $reason, $accountantId) {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($record->status, ['pending', 'receipt_uploaded'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending sales records can be rejected.',
                ]);
            }

            if ($record->stock_deducted_at !== null) {
                self::restoreStock($record);
            }

            if ($record->requiresWarehouseAllocation()) {
                StockTransfer::where('sales_record_id', $record->id)
                    ->where('status', StockTransferStatus::Requested)
                    ->update([
                        'status' => StockTransferStatus::Cancelled,
                        'rejection_reason' => $reason,
                    ]);
            }

            $record->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'accountant_verified_at' => now(),
                'accountant_verified_by' => $accountantId,
            ]);
        });
    }

    /**
     * Record a partial or full collection against an approved credit sale.
     *
     * @param  array<string, mixed>  $data
     */
    public static function recordCollection(SalesRecord $record, array $data, int $collectorId): void
    {
        DB::transaction(function () use ($record, $data, $collectorId) {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            self::assertCollectable($record);

            $amount = (float) ($data['collected_amount'] ?? 0);
            $outstanding = $record->outstandingAmount();

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'collected_amount' => 'The collection amount must be greater than zero.',
                ]);
            }

            if ($amount > $outstanding) {
                throw ValidationException::withMessages([
                    'collected_amount' => "The collection amount ({$amount}) exceeds the outstanding balance ({$outstanding}).",
                ]);
            }

            $collection = CreditCollection::create([
                'sales_record_id' => $record->id,
                'collected_amount' => $amount,
                'collected_at' => now(),
                'collected_by' => $collectorId,
                'payment_proof_path' => $data['payment_proof_path'] ?? null,
                'notes' => $data['credit_notes'] ?? null,
            ]);

            if (config('finance.auto_post', true)
                && AccountingService::configured()
                && AccountingService::periodIsOpenFor($collection->collected_at ?? now())) {
                PaymentVoucherService::createFromCreditCollection($collection, User::find($collectorId));
            }

            $remaining = $record->outstandingAmount();

            if ($remaining <= 0) {
                $record->update([
                    'credit_status' => 'collected',
                    'collected_at' => now(),
                    'collected_by' => $collectorId,
                    'credit_notes' => $data['credit_notes'] ?? null,
                ]);

                if ($record->agent_id) {
                    $record->agent?->increment('stock_balance', $record->total_value);
                }
            } else {
                $record->update([
                    'credit_status' => 'partially_collected',
                ]);
            }
        });
    }

    /**
     * Mark an approved credit sale as collected (full amount).
     *
     * @param  array<string, mixed>  $data
     */
    public static function markCollected(SalesRecord $record, array $data, int $collectorId): void
    {
        self::assertFinanceActor($collectorId);

        self::recordCollection($record, array_merge($data, ['collected_amount' => $record->total_value]), $collectorId);
    }

    private static function assertFinanceActor(int $userId): void
    {
        if (! User::find($userId)?->isFinanceViewer()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to perform this finance action.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function linkCreditCustomer(array $data, int $agentId): array
    {
        if (empty($data['is_credit'])) {
            unset($data['customer_state_id']);

            return $data;
        }

        $stateId = isset($data['customer_state_id']) ? (int) $data['customer_state_id'] : null;

        $customer = CustomerResolver::resolveForCreditSale(
            isset($data['customer_id']) ? (int) $data['customer_id'] : null,
            $data['customer_name'] ?? null,
            $data['customer_phone'] ?? null,
            $agentId,
            $stateId,
        );

        unset($data['customer_state_id']);

        if (! $customer) {
            return $data;
        }

        $data['customer_id'] = $customer->id;
        $data['customer_name'] = $customer->customer_name;
        $data['customer_phone'] = $customer->phone_number;

        return $data;
    }

    /**
     * Attach a payment proof to an outstanding credit sale.
     *
     * @param  array<string, mixed>  $data
     */
    public static function attachPaymentProof(SalesRecord $record, array $data, int $uploaderId): void
    {
        DB::transaction(function () use ($record, $data, $uploaderId) {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! $record->is_credit || $record->status !== 'approved' || ! $record->isOutstanding()) {
                throw ValidationException::withMessages([
                    'payment_proof_path' => 'Payment proof can only be attached to an outstanding approved credit sale.',
                ]);
            }

            if ($record->hasPaymentProof()) {
                throw ValidationException::withMessages([
                    'payment_proof_path' => 'A payment proof is already uploaded.',
                ]);
            }

            $record->update([
                'payment_proof_path' => $data['payment_proof_path'],
                'payment_proof_uploaded_by' => $uploaderId,
                'payment_proof_uploaded_at' => now(),
                'proof_review_requested_at' => null,
                'proof_review_requested_by' => null,
            ]);
        });
    }

    /**
     * Replace the payment proof on an outstanding credit sale with a
     * corrected upload. Collected sales are final and cannot be changed.
     * The previous file is removed from storage.
     *
     * @param  array<string, mixed>  $data
     */
    public static function replacePaymentProof(SalesRecord $record, array $data, int $uploaderId): void
    {
        DB::transaction(function () use ($record, $data, $uploaderId) {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! $record->is_credit || $record->status !== 'approved' || ! $record->isOutstanding()) {
                throw ValidationException::withMessages([
                    'payment_proof_path' => 'Payment proof can only be replaced on an outstanding approved credit sale.',
                ]);
            }

            if (! $record->hasPaymentProof()) {
                throw ValidationException::withMessages([
                    'payment_proof_path' => 'No payment proof has been uploaded yet.',
                ]);
            }

            $oldPath = $record->payment_proof_path;

            $record->update([
                'payment_proof_path' => $data['payment_proof_path'],
                'payment_proof_uploaded_by' => $uploaderId,
                'payment_proof_uploaded_at' => now(),
                'proof_review_requested_at' => null,
                'proof_review_requested_by' => null,
            ]);

            if ($oldPath && $oldPath !== $data['payment_proof_path']) {
                Storage::disk('s3')->delete($oldPath);
            }
        });
    }

    public static function actorCanReplaceReceipt(SalesRecord $record, ?User $actor = null): bool
    {
        $actor ??= auth()->user();

        if (! $actor || ! $record->receipt_path || $record->status === 'approved') {
            return false;
        }

        if ($actor->hasRole('admin')) {
            return true;
        }

        if ((int) $record->agent_id !== (int) $actor->id) {
            return false;
        }

        if (in_array($record->status, ['pending', 'receipt_uploaded'], true)) {
            return true;
        }

        return $record->status === 'rejected' && $actor->canResubmitReceipts();
    }

    /**
     * Replace the payment receipt on a sales record with a corrected upload.
     * Pending records may be corrected by their owner; rejected records may
     * only be resubmitted by a permitted owner or an admin.
     *
     * @param  array<string, mixed>  $data
     */
    public static function replaceReceipt(SalesRecord $record, array $data, int $actorId): void
    {
        DB::transaction(function () use ($record, $data, $actorId) {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! $record->receipt_path) {
                throw ValidationException::withMessages([
                    'receipt_path' => 'This sale has no receipt to replace.',
                ]);
            }

            if ($record->status === 'approved') {
                throw ValidationException::withMessages([
                    'receipt_path' => 'Receipts on approved sales cannot be changed.',
                ]);
            }

            $actor = User::find($actorId);

            if (! $actor || ! self::actorCanReplaceReceipt($record, $actor)) {
                throw ValidationException::withMessages([
                    'receipt_path' => 'You are not permitted to replace this receipt.',
                ]);
            }

            $oldPath = $record->receipt_path;
            $isRejected = $record->status === 'rejected';
            $stockDeducted = true;

            if ($isRejected) {
                $stockDeducted = self::reapplyStockForResubmission($record);
            }

            $attributes = [
                'receipt_path' => $data['receipt_path'],
                'receipt_original_name' => $data['receipt_original_name'] ?? $record->receipt_original_name,
            ];

            if ($isRejected) {
                $attributes = array_merge($attributes, [
                    'status' => 'pending',
                    'rejection_reason' => null,
                    'accountant_verified_at' => null,
                    'accountant_verified_by' => null,
                    'accountant_notes' => null,
                    'stock_deducted_at' => $stockDeducted ? now() : null,
                ]);
            }

            $record->update($attributes);

            if ($oldPath && $oldPath !== $data['receipt_path']) {
                Storage::disk('s3')->delete($oldPath);
            }
        });
    }

    public static function actorCanReplaceCreditAuthorization(SalesRecord $record, ?User $actor = null): bool
    {
        $actor ??= auth()->user();

        if (! $actor || ! $record->hasCreditAuthorization() || $record->status === 'approved') {
            return false;
        }

        if ($actor->hasRole('admin')) {
            return true;
        }

        if ((int) $record->agent_id !== (int) $actor->id) {
            return false;
        }

        if (in_array($record->status, ['pending', 'receipt_uploaded'], true)) {
            return true;
        }

        return $record->status === 'rejected' && $actor->canResubmitReceipts();
    }

    /**
     * Replace the credit authorization document on a credit sale with a
     * corrected upload. Rejected records may be resubmitted by a permitted
     * owner or an admin.
     *
     * @param  array<string, mixed>  $data
     */
    public static function replaceCreditAuthorization(SalesRecord $record, array $data, int $actorId): void
    {
        DB::transaction(function () use ($record, $data, $actorId) {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! $record->hasCreditAuthorization()) {
                throw ValidationException::withMessages([
                    'credit_authorization_path' => 'This sale has no credit authorization document to replace.',
                ]);
            }

            if ($record->status === 'approved') {
                throw ValidationException::withMessages([
                    'credit_authorization_path' => 'Credit authorization documents on approved sales cannot be changed.',
                ]);
            }

            $actor = User::find($actorId);

            if (! $actor || ! self::actorCanReplaceCreditAuthorization($record, $actor)) {
                throw ValidationException::withMessages([
                    'credit_authorization_path' => 'You are not permitted to replace this credit authorization document.',
                ]);
            }

            $oldPath = $record->credit_authorization_path;
            $isRejected = $record->status === 'rejected';
            $stockDeducted = true;

            if ($isRejected) {
                $stockDeducted = self::reapplyStockForResubmission($record);
            }

            $attributes = [
                'credit_authorization_path' => $data['credit_authorization_path'],
                'credit_authorization_original_name' => $data['credit_authorization_original_name'] ?? $record->credit_authorization_original_name,
            ];

            if ($isRejected) {
                $attributes = array_merge($attributes, [
                    'status' => 'pending',
                    'rejection_reason' => null,
                    'accountant_verified_at' => null,
                    'accountant_verified_by' => null,
                    'accountant_notes' => null,
                    'stock_deducted_at' => $stockDeducted ? now() : null,
                ]);
            }

            $record->update($attributes);

            if ($oldPath && $oldPath !== $data['credit_authorization_path']) {
                Storage::disk('s3')->delete($oldPath);
            }
        });
    }

    /**
     * Mark an outstanding credit sale as awaiting accountant payment-proof review.
     */
    public static function requestProofReview(SalesRecord $record, int $requesterId): void
    {
        DB::transaction(function () use ($record, $requesterId) {
            $record = SalesRecord::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! $record->is_credit || $record->status !== 'approved' || ! $record->isOutstanding()) {
                throw ValidationException::withMessages([
                    'status' => 'Only approved outstanding credit sales can request a proof review.',
                ]);
            }

            if ($record->agent_id !== $requesterId) {
                throw ValidationException::withMessages([
                    'status' => 'You can only request a proof review for your own credit sales.',
                ]);
            }

            if ($record->hasPaymentProof()) {
                throw ValidationException::withMessages([
                    'payment_proof_path' => 'A payment proof is already uploaded for this sale.',
                ]);
            }

            if ($record->hasPendingProofReview()) {
                throw ValidationException::withMessages([
                    'status' => 'A proof review is already pending for this sale.',
                ]);
            }

            $record->update([
                'proof_review_requested_at' => now(),
                'proof_review_requested_by' => $requesterId,
            ]);
        });

        NotificationService::notifyRoles(
            ['admin', 'supervisor', 'accountant', 'general_accountant', 'auditor'],
            'credit_proof_review_requested',
            'Payment proof review requested',
            "Agent #{$record->agent_id} has requested a payment proof review for credit sale #{$record->id}.",
            $record->id,
            'sales_record'
        );
    }

    /**
     * Allocate warehouse stock to the agent for an open/retail market sale.
     *
     * Locks the linked stock request and the warehouse inventory rows, re-checks
     * availability, and only then moves stock from the warehouse to the agent's
     * stock, preventing race conditions between concurrent approvals.
     */
    protected static function allocateWarehouseStock(SalesRecord $record, int $accountantId): void
    {
        $warehouseId = $record->warehouse_id;

        if (! $warehouseId) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'This sales record has no warehouse assigned for stock fulfillment.',
            ]);
        }

        if (! $record->agent_id) {
            throw ValidationException::withMessages([
                'agent_id' => 'This sales record has no agent assigned for stock allocation.',
            ]);
        }

        $transfer = StockTransfer::where('sales_record_id', $record->id)
            ->lockForUpdate()
            ->first();

        if (! $transfer) {
            throw ValidationException::withMessages([
                'status' => 'No stock request was found for this sales record.',
            ]);
        }

        if ($transfer->status === StockTransferStatus::Received) {
            return;
        }

        $untouchedApproved = $transfer->status === StockTransferStatus::Approved
            && blank($transfer->received_at)
            && blank($transfer->dispatched_at);

        $alreadyDispatched = $transfer->status === StockTransferStatus::Dispatched
            && blank($transfer->received_at);

        if ($transfer->status !== StockTransferStatus::Requested && ! $untouchedApproved && ! $alreadyDispatched) {
            throw ValidationException::withMessages([
                'status' => 'The stock request for this sales record has already been processed.',
            ]);
        }

        $transfer->load('items.productType');

        $lines = $transfer->items->map(fn (StockTransferItem $item): array => [
            'product_name' => $item->productType?->name ?? 'Unknown',
            'product_type_id' => $item->product_type_id,
            'grammage' => $item->grammage,
            'quantity' => $item->quantity,
        ])->all();

        $inventories = collect();

        if (! $alreadyDispatched) {
            $inventories = self::lockInventoryRows($warehouseId, $lines);

            $insufficient = self::insufficientInventoryLines($warehouseId, $inventories, $lines);

            if (! empty($insufficient)) {
                throw ValidationException::withMessages([
                    'status' => 'Insufficient warehouse stock for this sales record: '.implode(', ', $insufficient).' No stock was moved.',
                ]);
            }
        }

        foreach ($lines as $line) {
            $key = "{$warehouseId}-{$line['product_type_id']}-{$line['grammage']}";

            if (! $alreadyDispatched) {
                $inventories[$key]->decrement('quantity', $line['quantity']);

                StockBatchService::consume(
                    $warehouseId,
                    (int) $line['product_type_id'],
                    (int) $line['grammage'],
                    (float) $line['quantity'],
                    'Warehouse allocation to agent',
                    SalesRecord::class,
                    $record->id,
                    auth()->user(),
                    true,
                );
            }

            AgentStock::firstOrCreate(
                [
                    'user_id' => $record->agent_id,
                    'product_type_id' => $line['product_type_id'],
                    'product_name' => $line['product_name'],
                    'grammage' => $line['grammage'],
                ],
                ['quantity' => 0]
            )->increment('quantity', $line['quantity']);

            if (! $alreadyDispatched) {
                StockTransaction::create([
                    'type' => 'disbursed',
                    'transaction_date' => now()->toDateString(),
                    'product_type_id' => $line['product_type_id'],
                    'product_name' => $line['product_name'],
                    'grammage' => $line['grammage'],
                    'quantity' => $line['quantity'],
                    'disbursed_to' => "Allocated to Agent #{$record->agent_id} (Sales #{$record->id})",
                    'user_id' => $record->agent_id,
                    'warehouse_id' => $warehouseId,
                ]);
            }
        }

        $transfer->update([
            'status' => StockTransferStatus::Received,
            'approved_by' => $accountantId,
            'approved_at' => now(),
            'received_by' => $accountantId,
            'received_at' => now(),
        ]);
    }

    /**
     * Re-apply the stock movement that was reversed when a sales record was
     * rejected, so the record can enter the approval queue again.
     */
    protected static function reapplyStockForResubmission(SalesRecord $record): bool
    {
        if ($record->requiresWarehouseAllocation()) {
            self::reactivateWarehouseStockRequest($record);

            return false;
        }

        if ($record->stock_deducted_at === null) {
            return false;
        }

        if ($record->stock_source === 'distributor' && $record->distributor_id) {
            DistributorInventoryService::deductForSale($record);

            return true;
        }

        if ($record->warehouse_id && in_array($record->agent_type, [
            'warehouse_manager',
            'regional_manager',
            'area_sales_manager',
            'merchandiser',
        ], true)) {
            self::deductWarehouseStockForResubmission($record);

            return true;
        }

        self::deductAgentHeldStockForResubmission($record);

        return true;
    }

    protected static function deductAgentHeldStockForResubmission(SalesRecord $record): void
    {
        $products = $record->products ?? [];
        $agentId = (int) $record->agent_id;

        foreach ($products as $product) {
            $productName = $product['product_name'] ?? null;
            $grammage = (int) ($product['grammage'] ?? 0);
            $quantity = (int) ($product['quantity'] ?? 0);

            if (! $productName || $grammage <= 0 || $quantity <= 0 || ! $agentId) {
                continue;
            }

            $stock = AgentStock::where('user_id', $agentId)
                ->where('product_name', $productName)
                ->where('grammage', $grammage)
                ->lockForUpdate()
                ->first();

            if (! $stock || $stock->quantity < $quantity) {
                throw ValidationException::withMessages([
                    'receipt_path' => 'Insufficient stock for '.$productName
                        .'. The rejected sale cannot be resubmitted until the stock is available.',
                ]);
            }
        }

        foreach ($products as $product) {
            $productName = $product['product_name'] ?? null;
            $grammage = (int) ($product['grammage'] ?? 0);
            $quantity = (int) ($product['quantity'] ?? 0);

            if (! $productName || $grammage <= 0 || $quantity <= 0 || ! $agentId) {
                continue;
            }

            AgentStock::where('user_id', $agentId)
                ->where('product_name', $productName)
                ->where('grammage', $grammage)
                ->lockForUpdate()
                ->first()
                ?->decrement('quantity', $quantity);
        }
    }

    protected static function deductWarehouseStockForResubmission(SalesRecord $record): void
    {
        $warehouseId = (int) $record->warehouse_id;
        $lines = self::resolveProductLines($record->products ?? []);

        if ($warehouseId <= 0 || $lines === []) {
            throw ValidationException::withMessages([
                'receipt_path' => 'This rejected sale has no warehouse stock details to resubmit.',
            ]);
        }

        $inventories = self::lockInventoryRows($warehouseId, $lines);
        $insufficient = self::insufficientInventoryLines($warehouseId, $inventories, $lines);

        if (! empty($insufficient)) {
            throw ValidationException::withMessages([
                'receipt_path' => 'Insufficient warehouse stock: '.implode(', ', $insufficient),
            ]);
        }

        $consumeBatches = $record->agent_type !== 'merchandiser';

        foreach ($lines as $line) {
            $key = "{$warehouseId}-{$line['product_type_id']}-{$line['grammage']}";

            $inventories[$key]->decrement('quantity', $line['quantity']);

            if ($consumeBatches) {
                StockBatchService::consume(
                    $warehouseId,
                    (int) $line['product_type_id'],
                    (int) $line['grammage'],
                    (float) $line['quantity'],
                    'Warehouse sale resubmission',
                    SalesRecord::class,
                    $record->id,
                    User::find($record->agent_id),
                    true,
                );
            }

            StockTransaction::create([
                'type' => 'disbursed',
                'transaction_date' => now()->toDateString(),
                'product_type_id' => $line['product_type_id'],
                'product_name' => $line['product_name'],
                'grammage' => $line['grammage'],
                'quantity' => $line['quantity'],
                'disbursed_to' => "Warehouse sale resubmission (Sales #{$record->id})",
                'user_id' => $record->agent_id,
                'warehouse_id' => $warehouseId,
            ]);
        }
    }

    protected static function reactivateWarehouseStockRequest(SalesRecord $record): void
    {
        $transfer = StockTransfer::where('sales_record_id', $record->id)
            ->lockForUpdate()
            ->first();

        if (! $transfer) {
            throw ValidationException::withMessages([
                'receipt_path' => 'The stock request for this sale is missing. Ask an administrator to recreate it.',
            ]);
        }

        if ($transfer->status !== StockTransferStatus::Cancelled) {
            return;
        }

        $transfer->update([
            'status' => StockTransferStatus::Requested,
            'requested_by' => $record->agent_id,
            'approved_by' => null,
            'approved_at' => null,
            'supervisor_approved_by' => null,
            'supervisor_approved_at' => null,
            'dispatched_by' => null,
            'received_by' => null,
            'received_at' => null,
            'rejection_reason' => null,
        ]);
    }

    /**
     * Restore deducted stock to the agent.
     */
    protected static function restoreStock(SalesRecord $record): void
    {
        if ($record->distributor_id && $record->stock_source === 'distributor') {
            DistributorInventoryService::restoreForSale($record);

            return;
        }

        if (in_array($record->agent_type, ['warehouse_manager', 'regional_manager', 'area_sales_manager'], true) && $record->warehouse_id) {
            self::restoreWarehouseStock($record);

            return;
        }

        if ($record->agent_type === 'merchandiser' && $record->warehouse_id && $record->stock_source === 'warehouse') {
            self::restoreWarehouseStock($record);

            return;
        }

        foreach ($record->products ?? [] as $product) {
            $productName = $product['product_name'] ?? null;
            $grammage = $product['grammage'] ?? null;
            $quantity = (int) ($product['quantity'] ?? 0);

            if (! $productName || ! $grammage || $quantity <= 0 || ! $record->agent_id) {
                continue;
            }

            AgentStock::where('user_id', $record->agent_id)
                ->where('product_name', $productName)
                ->where('grammage', $grammage)
                ->lockForUpdate()
                ->first()
                ?->increment('quantity', $quantity);
        }
    }

    /**
     * Restore warehouse inventory deducted by a direct warehouse sale.
     */
    protected static function restoreWarehouseStock(SalesRecord $record): void
    {
        foreach ($record->products ?? [] as $product) {
            $productName = $product['product_name'] ?? null;
            $grammage = (int) ($product['grammage'] ?? 0);
            $quantity = (int) ($product['quantity'] ?? 0);

            if (! $productName || $grammage <= 0 || $quantity <= 0) {
                continue;
            }

            $productType = ProductType::where('name', $productName)->first();

            if (! $productType) {
                continue;
            }

            Inventory::where('warehouse_id', $record->warehouse_id)
                ->where('product_type_id', $productType->id)
                ->where('grammage', $grammage)
                ->lockForUpdate()
                ->first()
                ?->increment('quantity', $quantity);
        }
    }

    protected static function assertCollectable(SalesRecord $record): void
    {
        if (! $record->is_credit || $record->status !== 'approved' || ! $record->isOutstanding()) {
            throw ValidationException::withMessages([
                'status' => 'This credit sale is not ready for collection.',
            ]);
        }

        if (! $record->hasPaymentProof()) {
            throw ValidationException::withMessages([
                'payment_proof_path' => 'A payment proof must be uploaded before this credit sale can be marked as collected.',
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     */
    protected static function computeTotalValue(array $products): float
    {
        return round(ProductLinePricing::total($products), 2);
    }

    /**
     * @param  array<int|string, float|int|string|null>  $prices
     */
    public static function updateCartonPrices(SalesRecord $record, array $prices, ?int $userId = null): void
    {
        $user = $userId ? User::find($userId) : auth()->user();

        if (! $user?->canSetTransactionCartonPrice()) {
            throw ValidationException::withMessages([
                'carton_price' => 'You are not authorised to change carton prices on transactions.',
            ]);
        }

        if ($record->isLocked()) {
            throw ValidationException::withMessages([
                'status' => 'Carton prices cannot be changed after the sales record is finalised.',
            ]);
        }

        DB::transaction(function () use ($record, $prices): void {
            $products = $record->products ?? [];

            foreach ($products as $index => &$product) {
                if (! array_key_exists($index, $prices)) {
                    continue;
                }

                $value = $prices[$index];

                if ($value !== null && $value !== '' && (float) $value < 0) {
                    throw ValidationException::withMessages([
                        'carton_price' => 'Carton prices cannot be negative.',
                    ]);
                }

                $product['carton_price'] = ($value === null || $value === '') ? null : (float) $value;

                $productType = ProductType::where('name', $product['product_name'] ?? null)->first();
                $product['carton_quantity'] = (int) ($product['carton_quantity'] ?? 0) > 0
                    ? (int) $product['carton_quantity']
                    : ($productType?->cartonQuantityFor((int) ($product['grammage'] ?? 0)) ?? 1);

                if (array_key_exists('cartons', $product) || array_key_exists('pieces', $product)) {
                    $product['quantity'] = ProductLinePricing::quantityFromCartons(
                        (int) ($product['cartons'] ?? 0),
                        (int) ($product['pieces'] ?? 0),
                        (int) $product['carton_quantity'],
                    );
                }
            }
            unset($product);

            $record->update([
                'products' => $products,
                'total_value' => round(ProductLinePricing::total($products), 2),
            ]);
        });
    }
}
