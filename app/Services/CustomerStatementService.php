<?php

namespace App\Services;

use App\Models\CreditCollection;
use App\Models\Customer;
use App\Models\SalesRecord;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CustomerStatementService
{
    /**
     * @return array<string, mixed>
     */
    public static function build(Customer $customer, CarbonInterface $from, CarbonInterface $to): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->endOfDay();

        $salesQuery = SalesRecord::query()
            ->where('customer_id', $customer->id)
            ->where('is_credit', true)
            ->where('status', '!=', 'rejected');

        $openingDebits = (float) (clone $salesQuery)
            ->where('created_at', '<', $from)
            ->sum('total_value');

        $openingCredits = (float) CreditCollection::query()
            ->whereHas('salesRecord', fn (Builder $query) => self::applyCustomerCreditScope($query, $customer->id))
            ->where('collected_at', '<', $from)
            ->sum('collected_amount');

        $openingBalance = round($openingDebits - $openingCredits, 2);

        $sales = (clone $salesQuery)
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')
            ->get();

        $collections = CreditCollection::query()
            ->whereHas('salesRecord', fn (Builder $query) => self::applyCustomerCreditScope($query, $customer->id))
            ->whereBetween('collected_at', [$from, $to])
            ->orderBy('collected_at')
            ->get();

        $lines = [];

        foreach ($sales as $sale) {
            $lines[] = [
                'date' => $sale->created_at,
                'sort' => 0,
                'type' => 'sale',
                'reference' => 'SR-'.$sale->id,
                'description' => self::saleDescription($sale),
                'debit' => round((float) $sale->total_value, 2),
                'credit' => 0.0,
            ];
        }

        foreach ($collections as $collection) {
            $lines[] = [
                'date' => $collection->collected_at,
                'sort' => 1,
                'type' => 'collection',
                'reference' => 'PAY-'.$collection->id,
                'description' => 'Payment received'.($collection->notes ? ' - '.$collection->notes : ''),
                'debit' => 0.0,
                'credit' => round((float) $collection->collected_amount, 2),
            ];
        }

        usort($lines, function (array $a, array $b): int {
            return [$a['date']->getTimestamp(), $a['sort']] <=> [$b['date']->getTimestamp(), $b['sort']];
        });

        $balance = $openingBalance;
        $totalDebits = 0.0;
        $totalCredits = 0.0;

        foreach ($lines as &$line) {
            $balance = round($balance + $line['debit'] - $line['credit'], 2);
            $line['balance'] = $balance;
            $totalDebits += $line['debit'];
            $totalCredits += $line['credit'];
        }
        unset($line);

        $ageingSales = (clone $salesQuery)
            ->withSum(['collections as collected_total' => fn (Builder $query) => $query->where('collected_at', '<=', $to)], 'collected_amount')
            ->get();

        return [
            'customer' => $customer,
            'from' => $from,
            'to' => $to,
            'opening_balance' => $openingBalance,
            'lines' => $lines,
            'total_debits' => round($totalDebits, 2),
            'total_credits' => round($totalCredits, 2),
            'closing_balance' => round($balance, 2),
            'ageing' => self::ageingFromSales($ageingSales, $to),
            'generated_at' => now(),
        ];
    }

    /**
     * @param  Collection<int, SalesRecord>  $sales
     * @return array{current: float, days_0_30: float, days_31_60: float, days_61_90: float, days_90_plus: float, total: float, count: int}
     */
    public static function ageingFromSales(Collection $sales, CarbonInterface $asOf): array
    {
        $asOf = Carbon::parse($asOf)->startOfDay();

        $ageing = [
            'current' => 0.0,
            'days_0_30' => 0.0,
            'days_31_60' => 0.0,
            'days_61_90' => 0.0,
            'days_90_plus' => 0.0,
            'total' => 0.0,
            'count' => 0,
        ];

        foreach ($sales as $sale) {
            $outstanding = self::outstandingForSale($sale);

            if ($outstanding <= 0) {
                continue;
            }

            $due = $sale->expected_collection_date
                ? Carbon::parse($sale->expected_collection_date)->startOfDay()
                : Carbon::parse($sale->created_at)->startOfDay();

            if ($due->greaterThanOrEqualTo($asOf)) {
                $ageing['current'] += $outstanding;
            } else {
                $daysOverdue = max(1, (int) $due->diffInDays($asOf));

                if ($daysOverdue <= 30) {
                    $ageing['days_0_30'] += $outstanding;
                } elseif ($daysOverdue <= 60) {
                    $ageing['days_31_60'] += $outstanding;
                } elseif ($daysOverdue <= 90) {
                    $ageing['days_61_90'] += $outstanding;
                } else {
                    $ageing['days_90_plus'] += $outstanding;
                }
            }

            $ageing['total'] += $outstanding;
            $ageing['count']++;
        }

        foreach (['current', 'days_0_30', 'days_31_60', 'days_61_90', 'days_90_plus', 'total'] as $key) {
            $ageing[$key] = round($ageing[$key], 2);
        }

        return $ageing;
    }

    public static function outstandingForSale(SalesRecord $sale): float
    {
        $collected = $sale->collected_total !== null
            ? (float) $sale->collected_total
            : (float) $sale->collections()->sum('collected_amount');

        return max(0.0, round((float) $sale->total_value - $collected, 2));
    }

    /**
     * @return Builder<SalesRecord>
     */
    public static function applyCustomerCreditScope(Builder $query, int $customerId): Builder
    {
        return $query
            ->where('customer_id', $customerId)
            ->where('is_credit', true)
            ->where('status', '!=', 'rejected');
    }

    private static function saleDescription(SalesRecord $sale): string
    {
        $products = collect($sale->products ?? [])
            ->map(fn (array $product): string => ($product['quantity'] ?? 0).'x '.($product['product_name'] ?? 'Product'))
            ->implode(', ');

        return $products !== '' ? 'Credit sale - '.$products : 'Credit sale';
    }
}
