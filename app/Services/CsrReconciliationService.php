<?php

namespace App\Services;

use App\Models\AgentStock;
use App\Models\DamagedStockReturn;
use App\Models\SalesRecord;
use App\Models\StockTransferItem;
use App\Models\User;
use App\Models\WarehouseReturn;
use Illuminate\Support\Collection;

class CsrReconciliationService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function summaryMap(): array
    {
        $csrs = User::query()
            ->where('role', 'community_sales_representative')
            ->with('state')
            ->orderBy('name')
            ->get();

        if ($csrs->isEmpty()) {
            return [];
        }

        $csrIds = $csrs->pluck('id')->all();

        $actualStock = AgentStock::query()
            ->whereIn('user_id', $csrIds)
            ->selectRaw('user_id, SUM(quantity) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $issued = StockTransferItem::query()
            ->join('stock_transfers', 'stock_transfer_items.stock_transfer_id', '=', 'stock_transfers.id')
            ->whereIn('stock_transfers.to_agent_id', $csrIds)
            ->where(function ($query): void {
                $query->where('stock_transfers.status', 'received')
                    ->orWhere(function ($query): void {
                        $query->where('stock_transfers.status', 'dispatched')
                            ->where('stock_transfers.source_type', 'sales_order');
                    });
            })
            ->selectRaw(
                "stock_transfers.to_agent_id as user_id, SUM(CASE WHEN stock_transfers.status = 'received' THEN COALESCE(stock_transfer_items.quantity, 0) - COALESCE(stock_transfer_items.rejected_quantity, 0) ELSE COALESCE(stock_transfer_items.quantity, 0) END) as total"
            )
            ->groupBy('stock_transfers.to_agent_id')
            ->pluck('total', 'user_id');

        $inTransit = StockTransferItem::query()
            ->join('stock_transfers', 'stock_transfer_items.stock_transfer_id', '=', 'stock_transfers.id')
            ->whereIn('stock_transfers.to_agent_id', $csrIds)
            ->where('stock_transfers.status', 'dispatched')
            ->where(function ($query): void {
                $query->whereNull('stock_transfers.source_type')
                    ->orWhere('stock_transfers.source_type', '!=', 'sales_order');
            })
            ->selectRaw('stock_transfers.to_agent_id as user_id, SUM(COALESCE(stock_transfer_items.quantity, 0)) as total')
            ->groupBy('stock_transfers.to_agent_id')
            ->pluck('total', 'user_id');

        $sold = self::soldQuantities($csrIds);

        $returned = WarehouseReturn::query()
            ->whereIn('user_id', $csrIds)
            ->where('status', 'approved')
            ->selectRaw('user_id, SUM(quantity) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $damagedReturns = DamagedStockReturn::query()
            ->whereIn('user_id', $csrIds)
            ->where('status', 'approved')
            ->selectRaw('user_id, SUM(quantity) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $collectedReturns = StockTransferItem::query()
            ->join('stock_transfers', 'stock_transfer_items.stock_transfer_id', '=', 'stock_transfers.id')
            ->whereIn('stock_transfers.from_agent_id', $csrIds)
            ->where('stock_transfers.source_type', 'agent_collection')
            ->whereIn('stock_transfers.status', ['collected', 'received'])
            ->selectRaw('stock_transfers.from_agent_id as user_id, SUM(COALESCE(stock_transfer_items.quantity, 0)) as total')
            ->groupBy('stock_transfers.from_agent_id')
            ->pluck('total', 'user_id');

        $rows = [];

        foreach ($csrs as $csr) {
            $issuedTotal = (float) ($issued[$csr->id] ?? 0);
            $inTransitTotal = (float) ($inTransit[$csr->id] ?? 0);
            $soldTotal = (float) ($sold[$csr->id] ?? 0);
            $returnedTotal = (float) ($returned[$csr->id] ?? 0)
                + (float) ($damagedReturns[$csr->id] ?? 0)
                + (float) ($collectedReturns[$csr->id] ?? 0);
            $expected = round($issuedTotal - $soldTotal - $returnedTotal, 2);
            $actual = (float) ($actualStock[$csr->id] ?? 0);

            $rows[$csr->id] = [
                'csr' => $csr,
                'issued' => round($issuedTotal, 2),
                'in_transit' => round($inTransitTotal, 2),
                'sold' => round($soldTotal, 2),
                'returned' => round($returnedTotal, 2),
                'expected' => $expected,
                'actual' => round($actual, 2),
                'variance' => round($actual - $expected, 2),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<int, int>  $csrIds
     * @return array<int, float>
     */
    private static function soldQuantities(array $csrIds): array
    {
        $sold = [];

        SalesRecord::query()
            ->whereIn('agent_id', $csrIds)
            ->where('status', '!=', 'rejected')
            ->whereNotNull('stock_deducted_at')
            ->where(function ($query): void {
                $query->whereNull('stock_source')
                    ->orWhere('stock_source', '!=', 'warehouse');
            })
            ->select(['agent_id', 'products'])
            ->cursor()
            ->each(function (SalesRecord $record) use (&$sold): void {
                $quantity = collect($record->products ?? [])
                    ->sum(fn (array $product): int => (int) ($product['quantity'] ?? 0));

                $sold[$record->agent_id] = ($sold[$record->agent_id] ?? 0) + $quantity;
            });

        return $sold;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function toExportRows(array $rows): Collection
    {
        return collect($rows)->map(fn (array $row): array => [
            $row['csr']->name,
            $row['csr']->state?->name ?? 'N/A',
            $row['issued'],
            $row['in_transit'],
            $row['sold'],
            $row['returned'],
            $row['expected'],
            $row['actual'],
            $row['variance'],
        ])->values();
    }
}
