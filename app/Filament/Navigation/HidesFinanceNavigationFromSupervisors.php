<?php

namespace App\Filament\Navigation;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Keeps finance resources reachable for supervisors without adding them to
 * the supervisor's sidebar.
 */
trait HidesFinanceNavigationFromSupervisors
{
    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        if ($user instanceof User && $user->hasRole(UserRole::Supervisor->value)) {
            return false;
        }

        return parent::shouldRegisterNavigation();
    }
}
