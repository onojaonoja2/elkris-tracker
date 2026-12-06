<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PayrollRunStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Calculated = 'calculated';
    case Approved = 'approved';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Calculated => 'Calculated',
            self::Approved => 'Approved',
            self::Paid => 'Paid',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Calculated => 'info',
            self::Approved => 'success',
            self::Paid => 'success',
            self::Cancelled => 'danger',
        };
    }
}
