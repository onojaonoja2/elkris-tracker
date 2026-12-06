<?php

namespace Tests\Feature\Procurement;

use App\Filament\Pages\ProcurementReports;
use App\Models\User;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProcurementPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
    }

    public function test_procurement_users_can_open_the_procurement_screens(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach ([
            '/admin/suppliers',
            '/admin/suppliers/create',
            '/admin/purchase-requisitions',
            '/admin/purchase-requisitions/create',
            '/admin/purchase-orders',
            '/admin/purchase-orders/create',
            '/admin/goods-receipt-notes',
            '/admin/goods-receipt-notes/create',
            '/admin/shipments',
            '/admin/shipments/create',
            '/admin/landed-costs',
            '/admin/landed-costs/create',
            '/admin/procurement-reports',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_non_procurement_users_cannot_open_procurement_screens(): void
    {
        $this->actingAs(User::factory()->sales()->create());

        $this->get('/admin/procurement-reports')->assertForbidden();
        $this->get('/admin/suppliers')->assertForbidden();
        $this->get('/admin/purchase-orders')->assertForbidden();
    }

    public function test_the_procurement_reports_page_can_switch_tabs(): void
    {
        $this->actingAs(User::factory()->manager()->create());

        Livewire::test(ProcurementReports::class)
            ->assertOk()
            ->call('setTab', 'grn_register')
            ->assertSet('tab', 'grn_register')
            ->call('setTab', 'supplier_spend')
            ->assertSet('tab', 'supplier_spend')
            ->call('setTab', 'landed_costs')
            ->assertSet('tab', 'landed_costs');
    }
}
