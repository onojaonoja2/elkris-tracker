<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ProductTypeVisibility: string implements HasLabel
{
    case All = 'all';
    case Agents = 'agents';
    case Warehouses = 'warehouses';

    public function getLabel(): string
    {
        return match ($this) {
            self::All => 'System Wide',
            self::Agents => 'Agents Only',
            self::Warehouses => 'Warehouses Only',
        };
    }

    public function color(): ?string
    {
        return match ($this) {
            self::All => 'success',
            self::Agents => 'info',
            self::Warehouses => 'warning',
        };
    }

    public function isVisibleToAgents(): bool
    {
        return $this === self::All || $this === self::Agents;
    }

    public function isVisibleToWarehouses(): bool
    {
        return $this === self::All || $this === self::Warehouses;
    }
}
