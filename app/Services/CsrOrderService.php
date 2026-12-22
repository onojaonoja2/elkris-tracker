<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PriceTier;
use App\Enums\ProductTypeVisibility;
use App\Models\AgentStock;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\User;
use App\Support\ProductLinePricing;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CsrOrderService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $csr): Order
    {
        $customer = CustomerResolver::resolveForCreditSale(
            isset($data['customer_id']) ? (int) $data['customer_id'] : null,
            $data['customer_name'] ?? null,
            $data['customer_phone'] ?? null,
            $csr->id,
            isset($data['customer_state_id']) ? (int) $data['customer_state_id'] : null,
        );

        if (! $customer) {
            throw ValidationException::withMessages([
                'customer_name' => 'Select a customer or provide a customer name.',
            ]);
        }

        if (blank($data['payment_proof_path'] ?? null)) {
            throw ValidationException::withMessages([
                'payment_proof_path' => 'A payment proof is required to submit this order.',
            ]);
        }

        $items = $data['items'] ?? [];

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one product to this order.',
            ]);
        }

        $tier = PriceTier::resolve($data['price_tier'] ?? null);
        $lines = [];

        foreach ($items as $item) {
            $productType = ProductType::query()
                ->whereKey($item['product_type_id'] ?? null)
                ->where('is_active', true)
                ->first();

            if (! $productType) {
                throw ValidationException::withMessages([
                    'items' => 'Select a valid product for every order line.',
                ]);
            }

            $grammage = (int) ($item['grammage'] ?? 0);
            $cartons = max(0, (int) ($item['cartons'] ?? 0));
            $pieces = max(0, (int) ($item['pieces'] ?? 0));

            if (! $productType->isGrammageVisibleTo(ProductTypeVisibility::Agents, $grammage)) {
                throw ValidationException::withMessages([
                    'items' => "{$productType->name} is not available for CSR ordering at the selected weight.",
                ]);
            }

            $cartonQuantity = $productType->cartonQuantityFor($grammage) ?: 1;
            $quantity = ProductLinePricing::quantityFromCartons($cartons, $pieces, $cartonQuantity);
            $unitPrice = PriceResolver::unitPrice($productType, $grammage, null, $tier) ?? (float) ($item['price'] ?? 0);

            if ($quantity <= 0 || $unitPrice <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Every order line needs a quantity and a valid price.',
                ]);
            }

            $lines[] = [
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => $grammage,
                'quantity' => $quantity,
                'cartons' => $cartons,
                'pieces' => $pieces,
                'carton_quantity' => $cartonQuantity,
                'price' => $unitPrice,
                'carton_price' => PriceResolver::cartonPrice($productType, $grammage, null, $tier),
                'price_tier' => $tier->value,
            ];
        }

        $stockSource = $data['stock_source'] ?? 'held';
        $warehouseId = $stockSource === 'warehouse' ? (int) ($data['warehouse_id'] ?? 0) : null;

        if ($stockSource === 'warehouse') {
            if ($warehouseId <= 0) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Select the warehouse that will fulfil this order.',
                ]);
            }

            StockTransferService::assertWarehouseStockAvailable($warehouseId, $lines);
        } else {
            foreach ($lines as $line) {
                $available = AgentStock::query()
                    ->where('user_id', $csr->id)
                    ->where('product_type_id', $line['product_type_id'])
                    ->where('grammage', $line['grammage'])
                    ->sum('quantity');

                if ($available < $line['quantity']) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient stock at hand for {$line['product_name']}. Available: {$available}.",
                    ]);
                }
            }
        }

        return DB::transaction(function () use ($data, $csr, $customer, $lines, $stockSource, $warehouseId): Order {
            $order = Order::create([
                'customer_id' => $customer->id,
                'user_id' => $csr->id,
                'assigned_to' => $csr->id,
                'assigned_by' => $csr->id,
                'assigned_at' => now(),
                'assignment_status' => AssignmentStatus::Accepted,
                'status' => OrderStatus::Pending,
                'stock_source' => $stockSource,
                'warehouse_id' => $warehouseId,
                'total_price' => ProductLinePricing::total($lines),
                'requires_payment_verification' => true,
                'payment_proof_path' => $data['payment_proof_path'],
                'payment_proof_uploaded_by' => $csr->id,
                'payment_proof_uploaded_at' => now(),
                'preferred_payment_option' => $data['preferred_payment_option'] ?? null,
                'delivery_details' => $data['delivery_details'] ?? null,
                'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
            ]);

            foreach ($lines as $line) {
                $order->products()->create($line);
            }

            NotificationService::notifyRoles(
                ['admin', 'accountant', 'general_accountant', 'auditor', 'manager'],
                'csr_order_payment_verification',
                'CSR order awaiting payment verification',
                "Order #{$order->id} for {$customer->customer_name} is awaiting payment verification.",
                $order->id,
                'order',
            );

            return $order;
        });
    }
}
