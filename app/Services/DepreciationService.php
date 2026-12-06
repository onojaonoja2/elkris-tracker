<?php

namespace App\Services;

use App\Enums\FixedAssetStatus;
use App\Models\AssetDepreciation;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DepreciationService
{
    /**
     * @return array{assets: int, total: float, journal_entry_id: int|null}
     */
    public static function run(CarbonInterface|string $periodStart, CarbonInterface|string $periodEnd, User $actor): array
    {
        $periodStart = Carbon::parse($periodStart)->startOfDay();
        $periodEnd = Carbon::parse($periodEnd)->endOfDay();

        if ($periodStart->greaterThan($periodEnd)) {
            throw ValidationException::withMessages([
                'period_end' => 'The depreciation period end must be after the start.',
            ]);
        }

        return DB::transaction(function () use ($periodStart, $periodEnd, $actor): array {
            $assets = FixedAsset::query()
                ->active()
                ->whereDate('acquisition_date', '<=', $periodEnd->toDateString())
                ->get();

            $count = 0;
            $total = 0.0;
            $ids = [];

            foreach ($assets as $asset) {
                if (AssetDepreciation::query()
                    ->where('fixed_asset_id', $asset->id)
                    ->whereDate('period_start', $periodStart->toDateString())
                    ->exists()) {
                    continue;
                }

                $amount = $asset->monthlyDepreciation();

                if ($amount <= 0) {
                    continue;
                }

                $accumulated = round((float) $asset->accumulated_depreciation + $amount, 2);
                $fullyDepreciated = $accumulated >= round((float) $asset->cost - (float) $asset->residual_value, 2);
                $maxAccumulated = round((float) $asset->cost - (float) $asset->residual_value, 2);
                $accumulated = min($accumulated, $maxAccumulated);
                $amount = round($accumulated - (float) $asset->accumulated_depreciation, 2);

                if ($amount <= 0) {
                    continue;
                }

                $depreciation = AssetDepreciation::create([
                    'fixed_asset_id' => $asset->id,
                    'period_start' => $periodStart->toDateString(),
                    'period_end' => $periodEnd->toDateString(),
                    'amount' => $amount,
                    'accumulated_after' => $accumulated,
                    'created_by' => $actor->id,
                ]);

                $asset->update([
                    'accumulated_depreciation' => $accumulated,
                    'status' => $fullyDepreciated ? FixedAssetStatus::FullyDepreciated : FixedAssetStatus::Active,
                ]);

                $ids[] = $depreciation->id;
                $total += $amount;
                $count++;
            }

            $entryId = null;

            if ($count > 0 && AccountingService::configured()) {
                $entry = self::postDepreciation($total, $periodEnd, $actor, $ids);

                if ($entry) {
                    $entryId = $entry->id;
                    AssetDepreciation::query()->whereIn('id', $ids)->update([
                        'journal_entry_id' => $entryId,
                        'posted_at' => now(),
                    ]);
                }
            }

            return [
                'assets' => $count,
                'total' => round($total, 2),
                'journal_entry_id' => $entryId,
            ];
        });
    }

    public static function dispose(FixedAsset $asset, float $proceeds, CarbonInterface|string $date, User $actor): FixedAsset
    {
        $asset->refresh();

        if ($asset->status === FixedAssetStatus::Disposed) {
            throw ValidationException::withMessages([
                'status' => 'This asset has already been disposed.',
            ]);
        }

        $proceeds = max(0, round($proceeds, 2));
        $netBookValue = $asset->netBookValue();
        $gainLoss = round($proceeds - $netBookValue, 2);

        return DB::transaction(function () use ($asset, $proceeds, $date, $actor, $gainLoss): FixedAsset {
            if (AccountingService::configured()) {
                $fixedAssets = AccountingService::accountFor('fixed_assets');
                $accumulated = AccountingService::accountFor('accumulated_depreciation');
                $bank = AccountingService::accountFor('bank');
                $gain = AccountingService::accountFor('gain_on_disposal');
                $loss = AccountingService::accountFor('loss_on_disposal');

                if (! $fixedAssets || ! $accumulated || ! $bank || (! $gain && $gainLoss >= 0) || (! $loss && $gainLoss < 0)) {
                    throw ValidationException::withMessages([
                        'status' => 'The fixed-asset disposal accounts are not configured.',
                    ]);
                }

                $lines = [
                    ['account_id' => $accumulated->id, 'description' => 'Accumulated depreciation removed', 'debit' => (float) $asset->accumulated_depreciation, 'credit' => 0],
                    ['account_id' => $bank->id, 'description' => 'Disposal proceeds', 'debit' => $proceeds, 'credit' => 0],
                    ['account_id' => $fixedAssets->id, 'description' => 'Asset cost removed', 'debit' => 0, 'credit' => (float) $asset->cost],
                ];

                if ($gainLoss > 0) {
                    $lines[] = ['account_id' => $gain->id, 'description' => 'Gain on disposal', 'debit' => 0, 'credit' => $gainLoss];
                } elseif ($gainLoss < 0) {
                    $lines[] = ['account_id' => $loss->id, 'description' => 'Loss on disposal', 'debit' => abs($gainLoss), 'credit' => 0];
                }

                $entry = AccountingService::createEntry([
                    'entry_date' => Carbon::parse($date),
                    'description' => "Disposal of fixed asset {$asset->code}",
                    'source_type' => FixedAsset::class,
                    'source_id' => $asset->id,
                    'lines' => $lines,
                ], $actor);

                $asset->update(['disposal_journal_entry_id' => $entry->id]);
            }

            $asset->update([
                'status' => FixedAssetStatus::Disposed,
                'disposal_date' => Carbon::parse($date)->toDateString(),
                'disposal_proceeds' => $proceeds,
                'disposal_gain_loss' => $gainLoss,
            ]);

            return $asset->fresh();
        });
    }

    /**
     * @param  array<int, int>  $ids
     */
    private static function postDepreciation(float $total, CarbonInterface|string $date, User $actor, array $ids): ?JournalEntry
    {
        if ($total <= 0) {
            return null;
        }

        $expense = AccountingService::accountFor('depreciation_expense');
        $accumulated = AccountingService::accountFor('accumulated_depreciation');

        if (! $expense || ! $accumulated) {
            return null;
        }

        return AccountingService::createEntry([
            'entry_date' => Carbon::parse($date),
            'description' => 'Depreciation run',
            'source_type' => AssetDepreciation::class,
            'source_id' => $ids[0] ?? null,
            'lines' => [
                ['account_id' => $expense->id, 'description' => 'Depreciation charge', 'debit' => round($total, 2), 'credit' => 0],
                ['account_id' => $accumulated->id, 'description' => 'Accumulated depreciation', 'debit' => 0, 'credit' => round($total, 2)],
            ],
        ], $actor);
    }
}
