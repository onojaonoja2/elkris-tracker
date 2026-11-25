<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\V1\CustomerStatementResource;
use App\Http\Resources\Api\V1\DebtorAgeingResource;
use App\Models\Customer;
use App\Services\CustomerStatementService;
use App\Services\DebtorAgeingService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class StatementController
{
    public function show(Request $request, Customer $customer): CustomerStatementResource
    {
        abort_unless($request->user()->isFinanceViewer(), 403, 'You are not authorised to view customer statements.');

        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = Carbon::parse($data['from'] ?? now()->startOfYear());
        $to = Carbon::parse($data['to'] ?? now());

        abort_if($from->greaterThan($to), 422, 'The statement period is invalid.');

        return CustomerStatementResource::make(
            CustomerStatementService::build($customer, $from, $to)
        );
    }

    public function ageing(Request $request): DebtorAgeingResource
    {
        abort_unless($request->user()->isFinanceViewer(), 403, 'You are not authorised to view debtor ageing.');

        $data = $request->validate([
            'as_of' => ['nullable', 'date'],
        ]);

        $asOf = Carbon::parse($data['as_of'] ?? now());
        $rows = DebtorAgeingService::rows($asOf);

        return DebtorAgeingResource::make([
            'as_of' => $asOf,
            'rows' => $rows->all(),
            'totals' => self::totals($rows),
            'generated_at' => now(),
        ]);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, float|int>
     */
    private static function totals(Collection $rows): array
    {
        $totals = [
            'current' => 0.0,
            'days_0_30' => 0.0,
            'days_31_60' => 0.0,
            'days_61_90' => 0.0,
            'days_90_plus' => 0.0,
            'total' => 0.0,
            'open_items' => 0,
        ];

        foreach ($rows as $row) {
            $totals['current'] += $row['current'];
            $totals['days_0_30'] += $row['days_0_30'];
            $totals['days_31_60'] += $row['days_31_60'];
            $totals['days_61_90'] += $row['days_61_90'];
            $totals['days_90_plus'] += $row['days_90_plus'];
            $totals['total'] += $row['total'];
            $totals['open_items'] += $row['count'];
        }

        foreach (array_keys($totals) as $key) {
            $totals[$key] = $key === 'open_items'
                ? (int) $totals[$key]
                : round((float) $totals[$key], 2);
        }

        return $totals;
    }
}
