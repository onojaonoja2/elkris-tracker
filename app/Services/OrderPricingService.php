<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\ProductLinePricing;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderPricingService
{
    public static function recalculate(Order $order): void
    {
        $order->load('products');

        $total = ProductLinePricing::total(
            $order->products->map(fn (Product $product): array => self::lineArray($product))->all()
        );

        $total = round($total, 2);

        if ((float) $order->total_price !== $total) {
            $order->update(['total_price' => $total]);
        }
    }

    /**
     * @param  array<int|string, float|int|string|null>  $prices
     */
    public static function setCartonPrices(Order $order, array $prices, ?User $user = null): void
    {
        $user ??= auth()->user();

        if (! $user?->canSetTransactionCartonPrice()) {
            throw ValidationException::withMessages([
                'carton_price' => 'You are not authorised to change carton prices on transactions.',
            ]);
        }

        if (in_array($order->status, [OrderStatus::Delivered, OrderStatus::Cancelled], true)) {
            throw ValidationException::withMessages([
                'status' => 'Carton prices cannot be changed after the order is delivered or cancelled.',
            ]);
        }

        DB::transaction(function () use ($order, $prices): void {
            $order->load('products');

            foreach ($order->products as $product) {
                if (! array_key_exists($product->getKey(), $prices)) {
                    continue;
                }

                $value = $prices[$product->getKey()];

                if ($value !== null && $value !== '' && (float) $value < 0) {
                    throw ValidationException::withMessages([
                        'carton_price' => 'Carton prices cannot be negative.',
                    ]);
                }

                $product->update([
                    'carton_price' => ($value === null || $value === '') ? null : (float) $value,
                ]);
            }

            self::recalculate($order);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public static function lineArray(Product $product): array
    {
        return [
            'product_name' => $product->product_name,
            'grammage' => (int) $product->grammage,
            'quantity' => (int) $product->quantity,
            'cartons' => $product->cartons,
            'pieces' => $product->pieces,
            'carton_quantity' => $product->carton_quantity,
            'price' => (float) $product->price,
            'carton_price' => $product->carton_price !== null ? (float) $product->carton_price : null,
            'price_tier' => $product->price_tier ?? 'retail',
        ];
    }
}
