<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\SalesRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SalesComplianceService
{
    /**
     * @param  array<int, int>  $csrIds
     * @return array{weeks: int, expected: int, reported: int, reported_csrs: int, percentage: float, by_csr: array<int, int>}
     */
    public static function weekly(array $csrIds, Carbon $from, Carbon $to): array
    {
        $weeks = self::weeksInPeriod($from, $to);
        $activeIds = User::query()
            ->whereIn('id', $csrIds)
            ->where('role', UserRole::CommunitySalesRepresentative->value)
            ->active()
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $expected = count($activeIds) * $weeks;

        if ($activeIds === [] || $weeks === 0) {
            return [
                'weeks' => $weeks,
                'expected' => 0,
                'reported' => 0,
                'reported_csrs' => 0,
                'percentage' => 0.0,
                'by_csr' => [],
            ];
        }

        $records = SalesRecord::query()
            ->whereIn('agent_id', $activeIds)
            ->whereBetween('created_at', [$from, $to])
            ->where('status', '!=', 'rejected')
            ->get(['agent_id', 'created_at']);

        $pairs = $records
            ->map(fn (SalesRecord $record): string => $record->agent_id.'|'.$record->created_at->copy()->startOfWeek()->toDateString())
            ->unique();

        $byCsr = $records
            ->groupBy('agent_id')
            ->map(fn (Collection $rows): int => $rows
                ->map(fn (SalesRecord $record): string => $record->created_at->copy()->startOfWeek()->toDateString())
                ->unique()
                ->count())
            ->all();

        $reported = $pairs->count();

        return [
            'weeks' => $weeks,
            'expected' => $expected,
            'reported' => $reported,
            'reported_csrs' => count($byCsr),
            'percentage' => $expected > 0 ? round($reported / $expected * 100, 1) : 0.0,
            'by_csr' => $byCsr,
        ];
    }

    public static function weeksInPeriod(Carbon $from, Carbon $to): int
    {
        if ($to->lt($from)) {
            return 0;
        }

        $weeks = 0;
        $cursor = $from->copy()->startOfWeek();
        $end = $to->copy()->endOfWeek();

        while ($cursor->lte($end) && $weeks < 104) {
            $weeks++;
            $cursor->addWeek();
        }

        return $weeks;
    }
}
