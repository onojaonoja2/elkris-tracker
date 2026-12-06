<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DeliveryRunStatus: string implements HasLabel
{
    case Planned = 'planned';
    case Dispatched = 'dispatched';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planned => 'Planned',
            self::Dispatched => 'Dispatched',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Planned => 'gray',
            self::Dispatched => 'warning',
            self::Completed => 'success',
            self::Cancelled => 'danger',
        };
    }
}
