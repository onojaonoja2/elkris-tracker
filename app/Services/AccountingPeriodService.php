<?php

namespace App\Services;

use App\Enums\AccountingPeriodStatus;
use App\Models\AccountingPeriod;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class AccountingPeriodService
{
    public static function close(AccountingPeriod $period, User $actor): void
    {
        if (! $actor->hasAnyRole(['admin', 'manager', 'general_manager'])) {
            throw ValidationException::withMessages([
                'status' => 'Only management can close an accounting period.',
            ]);
        }

        if (! $period->isOpen()) {
            throw ValidationException::withMessages([
                'status' => 'This accounting period is already closed.',
            ]);
        }

        $period->update([
            'status' => AccountingPeriodStatus::Closed,
            'closed_at' => now(),
            'closed_by' => $actor->id,
        ]);
    }

    public static function reopen(AccountingPeriod $period, User $actor): void
    {
        if (! $actor->hasAnyRole(['admin', 'manager', 'general_manager'])) {
            throw ValidationException::withMessages([
                'status' => 'Only management can reopen an accounting period.',
            ]);
        }

        if ($period->isOpen()) {
            throw ValidationException::withMessages([
                'status' => 'This accounting period is already open.',
            ]);
        }

        $period->update([
            'status' => AccountingPeriodStatus::Open,
            'closed_at' => null,
            'closed_by' => null,
        ]);
    }
}
