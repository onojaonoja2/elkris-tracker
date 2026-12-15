<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PriceTier: string implements HasLabel
{
    case Retail = 'retail';
    case Wholesale = 'wholesale';
    case Staff = 'staff';

    public function getLabel(): string
    {
        return match ($this) {
            self::Retail => 'Retail',
            self::Wholesale => 'Wholesale',
            self::Staff => 'Staff',
        };
    }

    public function pieceColumn(): string
    {
        return match ($this) {
            self::Retail => 'unit_price',
            self::Wholesale => 'wholesale_piece_price',
            self::Staff => 'staff_piece_price',
        };
    }

    public function cartonColumn(): string
    {
        return match ($this) {
            self::Retail => 'carton_price',
            self::Wholesale => 'wholesale_carton_price',
            self::Staff => 'staff_carton_price',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $tier): array => [$tier->value => $tier->getLabel()])
            ->all();
    }

    public static function resolve(mixed $value): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_string($value) && $value !== '') {
            return self::tryFrom($value) ?? self::Retail;
        }

        return self::Retail;
    }
}
