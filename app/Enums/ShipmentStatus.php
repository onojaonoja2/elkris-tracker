<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ShipmentStatus: string implements HasLabel
{
    case Planned = 'planned';
    case Booked = 'booked';
    case InTransit = 'in_transit';
    case AtPort = 'at_port';
    case CustomsClearance = 'customs_clearance';
    case Cleared = 'cleared';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planned => 'Planned',
            self::Booked => 'Booked',
            self::InTransit => 'In Transit',
            self::AtPort => 'At Port',
            self::CustomsClearance => 'Customs Clearance',
            self::Cleared => 'Cleared',
            self::Received => 'Received',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Planned => 'gray',
            self::Booked => 'info',
            self::InTransit => 'primary',
            self::AtPort => 'warning',
            self::CustomsClearance => 'warning',
            self::Cleared => 'success',
            self::Received => 'success',
            self::Cancelled => 'danger',
        };
    }
}
