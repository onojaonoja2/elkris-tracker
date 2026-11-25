<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => 'ORD-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT),
            'status' => $this->status?->value,
            'status_label' => $this->status?->getLabel(),
            'assignment_status' => $this->assignment_status?->value,
            'total_price' => (float) $this->total_price,
            'stock_source' => $this->stock_source,
            'warehouse' => $this->whenLoaded('warehouse', fn (): ?array => $this->warehouse ? [
                'id' => $this->warehouse->id,
                'name' => $this->warehouse->name,
            ] : null),
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'items' => ProductResource::collection($this->whenLoaded('products')),
            'payment' => [
                'proof_uploaded' => $this->hasPaymentProof(),
                'proof_uploaded_at' => $this->payment_proof_uploaded_at?->toIso8601String(),
                'requires_verification' => $this->requiresPaymentVerification(),
                'verified_at' => $this->payment_verified_at?->toIso8601String(),
                'rejection_reason' => $this->payment_rejection_reason,
                'cleared_for_delivery' => $this->isPaymentClearedForDelivery(),
                'preferred_option' => $this->preferred_payment_option,
            ],
            'assigned_to' => $this->whenLoaded('assignedTo', fn (): ?array => $this->assignedTo ? [
                'id' => $this->assignedTo->id,
                'name' => $this->assignedTo->name,
            ] : null),
            'expected_delivery_date' => $this->expected_delivery_date?->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
