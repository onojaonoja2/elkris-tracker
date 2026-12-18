<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PriceTier;
use App\Enums\ProductTypeVisibility;
use App\Enums\VoucherType;
use App\Models\Customer;
use App\Models\DeliveryNote;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\StockTransaction;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\ProductLinePricing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffOrderService
{
    /**
     * Create an order raised by an accountant, general accountant or warehouse
     * manager. Stock is deducted from the selected warehouse immediately and
     * may drive the inventory balance negative. A linked invoice and delivery
     * note are generated in the same transaction.
     *
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): Order
    {
        if (! $actor->canRaiseStaffOrders()) {
            throw ValidationException::withMessages([
                'customer_id' => 'You are not authorised to raise orders.',
            ]);
        }

        $customer = self::resolveCustomer($data, $actor);

        $warehouse = Warehouse::query()
            ->whereKey($data['warehouse_id'] ?? null)
            ->where('is_active', true)
            ->first();

        if (! $warehouse) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'Select an active source warehouse.',
            ]);
        }

        $tier = PriceTier::resolve($data['price_tier'] ?? null);
        $lines = self::resolveLines($data['items'] ?? [], $tier);

        if ($lines === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one product to this order.',
            ]);
        }

        $totalPrice = round(array_sum(array_column($lines, 'line_total')), 2);

        $order = DB::transaction(function () use ($data, $actor, $customer, $warehouse, $lines, $totalPrice): Order {
            $order = Order::create([
                'customer_id' => $customer->id,
                'user_id' => $actor->id,
                'status' => OrderStatus::Pending,
                'assignment_status' => AssignmentStatus::None,
                'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
                'total_price' => $totalPrice,
                'delivery_details' => $data['delivery_details'] ?? null,
                'stock_source' => 'warehouse',
                'warehouse_id' => $warehouse->id,
                'is_staff_raised' => true,
            ]);

            foreach ($lines as $line) {
                $order->products()->create([
                    'product_type_id' => $line['product_type_id'],
                    'product_name' => $line['product_name'],
                    'grammage' => $line['grammage'],
                    'quantity' => $line['quantity'],
                    'cartons' => $line['cartons'],
                    'pieces' => $line['pieces'],
                    'carton_quantity' => $line['carton_quantity'],
                    'price' => $line['price'],
                    'carton_price' => $line['carton_price'],
                    'price_tier' => $line['price_tier'],
                    'promotion_type' => $line['promotion_type'],
                    'free_quantity' => $line['free_quantity'],
                ]);

                $inventory = Inventory::query()
                    ->where('warehouse_id', $warehouse->id)
                    ->where('product_type_id', $line['product_type_id'])
                    ->where('grammage', $line['grammage'])
                    ->lockForUpdate()
                    ->first();

                if (! $inventory) {
                    $inventory = Inventory::create([
                        'warehouse_id' => $warehouse->id,
                        'product_type_id' => $line['product_type_id'],
                        'grammage' => $line['grammage'],
                        'quantity' => 0,
                    ]);
                }

                $inventory->decrement('quantity', $line['quantity']);

                StockBatchService::consume(
                    $warehouse->id,
                    (int) $line['product_type_id'],
                    (int) $line['grammage'],
                    (float) $line['quantity'],
                    'Staff order dispatch',
                    Order::class,
                    $order->id,
                    $actor,
                    true,
                );

                StockTransaction::create([
                    'type' => 'disbursed',
                    'transaction_date' => now()->toDateString(),
                    'product_type_id' => $line['product_type_id'],
                    'product_name' => $line['product_name'],
                    'grammage' => $line['grammage'],
                    'quantity' => $line['quantity'],
                    'disbursed_to' => "Order #{$order->id} (staff order)",
                    'reference_type' => Order::class,
                    'reference_id' => $order->id,
                    'user_id' => $actor->id,
                    'warehouse_id' => $warehouse->id,
                ]);
            }

            DeliveryNote::create([
                'number' => DocumentNumberService::next('delivery_note', now()),
                'order_id' => $order->id,
                'warehouse_id' => $warehouse->id,
                'customer_id' => $customer->id,
                'issued_by' => $actor->id,
                'issued_at' => now(),
                'status' => 'issued',
            ]);

            $invoice = InvoiceService::createFromOrder($order, $actor, false, [
                'office_key' => $data['office_key'] ?? null,
                'agent_number' => filled($data['agent_number'] ?? null) ? trim((string) $data['agent_number']) : null,
            ]);
            InvoiceService::attemptImmediatePost($invoice, $actor);

            return $order->fresh(['products', 'invoice', 'deliveryNote']);
        });

        return $order->fresh(['products', 'invoice', 'deliveryNote']);
    }

    /**
     * Confirm fulfilment for a staff-raised order and optionally record its payment.
     *
     * Full payment settles the linked invoice's remaining balance; partial
     * payment records the entered amount against the invoice. A posted receipt
     * voucher and journal entry are created for any amount collected. No payment
     * marks the order delivered without creating a voucher or changing the
     * invoice balance.
     *
     * @param  array<string, mixed>  $paymentData
     */
    public static function confirmDelivery(Order $order, User $actor, array $paymentData = []): Order
    {
        if (! ($actor->canRaiseStaffOrders() || $actor->hasAnyRole(['admin', 'manager', 'general_manager']))) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to confirm delivery for this order.',
            ]);
        }

        $order->refresh();

        if (! $order->isStaffRaised()) {
            throw ValidationException::withMessages([
                'status' => 'Only staff-raised orders can be confirmed through this flow.',
            ]);
        }

        if (in_array($order->status, [OrderStatus::Delivered, OrderStatus::Cancelled], true)) {
            throw ValidationException::withMessages([
                'status' => 'This order can no longer be marked as delivered.',
            ]);
        }

        $paymentStatus = $paymentData['payment_status'] ?? null;

        if (! in_array($paymentStatus, ['full', 'partial', 'no_payment'], true)) {
            throw ValidationException::withMessages([
                'payment_status' => 'Select full payment, partial payment, or no payment.',
            ]);
        }

        return DB::transaction(function () use ($order, $actor, $paymentData, $paymentStatus): Order {
            $order->loadMissing(['customer', 'invoice', 'deliveryNote']);

            $invoice = $order->invoice;

            if (! $invoice) {
                $invoice = InvoiceService::createFromOrder($order, $actor, false);
            }

            $invoice->refresh();

            if ($invoice->status === InvoiceStatus::Void) {
                throw ValidationException::withMessages([
                    'payment_status' => 'This order has a void invoice; fulfilment cannot be confirmed.',
                ]);
            }

            if ($invoice->status === InvoiceStatus::Draft) {
                FinanceSetupService::ensurePostingReadyFor($invoice->invoice_date ?? now());
                InvoiceService::post($invoice, $actor);
                $invoice->refresh();
            }

            if (! in_array($invoice->status, [InvoiceStatus::Posted, InvoiceStatus::PartiallyPaid, InvoiceStatus::Paid], true)) {
                throw ValidationException::withMessages([
                    'payment_status' => 'The linked invoice must be posted before fulfilment can be confirmed.',
                ]);
            }

            if (in_array($paymentStatus, ['full', 'partial'], true)) {
                $outstanding = round($invoice->outstandingBalance(), 2);

                if ($outstanding <= 0.005) {
                    if ($paymentStatus === 'partial') {
                        throw ValidationException::withMessages([
                            'amount_paid' => 'This invoice has no outstanding balance. Select Full payment to confirm delivery.',
                        ]);
                    }
                } else {
                    $amount = $paymentStatus === 'full'
                        ? $outstanding
                        : round((float) ($paymentData['amount_paid'] ?? 0), 2);

                    if ($paymentStatus === 'partial') {
                        if ($amount <= 0) {
                            throw ValidationException::withMessages([
                                'amount_paid' => 'Enter the amount paid.',
                            ]);
                        }

                        if ($amount >= $outstanding - 0.005) {
                            throw ValidationException::withMessages([
                                'amount_paid' => 'Partial payment must be less than the outstanding balance of ₦'
                                    .number_format($outstanding, 2).'. Select Full payment to settle the balance.',
                            ]);
                        }
                    }

                    $paymentDate = Carbon::parse($paymentData['payment_date'] ?? now());
                    $paymentMethod = (string) ($paymentData['payment_method'] ?? 'bank_transfer');

                    if (! in_array($paymentMethod, ['bank_transfer', 'cash', 'cheque', 'pos', 'mobile_money'], true)) {
                        $paymentMethod = 'bank_transfer';
                    }

                    $reference = filled($paymentData['reference'] ?? null)
                        ? trim((string) $paymentData['reference'])
                        : null;

                    FinanceSetupService::ensurePostingReadyFor($paymentDate);

                    $voucher = PaymentVoucherService::create([
                        'type' => VoucherType::Receipt->value,
                        'voucher_date' => $paymentDate->toDateString(),
                        'party_type' => Customer::class,
                        'party_id' => $order->customer_id,
                        'party_name' => $order->customer?->customer_name,
                        'amount' => $amount,
                        'payment_method' => $paymentMethod,
                        'reference' => $reference,
                        'notes' => 'Payment for Order #'.$order->id,
                        'allocations' => [[
                            'invoice_id' => $invoice->id,
                            'amount' => $amount,
                        ]],
                    ], $actor);

                    PaymentVoucherService::post($voucher, $actor);
                }
            }

            $order->update([
                'status' => OrderStatus::Delivered,
                'assignment_status' => AssignmentStatus::Delivered,
                'delivered_at' => now(),
                'delivered_by' => $actor->id,
            ]);

            $order->deliveryNote?->update([
                'status' => 'delivered',
                'delivered_at' => now(),
            ]);

            return $order->fresh(['products', 'invoice', 'deliveryNote']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function resolveCustomer(array $data, User $actor): Customer
    {
        $customerId = filled($data['customer_id'] ?? null) ? (int) $data['customer_id'] : null;

        if ($customerId) {
            $customer = Customer::query()->find($customerId);

            if (! $customer) {
                throw ValidationException::withMessages([
                    'customer_id' => 'Select a valid customer.',
                ]);
            }

            return $customer;
        }

        $name = filled($data['new_customer_name'] ?? null) ? trim((string) $data['new_customer_name']) : null;

        if (! $name) {
            throw ValidationException::withMessages([
                'customer_id' => 'Select a customer or provide a new customer name.',
            ]);
        }

        $phone = CustomerResolver::normalisePhone($data['new_customer_phone'] ?? null);

        if ($phone !== null && ! preg_match('/^0\d{10}$/', $phone)) {
            throw ValidationException::withMessages([
                'new_customer_phone' => 'The phone number must be an 11-digit number starting with 0.',
            ]);
        }

        $stateId = filled($data['new_customer_state_id'] ?? null)
            ? (int) $data['new_customer_state_id']
            : null;

        $customer = CustomerResolver::resolveOrCreate(
            null,
            $name,
            $phone,
            $actor->id,
            $stateId,
        );

        if (! $customer) {
            throw ValidationException::withMessages([
                'new_customer_name' => 'Provide a valid new customer name.',
            ]);
        }

        return $customer;
    }

    /**
     * @param  array<int|string, mixed>  $items
     * @return array<int, array<string, mixed>>
     */
    private static function resolveLines(array $items, PriceTier $tier): array
    {
        $lines = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $productType = null;

            if (filled($item['product_type_id'] ?? null)) {
                $productType = ProductType::query()->find($item['product_type_id']);
            }

            if (! $productType && filled($item['product_name'] ?? null)) {
                $productType = ProductType::query()->where('name', $item['product_name'])->first();
            }

            if (! $productType || ! $productType->is_active) {
                throw ValidationException::withMessages([
                    'items' => 'Select a valid product for every order line.',
                ]);
            }

            $grammage = (int) ($item['grammage'] ?? 0);

            if ($grammage <= 0 || ! $productType->isGrammageVisibleTo(ProductTypeVisibility::Agents, $grammage)) {
                throw ValidationException::withMessages([
                    'items' => "{$productType->name} is not available at the selected weight.",
                ]);
            }

            $cartonQuantity = $productType->cartonQuantityFor($grammage) ?: 1;
            $cartons = max(0, (int) ($item['cartons'] ?? 0));
            $pieces = max(0, (int) ($item['pieces'] ?? 0));
            $quantity = ($cartons + $pieces) > 0
                ? ProductLinePricing::quantityFromCartons($cartons, $pieces, $cartonQuantity)
                : (int) ($item['quantity'] ?? 0);

            if ($quantity <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Every order line needs a quantity greater than zero.',
                ]);
            }

            $providedCartonPrice = filled($item['carton_price'] ?? null)
                ? (float) $item['carton_price']
                : null;

            if ($providedCartonPrice !== null && $providedCartonPrice < 0) {
                throw ValidationException::withMessages([
                    'items' => 'Carton prices cannot be negative.',
                ]);
            }

            $cartonPrice = $providedCartonPrice
                ?? PriceResolver::cartonPrice($productType, $grammage, null, $tier);

            $enteredUnitPrice = (float) ($item['price'] ?? 0);

            $unitPrice = ProductLinePricing::resolveUnitPrice(
                $enteredUnitPrice > 0 ? $enteredUnitPrice : null,
                $providedCartonPrice !== null && $providedCartonPrice > 0 ? $providedCartonPrice : null,
                $cartonQuantity,
            ) ?? 0.0;

            if ($unitPrice <= 0) {
                $unitPrice = (float) (PriceResolver::unitPrice($productType, $grammage, null, $tier) ?? 0);
            }

            if ($unitPrice <= 0) {
                throw ValidationException::withMessages([
                    'items' => "Enter a valid unit price for {$productType->name}.",
                ]);
            }

            $promotionType = in_array($item['promotion_type'] ?? null, ['buy_2_get_1_free', 'buy_3_get_1_free'], true)
                ? (string) $item['promotion_type']
                : null;

            $freeQuantity = 0;

            if ($promotionType === 'buy_2_get_1_free') {
                $freeQuantity = (int) floor($quantity / 2);
            } elseif ($promotionType === 'buy_3_get_1_free') {
                $freeQuantity = (int) floor($quantity / 3);
            }

            $line = [
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => $grammage,
                'quantity' => $quantity,
                'cartons' => $cartons,
                'pieces' => $pieces,
                'carton_quantity' => $cartonQuantity,
                'price' => round($unitPrice, 2),
                'carton_price' => $cartonPrice !== null ? round($cartonPrice, 2) : null,
                'price_tier' => $tier->value,
                'promotion_type' => $promotionType,
                'free_quantity' => $freeQuantity,
            ];

            $line['line_total'] = ProductLinePricing::lineTotal($line, $productType);

            $lines[] = $line;
        }

        return $lines;
    }
}
