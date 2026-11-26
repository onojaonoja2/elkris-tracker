<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CashFlowCategory: string implements HasLabel
{
    case Operating = 'operating';
    case Investing = 'investing';
    case Financing = 'financing';

    public function getLabel(): string
    {
        return match ($this) {
            self::Operating => 'Operating Activities',
            self::Investing => 'Investing Activities',
            self::Financing => 'Financing Activities',
        };
    }
}
