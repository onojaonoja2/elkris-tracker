<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SupervisorScope: string implements HasLabel
{
    case National = 'national';
    case State = 'state';

    public function getLabel(): string
    {
        return match ($this) {
            self::National => 'National',
            self::State => 'State',
        };
    }
}
