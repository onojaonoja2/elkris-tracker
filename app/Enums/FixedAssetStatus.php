<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum FixedAssetStatus: string implements HasLabel
{
    case Active = 'active';
    case FullyDepreciated = 'fully_depreciated';
    case Disposed = 'disposed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::FullyDepreciated => 'Fully Depreciated',
            self::Disposed => 'Disposed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::FullyDepreciated => 'warning',
            self::Disposed => 'danger',
        };
    }
}
