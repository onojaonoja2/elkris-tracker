<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DeliveryStopStatus: string implements HasLabel
{
    case Pending = 'pending';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Returned = 'returned';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Delivered => 'Delivered',
            self::Failed => 'Failed',
            self::Returned => 'Returned',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Delivered => 'success',
            self::Failed => 'danger',
            self::Returned => 'info',
        };
    }
}
