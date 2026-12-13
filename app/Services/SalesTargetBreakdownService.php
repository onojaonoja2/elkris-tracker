<?php

namespace App\Services;

use App\Models\SalesRecord;
use App\Models\SalesTarget;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SalesTargetBreakdownService
{
    /**
     * Build daily, weekly and monthly target vs actual buckets for the
     * selected dashboard period.
     *
     * @return array{daily: Collection<int, object>, weekly: Collection<int, object>, monthly: Collection<int, object>}
     */
    public static function breakdown(?SalesTarget $target, Carbon $from, Carbon $to, Builder $salesQuery): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        return [
            'daily' => self::buckets($target, $salesQuery, $from, $to, 'daily'),
            'weekly' => self::buckets($target, $salesQuery, $from, $to, 'weekly'),
            'monthly' => self::buckets($target, $salesQuery, $from, $to, 'monthly'),
        ];
    }

    /**
     * Today, this week and this month target vs actual figures.
     *
     * @return array{daily: object, weekly: object, monthly: object}
     */
    public static function summary(?SalesTarget $target, Builder $salesQuery): array
    {
        $now = now();
        $days = [
            'daily' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'weekly' => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()],
            'monthly' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        ];

        $summary = [];

        foreach ($days as $key => [$from, $to]) {
            $summary[$key] = self::buckets($target, $salesQuery, $from, $to, $key)->first();
        }

        return $summary;
    }

    /**
     * @return Collection<int, object>
     */
    private static function buckets(
        ?SalesTarget $target,
        Builder $salesQuery,
        Carbon $from,
        Carbon $to,
        string $granularity,
    ): Collection {
        $periods = self::periods($from, $to, $granularity);
        $actuals = self::actuals($salesQuery, $from, $to, $granularity);

        return $periods->map(function (array $period) use ($target, $actuals): object {
            $targetAmount = self::proratedTarget($target, $period['start'], $period['end']);
            $actual = (float) ($actuals[$period['key']] ?? 0);

            return (object) [
                'label' => $period['label'],
                'start' => $period['start'],
                'end' => $period['end'],
                'target' => $targetAmount,
                'actual' => $actual,
                'attainment' => $targetAmount !== null && $targetAmount > 0
                    ? round($actual / $targetAmount * 100, 1)
                    : null,
            ];
        });
    }

    /**
     * @return Collection<int, array{key: string, label: string, start: Carbon, end: Carbon}>
     */
    private static function periods(Carbon $from, Carbon $to, string $granularity): Collection
    {
        $periods = collect();

        if ($to->lt($from)) {
            return $periods;
        }

        $cursor = match ($granularity) {
            'weekly' => $from->copy()->startOfWeek(),
            'monthly' => $from->copy()->startOfMonth(),
            default => $from->copy()->startOfDay(),
        };

        $limit = 0;

        while ($cursor->lte($to) && $limit < 500) {
            $limit++;

            [$start, $end, $next, $key, $label] = match ($granularity) {
                'weekly' => [
                    $cursor->copy()->startOfWeek()->max($from),
                    $cursor->copy()->endOfWeek()->min($to),
                    $cursor->copy()->addWeek(),
                    $cursor->copy()->startOfWeek()->toDateString(),
                    'Week of '.$cursor->copy()->startOfWeek()->format('d/m/Y'),
                ],
                'monthly' => [
                    $cursor->copy()->startOfMonth()->max($from),
                    $cursor->copy()->endOfMonth()->min($to),
                    $cursor->copy()->addMonth(),
                    $cursor->copy()->startOfMonth()->format('Y-m'),
                    $cursor->copy()->startOfMonth()->format('M Y'),
                ],
                default => [
                    $cursor->copy()->startOfDay()->max($from),
                    $cursor->copy()->endOfDay()->min($to),
                    $cursor->copy()->addDay(),
                    $cursor->copy()->toDateString(),
                    $cursor->copy()->format('d M Y'),
                ],
            };

            $periods->push([
                'key' => $key,
                'label' => $label,
                'start' => $start->copy()->startOfDay(),
                'end' => $end->copy()->endOfDay(),
            ]);

            $cursor = $next;
        }

        return $periods;
    }

    /**
     * @return Collection<string, float>
     */
    private static function actuals(Builder $salesQuery, Carbon $from, Carbon $to, string $granularity): Collection
    {
        return (clone $salesQuery)
            ->whereBetween('created_at', [$from, $to])
            ->get(['created_at', 'total_value'])
            ->groupBy(fn (SalesRecord $record): string => match ($granularity) {
                'weekly' => $record->created_at->copy()->startOfWeek()->toDateString(),
                'monthly' => $record->created_at->format('Y-m'),
                default => $record->created_at->toDateString(),
            })
            ->map(fn (Collection $records): float => (float) $records->sum('total_value'));
    }

    private static function proratedTarget(?SalesTarget $target, Carbon $from, Carbon $to): ?float
    {
        if (! $target) {
            return null;
        }

        $targetStart = $target->period_start->copy()->startOfDay();
        $targetEnd = $target->period_end->copy()->endOfDay();

        $start = $targetStart->max($from->copy()->startOfDay());
        $end = $targetEnd->min($to->copy()->endOfDay());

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
}
