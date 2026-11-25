<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\SalesRecord;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DebtorAgeingService
{
    /**
     * @return Builder<SalesRecord>|Relation<SalesRecord, Customer, *>
     */
    public static function applyOutstandingScope(Builder|Relation $query): Builder|Relation
    {
        return $query
            ->where('is_credit', true)
            ->where('status', '!=', 'rejected')
            ->where(function (Builder $query): void {
                $query->whereNull('credit_status')
                    ->orWhereIn('credit_status', ['pending_payment', 'partially_collected']);
            });
    }

    /**
     * @return Builder<SalesRecord>|Relation<SalesRecord, Customer, *>
     */
    public static function withCollectedTotal(Builder|Relation $query, CarbonInterface $asOf): Builder|Relation
    {
        return $query->withSum(
            ['collections as collected_total' => fn (Builder $query) => $query->where('collected_at', '<=', Carbon::parse($asOf)->endOfDay())],
            'collected_amount',
        );
    }

    /**
     * @return array{current: float, days_0_30: float, days_31_60: float, days_61_90: float, days_90_plus: float, total: float, count: int}
     */
    public static function customerAgeing(
        Customer $customer,
        ?CarbonInterface $asOf = null,
        ?Collection $sales = null,
    ): array {
        $asOf ??= now();

        $sales ??= self::withCollectedTotal(
            self::applyOutstandingScope($customer->creditSales()->getQuery()),
            $asOf,
        )->get();

        return CustomerStatementService::ageingFromSales($sales, $asOf);
    }

    /**
     * @return Collection<int, array{customer: Customer, current: float, days_0_30: float, days_31_60: float, days_61_90: float, days_90_plus: float, total: float, count: int}>
     */
    public static function rows(?CarbonInterface $asOf = null): Collection
    {
        $asOf ??= now();

        return Customer::query()
            ->whereHas('creditSales', fn (Builder $query) => self::applyOutstandingScope($query))
            ->with(['creditSales' => function (Builder|Relation $query) use ($asOf): void {
                self::applyOutstandingScope($query);
                self::withCollectedTotal($query, $asOf);
            }])
            ->orderBy('customer_name')
            ->get()
            ->map(function (Customer $customer) use ($asOf): array {
                return [
                    'customer' => $customer,
                    ...self::customerAgeing($customer, $asOf, $customer->creditSales),
                ];
            })
            ->filter(fn (array $row): bool => $row['total'] > 0)
            ->values();
    }
}
