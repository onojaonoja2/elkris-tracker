<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DebtorAgeingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'as_of' => $this->resource['as_of']->toDateString(),
            'rows' => collect($this->resource['rows'])
                ->map(fn (array $row): array => [
                    'customer' => new CustomerResource($row['customer']),
                    'current' => $row['current'],
                    'days_0_30' => $row['days_0_30'],
                    'days_31_60' => $row['days_31_60'],
                    'days_61_90' => $row['days_61_90'],
                    'days_90_plus' => $row['days_90_plus'],
                    'total' => $row['total'],
                    'open_items' => $row['count'],
                ])
                ->values()
                ->all(),
            'totals' => $this->resource['totals'],
            'generated_at' => $this->resource['generated_at']->toIso8601String(),
        ];
    }
}
