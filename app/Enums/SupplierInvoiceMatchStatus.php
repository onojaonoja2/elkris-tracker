<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SupplierInvoiceMatchStatus: string implements HasLabel
{
    case Unmatched = 'unmatched';
    case Matched = 'matched';
    case Exception = 'exception';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unmatched => 'Unmatched',
            self::Matched => 'Matched',
            self::Exception => 'Exception',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Unmatched => 'gray',
            self::Matched => 'success',
            self::Exception => 'danger',
        };
    }
}
