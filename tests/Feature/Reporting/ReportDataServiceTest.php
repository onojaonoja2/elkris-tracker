<?php

namespace Tests\Feature\Reporting;

use App\Enums\ReportType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductionRun;
use App\Models\PurchaseOrder;
use App\Models\SalesRecord;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ReportDataService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportDataServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_cross_module_report_rows(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $supplier = Supplier::factory()->create();

        SalesRecord::factory()->create([
            'customer_id' => $customer->id,
            'agent_id' => $admin->id,
            'status' => 'approved',
            'total_value' => 500,
        ]);

        Order::factory()->create([
            'customer_id' => $customer->id,
            'user_id' => $admin->id,
            'total_price' => 750,
        ]);

        PurchaseOrder::create([
            'number' => 'PO-REPORT-001',
            'supplier_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'status' => 'sent',
            'total' => 1000,
        ]);

        ProductionRun::factory()->create([
            'production_date' => now()->toDateString(),
            'status' => 'reviewed',
            'standard_cost' => 100,
            'total_cost' => 120,
            'variance' => 20,
        ]);

        $from = now()->startOfMonth();
        $to = now();

        $sales = ReportDataService::build(ReportType::SalesSummary, $from, $to);
        $orders = ReportDataService::build(ReportType::OpenPurchaseOrders, $from, $to);
        $production = ReportDataService::build(ReportType::ProductionVariance, $from, $to);
        $inventory = ReportDataService::build(ReportType::InventoryValuation, $from, $to);

        $this->assertSame('Sales Summary', $sales['title']);
        $this->assertCount(1, $sales['rows']);
        $this->assertCount(1, $orders['rows']);
        $this->assertCount(1, $production['rows']);
        $this->assertSame('Inventory Valuation', $inventory['title']);
    }

    public function test_payroll_and_tax_reports_build(): void
    {
        $from = now()->startOfMonth();
        $to = now();

        foreach ([
            ReportType::PayrollSummary,
            ReportType::VatReturn,
            ReportType::WhtSchedule,
            ReportType::FixedAssetRegister,
        ] as $type) {
            $data = ReportDataService::build($type, $from, $to);

            $this->assertSame($type->getLabel(), $data['title']);
            $this->assertNotEmpty($data['headers']);
        }
    }
}
