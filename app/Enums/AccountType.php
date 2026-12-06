<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AccountType: string implements HasLabel
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Income = 'income';
    case Expense = 'expense';

    public function getLabel(): string
    {
        return match ($this) {
            self::Asset => 'Asset',
            self::Liability => 'Liability',
            self::Equity => 'Equity',
            self::Income => 'Income',
            self::Expense => 'Expense',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Asset => 'info',
            self::Liability => 'warning',
            self::Equity => 'primary',
            self::Income => 'success',
            self::Expense => 'danger',
        };
    }

    public function normalBalance(): string
    {
        return in_array($this, [self::Asset, self::Expense], true) ? 'debit' : 'credit';
    }

    public function isDebitNormal(): bool
    {
        return $this->normalBalance() === 'debit';
    }

    public function isBalanceSheet(): bool
    {
        return in_array($this, [self::Asset, self::Liability, self::Equity], true);
    }

    public function isProfitAndLoss(): bool
    {
        return in_array($this, [self::Income, self::Expense], true);
    }
}
