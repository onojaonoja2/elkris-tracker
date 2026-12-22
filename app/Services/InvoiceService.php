<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\Supplier;
use App\Models\User;
use App\Support\ProductLinePricing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): Invoice
    {
        $type = $data['type'] ?? InvoiceType::Sales->value;
        $type = $type instanceof InvoiceType ? $type : InvoiceType::tryFrom((string) $type);

        if (! $type) {
            throw ValidationException::withMessages([
                'type' => 'Select a valid invoice type.',
            ]);
        }

        $lines = self::normaliseLines($data['lines'] ?? []);

        if ($lines === []) {
            throw ValidationException::withMessages([
                'lines' => 'Add at least one invoice line.',
            ]);
        }

        $customer = $type === InvoiceType::Sales
            ? self::resolveCustomer($data)
            : null;

        if ($type === InvoiceType::Purchase && blank($data['supplier_id'] ?? null) && blank($data['vendor_name'] ?? null)) {
            throw ValidationException::withMessages([
                'vendor_name' => 'Select a supplier or enter the supplier name for a purchase invoice.',
            ]);
        }

        $date = Carbon::parse($data['invoice_date'] ?? now());
        $office = InvoiceSettingsService::resolveOffice($data['office_key'] ?? null);

        return DB::transaction(function () use ($data, $actor, $type, $lines, $date, $customer, $office): Invoice {
            $supplier = $type === InvoiceType::Purchase && filled($data['supplier_id'] ?? null)
                ? Supplier::query()->find($data['supplier_id'])
                : null;

            $invoice = Invoice::create([
                'type' => $type,
                'number' => $data['number'] ?? DocumentNumberService::next(
                    $type === InvoiceType::Sales ? 'sales_invoice' : 'purchase_invoice',
                    $date,
                ),
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'customer_id' => $type === InvoiceType::Sales ? $customer?->id : null,
                'supplier_id' => $type === InvoiceType::Purchase ? ($data['supplier_id'] ?? null) : null,
                'vendor_name' => $type === InvoiceType::Purchase
                    ? ($supplier?->name ?? $data['vendor_name'] ?? null)
                    : null,
                'sales_record_id' => $data['sales_record_id'] ?? null,
                'order_id' => $type === InvoiceType::Sales ? ($data['order_id'] ?? null) : null,
                'purchase_order_id' => $type === InvoiceType::Purchase ? ($data['purchase_order_id'] ?? null) : null,
                'goods_receipt_note_id' => $type === InvoiceType::Purchase ? ($data['goods_receipt_note_id'] ?? null) : null,
                'invoice_date' => $date->toDateString(),
                'due_date' => Carbon::parse($data['due_date'] ?? $date->copy()->addDays(30))->toDateString(),
                'status' => InvoiceStatus::Draft,
                'wht_rate' => $type === InvoiceType::Purchase ? max(0, min(100, (float) ($data['wht_rate'] ?? 0))) : 0,
                'currency' => $data['currency'] ?? 'NGN',
                'notes' => $data['notes'] ?? null,
                'agent_number' => filled($data['agent_number'] ?? null) ? trim((string) $data['agent_number']) : null,
                'office_key' => $office['key'] ?? null,
                'office_name' => $office['name'] ?? null,
                'office_address' => $office['address'] ?? null,
                'created_by' => $actor->id,
            ]);

            foreach ($lines as $line) {
                $invoice->lines()->create($line);
            }

            $invoice->syncFinancialState();

            return $invoice->fresh('lines');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function update(Invoice $invoice, array $data, User $actor): Invoice
    {
        if (! $invoice->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft invoices can be edited.',
            ]);
        }

        $lines = self::normaliseLines($data['lines'] ?? $invoice->lines->map(fn ($line): array => [
            'account_id' => $line->account_id,
            'product_type_id' => $line->product_type_id,
            'description' => $line->description,
            'quantity' => $line->quantity,
            'unit_price' => $line->unit_price,
            'discount' => $line->discount,
            'tax_rate' => $line->tax_rate,
        ])->all());

        if ($lines === []) {
            throw ValidationException::withMessages([
                'lines' => 'Add at least one invoice line.',
            ]);
        }

        $customer = $invoice->customer;

        if ($invoice->type === InvoiceType::Sales
            && (filled($data['customer_id'] ?? null) || filled($data['new_customer_name'] ?? null))) {
            $customer = self::resolveCustomer($data);
        }

        $officeProvided = array_key_exists('office_key', $data);
        $office = $officeProvided
            ? InvoiceSettingsService::resolveOffice($data['office_key'] ?? null)
            : null;

        return DB::transaction(function () use ($invoice, $data, $lines, $customer, $officeProvided, $office): Invoice {
            $supplier = filled($data['supplier_id'] ?? null)
                ? Supplier::query()->find($data['supplier_id'])
                : null;

            $presentation = [
                'agent_number' => array_key_exists('agent_number', $data)
                    ? (filled($data['agent_number']) ? trim((string) $data['agent_number']) : null)
                    : $invoice->agent_number,
            ];

            if ($officeProvided) {
                $presentation['office_key'] = $office['key'] ?? null;
                $presentation['office_name'] = $office['name'] ?? null;
                $presentation['office_address'] = $office['address'] ?? null;
            }

            $invoice->update([
                'customer_id' => $invoice->type === InvoiceType::Sales
                    ? ($customer?->id ?? $invoice->customer_id)
                    : $invoice->customer_id,
                'supplier_id' => $data['supplier_id'] ?? $invoice->supplier_id,
                'vendor_name' => $supplier?->name ?? $data['vendor_name'] ?? $invoice->vendor_name,
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? $invoice->supplier_invoice_number,
                'purchase_order_id' => $data['purchase_order_id'] ?? $invoice->purchase_order_id,
                'goods_receipt_note_id' => $data['goods_receipt_note_id'] ?? $invoice->goods_receipt_note_id,
                'invoice_date' => Carbon::parse($data['invoice_date'] ?? $invoice->invoice_date)->toDateString(),
                'due_date' => Carbon::parse($data['due_date'] ?? $invoice->due_date)->toDateString(),
                'wht_rate' => $invoice->type === InvoiceType::Purchase ? max(0, min(100, (float) ($data['wht_rate'] ?? $invoice->wht_rate ?? 0))) : 0,
                'notes' => $data['notes'] ?? $invoice->notes,
                ...$presentation,
            ]);

            $invoice->lines()->delete();

            foreach ($lines as $line) {
                $invoice->lines()->create($line);
            }

            $invoice->syncFinancialState();

            return $invoice->fresh('lines');
        });
    }

    public static function post(Invoice $invoice, User $actor): Invoice
    {
        if ($invoice->type === InvoiceType::Purchase && $invoice->purchase_order_id) {
            SupplierInvoiceMatchingService::assertMatch($invoice, $actor);
        }

        AccountingPostingService::postInvoice($invoice, $actor);

        return $invoice->fresh(['lines', 'journalEntry']);
    }

    public static function void(Invoice $invoice, User $actor, string $reason): Invoice
    {
        if (! $actor->hasAnyRole(['admin', 'manager', 'general_manager'])) {
            throw ValidationException::withMessages([
                'status' => 'Only management can void a posted invoice.',
            ]);
        }

        $invoice->refresh()->load('journalEntry');

        if (! $invoice->journalEntry) {
            throw ValidationException::withMessages([
                'status' => 'Only posted invoices can be voided.',
            ]);
        }

        if ($invoice->status === InvoiceStatus::Void) {
            throw ValidationException::withMessages([
                'status' => 'This invoice has already been voided.',
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'A void reason is required.',
            ]);
        }

        DB::transaction(function () use ($invoice, $actor, $reason): void {
            AccountingService::reverse($invoice->journalEntry, $actor, $reason);

            $invoice->update([
                'status' => InvoiceStatus::Void,
                'voided_at' => now(),
                'voided_by' => $actor->id,
                'void_reason' => $reason,
                'balance' => 0,
            ]);
        });

        return $invoice->fresh();
    }

    public static function createFromSalesRecord(SalesRecord $record, User $actor, bool $post = true): Invoice
    {
        $existing = Invoice::query()->where('sales_record_id', $record->id)->first();

        if ($existing) {
            return $existing;
        }

        $customer = self::customerFor($record);

        $lines = collect($record->products ?? [])
            ->map(function (array $product): array {
                $quantity = max(0.01, (float) ($product['quantity'] ?? 0));
                $unitPrice = (float) ($product['price'] ?? 0);

                if ($unitPrice <= 0 && $quantity > 0) {
                    $unitPrice = round((float) ($product['line_total'] ?? 0) / $quantity, 2);
                }

                return [
                    'description' => trim(($product['product_name'] ?? 'Product').' '.($product['grammage'] ?? '')),
                    'product_type_id' => ProductType::query()->where('name', $product['product_name'] ?? null)->value('id'),
                    'quantity' => $quantity,
                    'unit_price' => max(0, $unitPrice),
                    'discount' => 0,
                    'tax_rate' => 0,
                ];
            })
            ->filter(fn (array $line): bool => $line['unit_price'] > 0)
            ->values()
            ->all();

        if ($lines === []) {
            $lines = [[
                'description' => 'Credit sale SR-'.$record->id,
                'quantity' => 1,
                'unit_price' => (float) $record->total_value,
                'discount' => 0,
                'tax_rate' => 0,
            ]];
        }

        $invoice = self::create([
            'type' => InvoiceType::Sales->value,
            'customer_id' => $customer?->id,
            'sales_record_id' => $record->id,
            'invoice_date' => $record->created_at?->toDateString() ?? now()->toDateString(),
            'due_date' => $record->expected_collection_date?->toDateString() ?? now()->addDays(30)->toDateString(),
            'lines' => $lines,
            'notes' => 'Generated from sales record SR-'.$record->id,
        ], $actor);

        self::alignToSalesRecordTotal($invoice, (float) $record->total_value);

        if ($post && config('finance.auto_post', true) && AccountingService::configured()) {
            self::post($invoice, $actor);
        }

        return $invoice->fresh(['lines', 'journalEntry']);
    }

    /**
     * Create (and optionally immediately post) the sales invoice for an order.
     *
     * @param  array{office_key?: string|null, agent_number?: string|null}  $presentation
     */
    public static function createFromOrder(Order $order, User $actor, bool $post = true, array $presentation = []): Invoice
    {
        $existing = Invoice::query()->where('order_id', $order->id)->first();

        if ($existing) {
            return $existing;
        }

        $order->loadMissing(['products', 'customer']);

        $lines = $order->products
            ->map(function (Product $product): array {
                $productType = $product->product_type_id
                    ? ProductType::query()->find($product->product_type_id)
                    : ProductType::query()->where('name', $product->product_name)->first();

                $lineTotal = ProductLinePricing::lineTotal([
                    'product_name' => $product->product_name,
                    'grammage' => (int) $product->grammage,
                    'quantity' => (int) $product->quantity,
                    'cartons' => $product->cartons,
                    'pieces' => $product->pieces,
                    'carton_quantity' => $product->carton_quantity,
                    'price' => (float) $product->price,
                    'carton_price' => $product->carton_price !== null ? (float) $product->carton_price : null,
                    'price_tier' => $product->price_tier ?? 'retail',
                ], $productType);

                $quantity = max(0.01, (float) $product->quantity);
                $unitPrice = $quantity > 0 ? round($lineTotal / $quantity, 2) : 0.0;
                $grammage = ProductType::formatGrammage($productType, (int) $product->grammage);
                $description = trim(($product->product_name ?? 'Product').' '.$grammage);

                if ((int) ($product->free_quantity ?? 0) > 0) {
                    $description .= ' (incl. '.(int) $product->free_quantity.' free)';
                }

                return [
                    'description' => $description,
                    'product_type_id' => $product->product_type_id ?: $productType?->id,
                    'quantity' => $quantity,
                    'unit_price' => max(0, $unitPrice),
                    'discount' => 0,
                    'tax_rate' => 0,
                ];
            })
            ->filter(fn (array $line): bool => $line['unit_price'] > 0)
            ->values()
            ->all();

        if ($lines === []) {
            $lines = [[
                'description' => 'Order #'.$order->id,
                'quantity' => 1,
                'unit_price' => max(0, (float) $order->total_price),
                'discount' => 0,
                'tax_rate' => 0,
            ]];
        }

        $invoice = self::create([
            'type' => InvoiceType::Sales->value,
            'customer_id' => $order->customer_id,
            'order_id' => $order->id,
            'invoice_date' => $order->created_at?->toDateString() ?? now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'lines' => $lines,
            'notes' => 'Generated from Order #'.$order->id,
            'office_key' => $presentation['office_key'] ?? null,
            'agent_number' => $presentation['agent_number'] ?? null,
        ], $actor);

        self::alignToSalesRecordTotal($invoice, (float) $order->total_price);

        if ($post) {
            return self::attemptImmediatePost($invoice->fresh(['lines']), $actor);
        }

        return $invoice->fresh(['lines']);
    }

    /**
     * Post an invoice immediately, provisioning the chart of accounts and
     * accounting period when necessary. Posting failures propagate so the
     * caller can roll back instead of leaving a draft/pending document.
     */
    public static function attemptImmediatePost(Invoice $invoice, User $actor): Invoice
    {
        $invoice = $invoice->fresh(['lines']);

        if ($invoice->status !== InvoiceStatus::Draft) {
            return $invoice;
        }

        FinanceSetupService::ensurePostingReadyFor($invoice->invoice_date ?? now());

        return self::post($invoice, $actor);
    }

    public static function flag(Invoice $invoice, User $actor, string $reason): Invoice
    {
        return FinanceDocumentReviewService::flag($invoice, $actor, $reason);
    }

    public static function resolveFlag(Invoice $invoice, User $actor, ?string $notes = null): Invoice
    {
        return FinanceDocumentReviewService::resolveFlag($invoice, $actor, $notes);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function resolveCustomer(array $data): Customer
    {
        $customerId = filled($data['customer_id'] ?? null)
            ? (int) $data['customer_id']
            : null;
        $name = filled($data['new_customer_name'] ?? null)
            ? trim((string) $data['new_customer_name'])
            : null;
        $phone = $data['new_customer_phone'] ?? null;
        $stateId = filled($data['new_customer_state_id'] ?? null)
            ? (int) $data['new_customer_state_id']
            : null;

        if (! $customerId && ! $name) {
            throw ValidationException::withMessages([
                'customer_id' => 'Select an existing customer or enter a new customer name.',
            ]);
        }

        $customer = CustomerResolver::resolveOrCreate(
            $customerId,
            $name,
            $phone,
            null,
            $stateId,
        );

        if (! $customer) {
            throw ValidationException::withMessages([
                'customer_id' => 'Select a valid customer or enter a new customer name.',
            ]);
        }

        return $customer;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    private static function normaliseLines(array $lines): array
    {
        $normalised = [];

        foreach ($lines as $line) {
            $quantity = max(0, (float) ($line['quantity'] ?? 0));
            $unitPrice = max(0, (float) ($line['unit_price'] ?? 0));

            if ($quantity <= 0 || $unitPrice <= 0) {
                continue;
            }

            $normalised[] = [
                'account_id' => $line['account_id'] ?? null,
                'product_type_id' => $line['product_type_id'] ?? null,
                'description' => $line['description'] ?? 'Invoice line',
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => max(0, (float) ($line['discount'] ?? 0)),
                'tax_rate' => max(0, (float) ($line['tax_rate'] ?? 0)),
            ];
        }

        return $normalised;
    }

    private static function customerFor(SalesRecord $record): ?Customer
    {
        if ($record->customer_id) {
            return $record->customer;
        }

        return CustomerResolver::resolveForCreditSale(
            null,
            filled($record->customer_name) ? $record->customer_name : 'Walk-in Customer',
            $record->customer_phone,
            $record->agent_id,
        );
    }

    private static function alignToSalesRecordTotal(Invoice $invoice, float $targetTotal): void
    {
        $invoice->refresh()->load('lines');
        $difference = round($targetTotal - (float) $invoice->total, 2);

        if (abs($difference) < 0.005) {
            return;
        }

        if ($difference < 0) {
            $line = $invoice->lines->sortByDesc('line_total')->first();

            if ($line) {
                $line->update([
                    'discount' => round((float) $line->discount + abs($difference), 2),
                ]);
            }
        } else {
            $invoice->lines()->create([
                'description' => 'Price adjustment',
                'quantity' => 1,
                'unit_price' => $difference,
                'discount' => 0,
                'tax_rate' => 0,
            ]);
        }

        $invoice->syncFinancialState();
    }
}
