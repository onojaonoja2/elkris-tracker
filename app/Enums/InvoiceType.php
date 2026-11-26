<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum InvoiceType: string implements HasLabel
{
    case Sales = 'sales';
    case Purchase = 'purchase';

    public function getLabel(): string
    {
        return match ($this) {
            self::Sales => 'Sales Invoice',
            self::Purchase => 'Purchase Invoice',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Sales => 'Sales',
            self::Purchase => 'Purchase',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Sales => 'success',
            self::Purchase => 'warning',
        };
    }
}
