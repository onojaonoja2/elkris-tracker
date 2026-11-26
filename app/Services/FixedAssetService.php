<?php

namespace App\Services;

use App\Enums\FixedAssetStatus;
use App\Models\Account;
use App\Models\FixedAsset;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class FixedAssetService
{
    public static function capitalize(
        FixedAsset $asset,
        Account $creditAccount,
        User $actor,
        CarbonInterface|string|null $date = null,
    ): FixedAsset {
        $asset->refresh();

        if ($asset->status === FixedAssetStatus::Disposed) {
            throw ValidationException::withMessages([
                'status' => 'A disposed asset cannot be capitalised.',
            ]);
        }

        if ($asset->acquisition_journal_entry_id) {
            throw ValidationException::withMessages([
                'status' => 'This asset acquisition has already been posted.',
            ]);
        }

        if (! $creditAccount->is_active) {
            throw ValidationException::withMessages([
                'credit_account_id' => 'Select an active funding account.',
            ]);
        }

        $fixedAssets = AccountingService::accountFor('fixed_assets');

        if (! $fixedAssets) {
            throw ValidationException::withMessages([
                'status' => 'The fixed-assets ledger account is not configured.',
            ]);
        }

        $cost = round((float) $asset->cost, 2);

        if ($cost <= 0) {
            throw ValidationException::withMessages([
                'cost' => 'The asset cost must be greater than zero.',
            ]);
        }

        $entry = AccountingService::createEntry([
            'entry_date' => Carbon::parse($date ?? $asset->acquisition_date),
            'description' => "Acquisition of fixed asset {$asset->code}",
            'source_type' => FixedAsset::class,
            'source_id' => $asset->id,
            'lines' => [
                ['account_id' => $fixedAssets->id, 'description' => $asset->name, 'debit' => $cost, 'credit' => 0],
                ['account_id' => $creditAccount->id, 'description' => $asset->name, 'debit' => 0, 'credit' => $cost],
            ],
        ], $actor);

        $asset->update(['acquisition_journal_entry_id' => $entry->id]);

        return $asset->fresh(['acquisitionJournalEntry']);
    }
}
