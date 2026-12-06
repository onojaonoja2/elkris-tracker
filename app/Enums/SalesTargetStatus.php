<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SalesTargetStatus: string implements HasLabel
{
    case Active = 'active';
    case PendingApproval = 'pending_approval';
    case Rejected = 'rejected';
    case Superseded = 'superseded';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::PendingApproval => 'Pending Approval',
            self::Rejected => 'Rejected',
            self::Superseded => 'Superseded',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::PendingApproval => 'warning',
            self::Rejected => 'danger',
            self::Superseded => 'gray',
        };
    }
}
