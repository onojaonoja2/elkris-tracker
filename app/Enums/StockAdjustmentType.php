<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum StockAdjustmentType: string implements HasLabel
{
    case Increase = 'increase';
    case Decrease = 'decrease';

    public function getLabel(): string
    {
        return match ($this) {
            self::Increase => 'Increase',
            self::Decrease => 'Decrease',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Increase => 'success',
            self::Decrease => 'danger',
        };
    }
}
