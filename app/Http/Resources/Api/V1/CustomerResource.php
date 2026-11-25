<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->customer_name,
            'phone' => $this->phone_number,
            'address' => $this->address,
            'city' => $this->city,
            'state' => $this->state,
            'lga' => $this->whenLoaded('lgaRelation', fn (): ?string => $this->lgaRelation?->name),
            'priority' => $this->priority?->value,
            'status' => $this->customer_status,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
