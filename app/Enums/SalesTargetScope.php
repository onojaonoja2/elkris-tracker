<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SalesTargetScope: string implements HasLabel
{
    case National = 'national';
    case Region = 'region';
    case State = 'state';
    case RegionalManager = 'regional_manager';
    case Asm = 'asm';
    case Csr = 'csr';
    case Merchandiser = 'merchandiser';

    public function getLabel(): string
    {
        return match ($this) {
            self::National => 'National',
            self::Region => 'Region',
            self::State => 'State',
            self::RegionalManager => 'Regional Manager',
            self::Asm => 'Area Sales Manager',
            self::Csr => 'CSR',
            self::Merchandiser => 'Merchandiser',
        };
    }
}
