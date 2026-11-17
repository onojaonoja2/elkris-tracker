<?php

namespace App\Rules;

use App\Enums\ProductTypeVisibility;
use App\Models\ProductType;
use App\Support\ProductTypeOptions;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ProductGrammageVisibleToAgents implements ValidationRule
{
    public function __construct(
        protected ProductType|int|string|null $product,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $productType = ProductTypeOptions::resolveProductType($this->product);

        if (! $productType) {
            $fail('The selected product is invalid.');

            return;
        }

        if (! $productType->is_active || ! $productType->isGrammageVisibleTo(ProductTypeVisibility::Agents, (int) $value)) {
            $fail('The selected product weight is not available to agents.');
        }
    }
}
