<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum StatutoryRemittanceType: string implements HasLabel
{
    case Paye = 'paye';
    case Pension = 'pension';
    case Nhf = 'nhf';
    case Nsitf = 'nsitf';
    case Itf = 'itf';
    case Wht = 'wht';
    case NetPay = 'net_pay';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Paye => 'PAYE',
            self::Pension => 'Pension',
            self::Nhf => 'NHF',
            self::Nsitf => 'NSITF',
            self::Itf => 'ITF',
            self::Wht => 'Withholding Tax',
            self::NetPay => 'Net Pay',
            self::Other => 'Other Deductions',
        };
    }

    public function accountKey(): string
    {
        return match ($this) {
            self::Paye => 'paye_payable',
            self::Pension => 'pension_payable',
            self::Nhf => 'nhf_payable',
            self::Nsitf => 'nsitf_payable',
            self::Itf => 'itf_payable',
            self::Wht => 'wht_payable',
            self::NetPay => 'net_pay_payable',
            self::Other => 'other_payroll_deductions',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Paye => 'danger',
            self::Pension => 'info',
            self::Nhf => 'warning',
            self::Nsitf => 'warning',
            self::Itf => 'warning',
            self::Wht => 'danger',
            self::NetPay => 'success',
            self::Other => 'gray',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function optionsWithoutNetPay(): array
    {
        return collect(self::cases())
            ->reject(fn (self $type): bool => in_array($type, [self::NetPay, self::Other], true))
            ->mapWithKeys(fn (self $type): array => [$type->value => $type->getLabel()])
            ->all();
    }
}
