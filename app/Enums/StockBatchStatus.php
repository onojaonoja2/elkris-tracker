<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum StockBatchStatus: string implements HasLabel
{
    case Available = 'available';
    case Quarantine = 'quarantine';
    case Rejected = 'rejected';
    case Consumed = 'consumed';
    case Expired = 'expired';

    public function getLabel(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::Quarantine => 'Quarantine',
            self::Rejected => 'Rejected',
            self::Consumed => 'Consumed',
            self::Expired => 'Expired',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Quarantine => 'warning',
            self::Rejected => 'danger',
            self::Consumed => 'gray',
            self::Expired => 'danger',
        };
    }
}
