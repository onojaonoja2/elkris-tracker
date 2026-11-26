<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum VoucherType: string implements HasLabel
{
    case Receipt = 'receipt';
    case Payment = 'payment';

    public function getLabel(): string
    {
        return match ($this) {
            self::Receipt => 'Receipt Voucher',
            self::Payment => 'Payment Voucher',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Receipt => 'Receipt',
            self::Payment => 'Payment',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Receipt => 'success',
            self::Payment => 'warning',
        };
    }
}
