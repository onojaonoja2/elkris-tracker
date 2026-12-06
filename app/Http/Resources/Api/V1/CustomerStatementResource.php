<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerStatementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'customer' => new CustomerResource($this->resource['customer']),
            'period' => [
                'from' => $this->resource['from']->toDateString(),
                'to' => $this->resource['to']->toDateString(),
            ],
            'opening_balance' => $this->resource['opening_balance'],
            'lines' => collect($this->resource['lines'])
                ->map(fn (array $line): array => [
                    'date' => $line['date']->toIso8601String(),
                    'type' => $line['type'],
                    'reference' => $line['reference'],
                    'description' => $line['description'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'balance' => $line['balance'],
                ])
                ->values()
                ->all(),
            'total_debits' => $this->resource['total_debits'],
            'total_credits' => $this->resource['total_credits'],
            'closing_balance' => $this->resource['closing_balance'],
            'ageing' => $this->resource['ageing'],
            'generated_at' => $this->resource['generated_at']->toIso8601String(),
        ];
    }
}
