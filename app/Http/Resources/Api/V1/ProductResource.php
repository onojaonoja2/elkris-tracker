<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Product;
use App\Support\ProductLinePricing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_type_id' => $this->product_type_id,
            'product_name' => $this->product_name,
            'grammage' => (int) $this->grammage,
            'quantity' => (int) $this->quantity,
            'cartons' => (int) $this->cartons,
            'pieces' => (int) $this->pieces,
            'carton_quantity' => (int) $this->carton_quantity,
            'unit_price' => (float) $this->price,
            'carton_price' => $this->carton_price !== null ? (float) $this->carton_price : null,
            'price_tier' => $this->price_tier ?? 'retail',
            'line_total' => $this->lineTotal(),
            'free_quantity' => (int) $this->free_quantity,
        ];
    }

    private function lineTotal(): float
    {
        return ProductLinePricing::lineTotal([
            'quantity' => (int) $this->quantity,
            'cartons' => (int) $this->cartons,
            'pieces' => (int) $this->pieces,
            'carton_quantity' => (int) $this->carton_quantity,
            'price' => (float) $this->price,
            'carton_price' => $this->carton_price !== null ? (float) $this->carton_price : null,
            'price_tier' => $this->price_tier ?? 'retail',
        ]);
    }
}
