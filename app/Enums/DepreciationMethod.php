<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DepreciationMethod: string implements HasLabel
{
    case StraightLine = 'straight_line';
    case ReducingBalance = 'reducing_balance';

    public function getLabel(): string
    {
        return match ($this) {
            self::StraightLine => 'Straight Line',
            self::ReducingBalance => 'Reducing Balance',
        };
    }
}
