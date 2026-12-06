<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PurchaseOrderStatus: string implements HasLabel
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Sent = 'sent';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Closed = 'closed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::PendingApproval => 'Pending Approval',
            self::Approved => 'Approved',
            self::Sent => 'Sent to Supplier',
            self::PartiallyReceived => 'Partially Received',
            self::Received => 'Received',
            self::Rejected => 'Rejected',
            self::Cancelled => 'Cancelled',
            self::Closed => 'Closed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::PendingApproval => 'warning',
            self::Approved => 'info',
            self::Sent => 'primary',
            self::PartiallyReceived => 'warning',
            self::Received => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'danger',
            self::Closed => 'gray',
        };
    }

    public function canReceive(): bool
    {
        return in_array($this, [self::Approved, self::Sent, self::PartiallyReceived], true);
    }
}
