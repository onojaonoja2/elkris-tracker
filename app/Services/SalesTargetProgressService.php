<?php

namespace App\Services;

use App\Models\SalesRecord;
use App\Models\SalesTarget;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SalesTargetProgressService
{
    /**
     * Current calendar periods used for progress comparisons.
     *
     * @return array{daily: array{0: Carbon, 1: Carbon}, weekly: array{0: Carbon, 1: Carbon}, monthly: array{0: Carbon, 1: Carbon}}
     */
    public static function periods(): array
    {
        $now = now();

        return [
            'daily' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'weekly' => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()],
            'monthly' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        ];
    }

    /**
     * @param  array<int, int>  $ids
     * @return array{daily: array<int, float>, weekly: array<int, float>, monthly: array<int, float>}
     */
    public static function actualsByDimension(string $dimension, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return ['daily' => [], 'weekly' => [], 'monthly' => []];
        }

        $actuals = [];

        foreach (self::periods() as $period => [$from, $to]) {
            $actuals[$period] = SalesRecord::query()
                ->whereIn($dimension, $ids)
                ->where('status', '!=', 'rejected')
                ->whereBetween('created_at', [$from, $to])
                ->groupBy($dimension)
                ->selectRaw("{$dimension} as entity_id, COALESCE(SUM(total_value), 0) as actual")
                ->pluck('actual', 'entity_id')
                ->map(fn ($value): float => (float) $value)
                ->all();
        }

        return $actuals;
    }

    /**
     * @return array{daily: float, weekly: float, monthly: float}
     */
    public static function nationalActuals(): array
    {
        $actuals = [];

        foreach (self::periods() as $period => [$from, $to]) {
            $actuals[$period] = (float) SalesRecord::query()
                ->where('status', '!=', 'rejected')
                ->whereBetween('created_at', [$from, $to])
                ->sum('total_value');
        }

        return $actuals;
    }

    /**
     * @param  array{daily?: float, weekly?: float, monthly?: float}  $actuals
     * @return array{daily: object, weekly: object, monthly: object}
     */
    public static function progress(?SalesTarget $target, array $actuals = []): array
    {
        $progress = [];

        foreach (self::periods() as $period => [$from, $to]) {
            $targetValue = self::proratedTarget($target, $from, $to);
            $actual = (float) ($actuals[$period] ?? 0);

            $progress[$period] = (object) [
                'target' => $targetValue,
                'actual' => $actual,
                'percentage' => $targetValue !== null && $targetValue > 0
                    ? round($actual / $targetValue * 100, 1)
                    : null,
            ];
        }

        return $progress;
    }

    public static function proratedTarget(?SalesTarget $target, Carbon $from, Carbon $to): ?float
    {
        if (! $target) {
            return null;
        }

        $targetStart = $target->period_start->copy()->startOfDay();
        $targetEnd = $target->period_end->copy()->endOfDay();
        $start = $from->copy()->startOfDay()->max($targetStart);
        $end = $to->copy()->endOfDay()->min($targetEnd);

        if ($end->lt($start)) {
            return 0.0;
        }

        $targetDays = $targetStart->startOfDay()->diffInDays($targetEnd->startOfDay()) + 1;
        $overlapDays = $start->startOfDay()->diffInDays($end->startOfDay()) + 1;

        if ($targetDays <= 0) {
            return 0.0;
        }

        return round((float) $target->target_amount / $targetDays * $overlapDays, 2);
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, SalesTarget>
     */
    public static function currentMonthTargets(string $scope, string $column, array $ids): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return collect();
        }

        return SalesTarget::query()
            ->active()
            ->where('scope_type', $scope)
            ->whereIn($column, $ids)
            ->forPeriod(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString())
            ->orderByDesc('id')
            ->get()
            ->unique($column)
            ->keyBy($column);
    }
}
