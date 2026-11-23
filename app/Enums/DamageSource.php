<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DamageSource: string implements HasLabel
{
    case AgentReturn = 'agent_return';
    case WarehouseDamage = 'warehouse_damage';

    public function getLabel(): string
    {
        return match ($this) {
            self::AgentReturn => 'Agent Return',
            self::WarehouseDamage => 'Warehouse Damage',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::AgentReturn => 'warning',
            self::WarehouseDamage => 'danger',
        };
    }
}
