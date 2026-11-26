<?php

namespace App\Services;

use App\Enums\ReportFrequency;
use App\Enums\ReportType;
use App\Models\DeliveryRun;
use App\Models\FixedAsset;
use App\Models\ProductionRun;
use App\Models\PurchaseOrder;
use App\Models\SalesRecord;
use App\Models\StockBatch;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class ReportDataService
{
    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public static function build(ReportType $type, CarbonInterface $from, CarbonInterface $to): array
    {
        return match ($type) {
            ReportType::SalesSummary => self::salesSummary($from, $to),
            ReportType::FinanceProfitAndLoss => self::profitAndLoss($from, $to),
            ReportType::TrialBalance => self::trialBalance($from, $to),
            ReportType::DebtorAgeing => self::debtorAgeing($to),
            ReportType::InventoryValuation => self::inventoryValuation(),
            ReportType::OpenPurchaseOrders => self::openPurchaseOrders(),
            ReportType::DeliveryPerformance => self::deliveryPerformance($from, $to),
            ReportType::ProductionVariance => self::productionVariance($from, $to),
            ReportType::PayrollSummary => self::payrollSummary($from, $to),
            ReportType::VatReturn => self::vatReturn($from, $to),
            ReportType::WhtSchedule => self::whtSchedule($from, $to),
            ReportType::FixedAssetRegister => self::fixedAssetRegister(),
        };
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function fixedAssetRegister(): array
    {
        $assets = FixedAsset::query()
            ->with('custodian')
            ->orderBy('code')
            ->get();

        return [
            'title' => 'Fixed Asset Register',
            'headers' => ['Code', 'Asset', 'Category', 'Acquisition Date', 'Cost', 'Accumulated Depreciation', 'Net Book Value', 'Status', 'Custodian', 'Location'],
            'rows' => $assets->map(fn (FixedAsset $asset): array => [
                $asset->code,
                $asset->name,
                $asset->category,
                $asset->acquisition_date?->format('d/m/Y'),
                (float) $asset->cost,
                (float) $asset->accumulated_depreciation,
                $asset->netBookValue(),
                $asset->status->getLabel(),
                $asset->custodian?->name,
                $asset->location,
            ])->all(),
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function payrollSummary(CarbonInterface $from, CarbonInterface $to): array
    {
        $summary = TaxStatutoryService::payrollSummary($from, $to);

        $rows = $summary['runs']->map(fn ($run): array => [
            $run->reference,
            $run->period_start?->format('d/m/Y'),
            $run->period_end?->format('d/m/Y'),
            $run->status->getLabel(),
            (float) $run->gross_total,
            (float) $run->paye_total,
            (float) $run->pension_employee_total + (float) $run->pension_employer_total,
            (float) $run->nhf_total,
            (float) $run->nsitf_total,
            (float) $run->itf_total,
            (float) $run->net_total,
        ])->all();

        return [
            'title' => 'Payroll Summary',
            'headers' => ['Run', 'Period Start', 'Period End', 'Status', 'Gross', 'PAYE', 'Pension', 'NHF', 'NSITF', 'ITF', 'Net Pay'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function vatReturn(CarbonInterface $from, CarbonInterface $to): array
    {
        $summary = TaxStatutoryService::vatSummary($from, $to);
        $rows = [
            ['Output VAT', '', '', '', '', $summary['output_vat']],
            ['Input VAT', '', '', '', '', $summary['input_vat']],
            ['Net VAT Payable', '', '', '', '', $summary['net_vat']],
        ];

        foreach ($summary['sales'] as $invoice) {
            $rows[] = ['Sales', $invoice->number, $invoice->customer?->customer_name ?? $invoice->vendor_name, $invoice->invoice_date?->format('d/m/Y'), (float) $invoice->tax_total, (float) $invoice->total];
        }

        foreach ($summary['purchases'] as $invoice) {
            $rows[] = ['Purchase', $invoice->number, $invoice->supplier?->name ?? $invoice->vendor_name, $invoice->invoice_date?->format('d/m/Y'), (float) $invoice->tax_total, (float) $invoice->total];
        }

        return [
            'title' => 'VAT Return',
            'headers' => ['Type', 'Invoice', 'Party', 'Date', 'VAT', 'Total'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function whtSchedule(CarbonInterface $from, CarbonInterface $to): array
    {
        $summary = TaxStatutoryService::whtSummary($from, $to);
        $rows = [
            ['Expected WHT', '', '', '', '', '', $summary['expected_wht']],
            ['Withheld WHT', '', '', '', '', '', $summary['withheld_wht']],
            ['Remitted WHT', '', '', '', '', '', $summary['remitted_wht']],
            ['Outstanding WHT', '', '', '', '', '', $summary['outstanding_wht']],
        ];

        foreach ($summary['purchase_invoices'] as $invoice) {
            $rows[] = ['Purchase Invoice', $invoice->number, $invoice->supplier?->name ?? $invoice->vendor_name, $invoice->invoice_date?->format('d/m/Y'), (float) $invoice->subtotal, (float) $invoice->wht_rate, (float) $invoice->wht_amount];
        }

        foreach ($summary['vouchers'] as $voucher) {
            $rows[] = ['Payment Voucher', $voucher->number, $voucher->party_name, $voucher->voucher_date?->format('d/m/Y'), (float) $voucher->amount, (float) $voucher->wht_rate, (float) $voucher->wht_amount];
        }

        return [
            'title' => 'WHT Schedule',
            'headers' => ['Type', 'Reference', 'Party', 'Date', 'Base', 'Rate', 'WHT'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function salesSummary(CarbonInterface $from, CarbonInterface $to): array
    {
        $sales = SalesRecord::query()
            ->whereBetween('created_at', [$from, $to])
            ->where('status', '!=', 'rejected')
            ->with(['agent', 'customer'])
            ->orderBy('created_at')
            ->get();

        return [
            'title' => 'Sales Summary',
            'headers' => ['Date', 'Reference', 'Agent', 'Customer', 'Products', 'Total', 'Credit', 'Status'],
            'rows' => $sales->map(fn (SalesRecord $sale): array => [
                $sale->created_at?->format('d/m/Y H:i'),
                'SR-'.$sale->id,
                $sale->agent?->name ?? 'N/A',
                $sale->customer?->customer_name ?? $sale->customer_name ?? 'N/A',
                collect($sale->products ?? [])->map(fn (array $product): string => ($product['quantity'] ?? 0).'x '.($product['product_name'] ?? 'Product'))->implode('; '),
                (float) $sale->total_value,
                $sale->is_credit ? 'Credit' : 'Cash',
                $sale->status,
            ])->all(),
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function profitAndLoss(CarbonInterface $from, CarbonInterface $to): array
    {
        $report = AccountingService::profitAndLoss($from, $to);
        $rows = [];

        foreach ($report['income'] as $row) {
            $rows[] = ['Income', $row['account']->name, $row['amount']];
        }

        foreach ($report['expenses'] as $row) {
            $rows[] = ['Expense', $row['account']->name, $row['amount']];
        }

        $rows[] = ['Net Profit', 'Net Profit', $report['net_profit']];

        return [
            'title' => 'Profit & Loss',
            'headers' => ['Section', 'Account', 'Amount'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function trialBalance(CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'title' => 'Trial Balance',
            'headers' => ['Code', 'Account', 'Type', 'Debit', 'Credit', 'Balance'],
            'rows' => AccountingService::trialBalance($from, $to)
                ->map(fn (array $row): array => [
                    $row['account']->code,
                    $row['account']->name,
                    $row['account']->type->getLabel(),
                    $row['debit'],
                    $row['credit'],
                    $row['balance'],
                ])
                ->all(),
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function debtorAgeing(CarbonInterface $to): array
    {
        return [
            'title' => 'Debtor Ageing',
            'headers' => ['Customer', 'Phone', 'Current', '0-30 Days', '31-60 Days', '61-90 Days', '90+ Days', 'Total'],
            'rows' => DebtorAgeingService::rows($to)
                ->map(fn (array $row): array => [
                    $row['customer']->customer_name,
                    $row['customer']->phone_number ?? 'N/A',
                    $row['current'],
                    $row['days_0_30'],
                    $row['days_31_60'],
                    $row['days_61_90'],
                    $row['days_90_plus'],
                    $row['total'],
                ])
                ->all(),
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function inventoryValuation(): array
    {
        $batches = StockBatch::query()
            ->where('quantity_remaining', '>', 0)
            ->with(['warehouse', 'productType'])
            ->orderBy('warehouse_id')
            ->orderBy('product_type_id')
            ->get();

        return [
            'title' => 'Inventory Valuation',
            'headers' => ['Warehouse', 'Product', 'Weight', 'Batch', 'Quantity', 'Unit Cost', 'Value', 'Expiry', 'Status'],
            'rows' => $batches->map(fn (StockBatch $batch): array => [
                $batch->warehouse?->name ?? 'N/A',
                $batch->productType?->name ?? 'N/A',
                $batch->grammage.'g',
                $batch->batch_number,
                (float) $batch->quantity_remaining,
                (float) $batch->unit_cost,
                round((float) $batch->quantity_remaining * (float) $batch->unit_cost, 2),
                $batch->expiry_date?->format('d/m/Y') ?? 'N/A',
                $batch->status->getLabel(),
            ])->all(),
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function openPurchaseOrders(): array
    {
        $orders = PurchaseOrder::query()->open()->with(['supplier', 'items'])->orderBy('order_date')->get();

        return [
            'title' => 'Open Purchase Orders',
            'headers' => ['PO Number', 'Supplier', 'Order Date', 'Expected', 'Total', 'Received %', 'Status'],
            'rows' => $orders->map(function (PurchaseOrder $order): array {
                $ordered = (float) $order->items->sum('quantity_ordered');
                $received = (float) $order->items->sum('quantity_received');

                return [
                    $order->number,
                    $order->supplier?->name ?? 'N/A',
                    $order->order_date?->format('d/m/Y'),
                    $order->expected_delivery_date?->format('d/m/Y') ?? 'N/A',
                    (float) $order->total,
                    $ordered > 0 ? round($received / $ordered * 100) : 0,
                    $order->status->getLabel(),
                ];
            })->all(),
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function deliveryPerformance(CarbonInterface $from, CarbonInterface $to): array
    {
        $runs = DeliveryRun::query()
            ->whereDate('run_date', '>=', $from->toDateString())
            ->whereDate('run_date', '<=', $to->toDateString())
            ->with(['driver', 'vehicle', 'stops'])
            ->orderBy('run_date')
            ->get();

        return [
            'title' => 'Delivery Performance',
            'headers' => ['Run', 'Date', 'Driver', 'Vehicle', 'Status', 'Stops', 'Completed'],
            'rows' => $runs->map(fn (DeliveryRun $run): array => [
                $run->id,
                $run->run_date?->format('d/m/Y'),
                $run->driver?->name ?? 'N/A',
                $run->vehicle?->plate_number ?? $run->vehicle?->name ?? 'N/A',
                $run->status->getLabel(),
                $run->stops->count(),
                $run->stops->filter(fn ($stop): bool => $stop->isDelivered())->count(),
            ])->all(),
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private static function productionVariance(CarbonInterface $from, CarbonInterface $to): array
    {
        $runs = ProductionRun::query()
            ->whereDate('production_date', '>=', $from->toDateString())
            ->whereDate('production_date', '<=', $to->toDateString())
            ->orderBy('production_date')
            ->get();

        return [
            'title' => 'Production Variance',
            'headers' => ['Work Order', 'Output', 'Standard Cost', 'Actual Cost', 'Variance', 'Status'],
            'rows' => $runs->map(fn (ProductionRun $run): array => [
                $run->work_order_number ?? '#'.$run->id,
                $run->output_name,
                (float) $run->standard_cost,
                (float) $run->total_cost,
                (float) $run->variance,
                $run->status,
            ])->all(),
        ];
    }

    public static function periodForFrequency(ReportFrequency $frequency, ?CarbonInterface $now = null): array
    {
        $to = $now ? Carbon::parse($now) : now();

        return [$frequency->lookbackStart($to), $to];
    }
}
