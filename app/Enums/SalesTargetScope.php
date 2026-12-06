<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SalesTargetScope: string implements HasLabel
{
    case National = 'national';
    case Region = 'region';
    case State = 'state';
    case Asm = 'asm';
    case Csr = 'csr';

    public function getLabel(): string
    {
        return match ($this) {
            self::National => 'National',
            self::Region => 'Region',
            self::State => 'State',
            self::Asm => 'Area Sales Manager',
            self::Csr => 'CSR',
        };
    }
}
