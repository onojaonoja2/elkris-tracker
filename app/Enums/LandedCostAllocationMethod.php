<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum LandedCostAllocationMethod: string implements HasLabel
{
    case Value = 'value';
    case Quantity = 'quantity';
    case Weight = 'weight';

    public function getLabel(): string
    {
        return match ($this) {
            self::Value => 'By Value',
            self::Quantity => 'By Quantity',
            self::Weight => 'By Weight',
        };
    }
}
