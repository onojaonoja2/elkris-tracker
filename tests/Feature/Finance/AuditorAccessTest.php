<?php

namespace Tests\Feature\Finance;

use App\Enums\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditorAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
    }

    public function test_auditor_can_open_the_finance_and_procurement_screens(): void
    {
        $this->actingAs(User::factory()->auditor()->create());

        foreach ([
            '/admin/auditor-dashboard',
            '/admin/accountant-dashboard',
            '/admin/general-accountant-dashboard',
            '/admin/financial-reports',
            '/admin/finance-subledgers',
            '/admin/chart-of-accounts',
            '/admin/accounting-periods',
            '/admin/journal-entries',
            '/admin/invoices',
            '/admin/payment-vouchers',
            '/admin/tax-statutory',
            '/admin/fixed-assets',
            '/admin/depreciation-schedule',
            '/admin/payroll-runs',
            '/admin/employees',
            '/admin/procurement-reports',
            '/admin/suppliers',
            '/admin/purchase-orders',
            '/admin/goods-receipt-notes',
            '/admin/bill-of-materials',
            '/admin/stock-adjustments',
            '/admin/audits',
            '/admin/users',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_auditor_cannot_open_admin_only_screens(): void
    {
        $this->actingAs(User::factory()->auditor()->create());

        $this->get('/admin/system-maintenance')->assertForbidden();
        $this->get('/admin/order-settings')->assertForbidden();
        $this->get('/admin/upload-audit')->assertForbidden();
    }

    public function test_auditor_can_manage_accountants_and_warehouse_managers_but_not_auditors(): void
    {
        $this->actingAs(User::factory()->auditor()->create());

        $this->assertTrue(UserResource::canCreate());
        $this->assertTrue(UserResource::canEditRecord(User::factory()->accountant()->create()));
        $this->assertTrue(UserResource::canEditRecord(User::factory()->warehouseManager()->create()));
        $this->assertFalse(UserResource::canEditRecord(User::factory()->auditor()->create()));
    }

    public function test_auditor_inherits_the_finance_approval_groups(): void
    {
        $this->assertContains(UserRole::Auditor->value, UserRole::financeViewers());
        $this->assertContains(UserRole::Auditor->value, UserRole::payrollApprovers());
        $this->assertContains(UserRole::Auditor->value, UserRole::stockAdjustmentApprovers());
        $this->assertContains(UserRole::Auditor->value, UserRole::procurementViewers());
        $this->assertContains(UserRole::Auditor->value, UserRole::procurementApprovers());
        $this->assertContains(UserRole::Auditor->value, UserRole::procurementCreators());
        $this->assertContains(UserRole::Auditor->value, UserRole::stockAdjustmentRequesters());
    }
}
