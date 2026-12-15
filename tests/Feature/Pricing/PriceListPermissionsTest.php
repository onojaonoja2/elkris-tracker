<?php

namespace Tests\Feature\Pricing;

use App\Filament\Resources\PriceLists\Pages\CreatePriceList;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PriceListPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private PriceList $priceList;

    private ProductType $productType;

    private PriceListItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->priceList = PriceList::factory()->default()->create();

        $this->productType = ProductType::factory()->create([
            'name' => 'Permission Test Flour',
            'available_grammages' => [
                ['grammage' => 1000, 'carton_quantity' => 12],
            ],
        ]);

        $this->item = PriceListItem::factory()->create([
            'price_list_id' => $this->priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 5000,
            'carton_price' => null,
            'effective_from' => now()->subDay(),
        ]);
    }

    public function test_accountant_can_change_unit_prices(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $this->item->update(['unit_price' => 5100]);

        $this->assertSame('5100.00', $this->item->fresh()->unit_price);
    }

    public function test_accountant_can_change_system_wide_carton_prices(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $this->item->update([
            'carton_price' => 61000,
            'wholesale_carton_price' => 58000,
            'staff_carton_price' => 55000,
        ]);

        $this->assertSame('61000.00', $this->item->fresh()->carton_price);
        $this->assertSame('58000.00', $this->item->fresh()->wholesale_carton_price);
        $this->assertSame('55000.00', $this->item->fresh()->staff_carton_price);
    }

    public function test_manager_can_change_system_wide_carton_prices(): void
    {
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager);

        $this->item->update(['carton_price' => 61000]);

        $this->assertSame('61000.00', $this->item->fresh()->carton_price);
    }

    public function test_general_manager_and_admin_can_change_system_wide_carton_prices(): void
    {
        $generalManager = User::factory()->generalManager()->create();
        $this->actingAs($generalManager);
        $this->item->update(['carton_price' => 62000]);
        $this->assertSame('62000.00', $this->item->fresh()->carton_price);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->item->update(['carton_price' => 63000]);
        $this->assertSame('63000.00', $this->item->fresh()->carton_price);
    }

    public function test_sales_cannot_change_unit_prices(): void
    {
        $sales = User::factory()->sales()->create();
        $this->actingAs($sales);

        $this->expectException(ValidationException::class);

        $this->item->update(['unit_price' => 5200]);
    }

    public function test_accountant_can_create_an_item_without_a_carton_price(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $item = PriceListItem::create([
            'price_list_id' => $this->priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 5300,
            'carton_price' => null,
            'effective_from' => now()->addMonth()->toDateString(),
        ]);

        $this->assertSame('5300.00', $item->fresh()->unit_price);
    }

    public function test_finance_roles_can_view_price_lists_but_sales_cannot(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant)->get('/admin/price-lists')->assertOk();

        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->get('/admin/price-lists')->assertOk();

        $sales = User::factory()->sales()->create();
        $this->actingAs($sales)->get('/admin/price-lists')->assertForbidden();
    }

    public function test_finance_accountants_and_management_can_create_price_lists(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant)->get('/admin/price-lists/create')->assertOk();

        $generalAccountant = User::factory()->generalAccountant()->create();
        $this->actingAs($generalAccountant)->get('/admin/price-lists/create')->assertOk();

        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->get('/admin/price-lists/create')->assertOk();

        $auditor = User::factory()->auditor()->create();
        $this->actingAs($auditor)->get('/admin/price-lists/create')->assertForbidden();
    }

    public function test_an_accountant_can_create_a_price_list_through_the_form(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        Livewire::test(CreatePriceList::class)
            ->fillForm([
                'name' => 'Accountant Created List',
                'code' => 'ACC-LIST-1',
                'currency' => 'NGN',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('price_lists', [
            'name' => 'Accountant Created List',
            'code' => 'ACC-LIST-1',
        ]);
    }

    public function test_accountant_can_open_the_price_list_editor_to_manage_items(): void
    {
        $accountant = User::factory()->accountant()->create();

        $this->actingAs($accountant)
            ->get("/admin/price-lists/{$this->priceList->id}/edit")
            ->assertOk();
    }

    public function test_sales_cannot_open_the_price_list_editor(): void
    {
        $sales = User::factory()->sales()->create();

        $this->actingAs($sales)
            ->get("/admin/price-lists/{$this->priceList->id}/edit")
            ->assertForbidden();
    }

    public function test_only_one_price_list_can_be_the_default(): void
    {
        $first = PriceList::factory()->default()->create();
        $second = PriceList::factory()->default()->create();

        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue($second->fresh()->is_default);
    }

    public function test_accountant_cannot_change_price_list_details(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $this->expectException(ValidationException::class);

        $this->priceList->update(['name' => 'Renamed by accountant']);
    }

    public function test_manager_can_change_price_list_details(): void
    {
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager);

        $this->priceList->update(['name' => 'Renamed by manager']);

        $this->assertSame('Renamed by manager', $this->priceList->fresh()->name);
    }
}
