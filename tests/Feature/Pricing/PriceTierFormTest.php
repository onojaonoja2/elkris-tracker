<?php

namespace Tests\Feature\Pricing;

use App\Filament\Pages\SalesOrdersDashboard;
use App\Filament\Resources\PriceLists\Pages\CreatePriceList;
use App\Filament\Resources\SalesRecords\Pages\CreateSalesRecord;
use App\Models\AgentStock;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PriceTierFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_accountant_can_create_a_multi_product_price_list_with_all_tier_prices(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $firstProduct = ProductType::factory()->create([
            'name' => 'Tiered Product One',
            'available_grammages' => [
                ['grammage' => 1000, 'carton_quantity' => 12],
            ],
        ]);

        $secondProduct = ProductType::factory()->create([
            'name' => 'Tiered Product Two',
            'available_grammages' => [
                ['grammage' => 500, 'carton_quantity' => 20],
            ],
        ]);

        Livewire::test(CreatePriceList::class)
            ->fillForm([
                'name' => 'Wholesale Tier List',
                'code' => 'TIER-LIST-1',
                'currency' => 'NGN',
                'is_default' => false,
                'is_active' => true,
                'items' => [
                    [
                        'product_type_id' => $firstProduct->id,
                        'grammage' => 1000,
                        'unit_price' => 5000,
                        'carton_price' => 58000,
                        'wholesale_piece_price' => 4500,
                        'wholesale_carton_price' => 52000,
                        'staff_piece_price' => 4000,
                        'staff_carton_price' => 47000,
                        'effective_from' => now()->toDateString(),
                        'is_active' => true,
                    ],
                    [
                        'product_type_id' => $secondProduct->id,
                        'grammage' => 500,
                        'unit_price' => 2500,
                        'carton_price' => 48000,
                        'wholesale_piece_price' => 2250,
                        'wholesale_carton_price' => 43000,
                        'staff_piece_price' => 2000,
                        'staff_carton_price' => 39000,
                        'effective_from' => now()->toDateString(),
                        'is_active' => true,
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $priceList = PriceList::where('code', 'TIER-LIST-1')->firstOrFail();

        $this->assertSame(2, $priceList->items()->count());

        $this->assertDatabaseHas('price_list_items', [
            'price_list_id' => $priceList->id,
            'product_type_id' => $firstProduct->id,
            'grammage' => 1000,
            'unit_price' => 5000,
            'carton_price' => 58000,
            'wholesale_piece_price' => 4500,
            'wholesale_carton_price' => 52000,
            'staff_piece_price' => 4000,
            'staff_carton_price' => 47000,
        ]);

        $this->assertDatabaseHas('price_list_items', [
            'price_list_id' => $priceList->id,
            'product_type_id' => $secondProduct->id,
            'grammage' => 500,
            'unit_price' => 2500,
            'carton_price' => 48000,
            'wholesale_piece_price' => 2250,
            'wholesale_carton_price' => 43000,
            'staff_piece_price' => 2000,
            'staff_carton_price' => 39000,
        ]);
    }

    public function test_price_list_creation_rejects_duplicate_product_grammage_and_effective_date_rows(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $productType = ProductType::factory()->create([
            'name' => 'Duplicate Tiered Product',
            'available_grammages' => [
                ['grammage' => 1000, 'carton_quantity' => 12],
            ],
        ]);

        $row = [
            'product_type_id' => $productType->id,
            'grammage' => 1000,
            'unit_price' => 5000,
            'carton_price' => 58000,
            'effective_from' => now()->toDateString(),
            'is_active' => true,
        ];

        Livewire::test(CreatePriceList::class)
            ->fillForm([
                'name' => 'Duplicate Tier List',
                'code' => 'TIER-LIST-DUP',
                'currency' => 'NGN',
                'is_active' => true,
                'items' => [$row, $row],
            ])
            ->call('create')
            ->assertHasFormErrors(['items']);

        $this->assertDatabaseMissing('price_lists', [
            'code' => 'TIER-LIST-DUP',
        ]);
    }

    public function test_sales_record_form_uses_the_manually_selected_price_tier(): void
    {
        Storage::fake('s3');

        [$productType] = $this->createTierPricing();

        $csr = User::factory()->communitySalesRepresentative()->create();

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 1000,
            'quantity' => 50,
        ]);

        $this->actingAs($csr);

        $component = Livewire::test(CreateSalesRecord::class)
            ->fillForm([
                'price_tier' => 'wholesale',
                'is_credit' => false,
                'receipt_path' => UploadedFile::fake()->image('receipt.png'),
                'products' => [[
                    'product_name' => $productType->name,
                    'grammage' => '1000',
                    'cartons' => 1,
                    'pieces' => 0,
                    'quantity' => 12,
                    'price' => 4500,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $component->assertHasNoFormErrors();

        $record = SalesRecord::where('agent_id', $csr->id)->firstOrFail();
        $product = $record->products[0];

        $this->assertSame('wholesale', $product['price_tier']);
        $this->assertSame(4500.0, (float) $product['price']);
        $this->assertSame(52000.0, (float) $product['carton_price']);
        $this->assertSame('52000.00', $record->total_value);
    }

    public function test_sales_record_form_refreshes_line_prices_when_the_price_tier_changes(): void
    {
        [$productType] = $this->createTierPricing();

        $csr = User::factory()->communitySalesRepresentative()->create();

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 1000,
            'quantity' => 50,
        ]);

        $this->actingAs($csr);

        Livewire::test(CreateSalesRecord::class)
            ->fillForm([
                'products' => [[
                    'product_name' => $productType->name,
                    'grammage' => '1000',
                ]],
            ])
            ->assertFormSet(['products.0.price' => 5000])
            ->fillForm(['price_tier' => 'staff'])
            ->assertFormSet([
                'products.0.price' => 4000,
                'products.0.carton_price' => 47000,
            ]);
    }

    public function test_initiate_order_uses_the_manually_selected_price_tier(): void
    {
        [$productType] = $this->createTierPricing();

        $sales = User::factory()->sales()->create();
        $customer = Customer::factory()->create();

        $this->actingAs($sales);

        Livewire::test(SalesOrdersDashboard::class)
            ->mountAction('initiateOrder')
            ->fillForm([
                'customer_id' => $customer->id,
                'stock_source' => 'held',
                'price_tier' => 'retail',
            ])
            ->set('mountedActions.0.data.items', [[
                'product_type_id' => $productType->id,
                'grammage' => '1000',
                'cartons' => 1,
                'pieces' => 0,
                'quantity' => 12,
                'price' => 5000,
                'carton_price' => 58000,
            ]])
            ->set('mountedActions.0.data.price_tier', 'wholesale')
            ->assertSet('mountedActions.0.data.items.0.price', 4500.0)
            ->assertSet('mountedActions.0.data.items.0.carton_price', 52000.0)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $order = Order::latest('id')->firstOrFail();
        $line = $order->products()->firstOrFail();

        $this->assertSame('wholesale', $line->price_tier);
        $this->assertSame(4500.0, (float) $line->price);
        $this->assertSame(52000.0, (float) $line->carton_price);
        $this->assertSame(52000.0, (float) $order->total_price);
    }

    /**
     * @return array{0: ProductType, 1: PriceListItem}
     */
    private function createTierPricing(): array
    {
        $priceList = PriceList::factory()->default()->create();

        $productType = ProductType::factory()->create([
            'name' => 'Tiered Form Product',
            'available_grammages' => [
                ['grammage' => 1000, 'carton_quantity' => 12],
            ],
        ]);

        $item = PriceListItem::factory()->create([
            'price_list_id' => $priceList->id,
            'product_type_id' => $productType->id,
            'grammage' => 1000,
            'unit_price' => 5000,
            'carton_price' => 58000,
            'wholesale_piece_price' => 4500,
            'wholesale_carton_price' => 52000,
            'staff_piece_price' => 4000,
            'staff_carton_price' => 47000,
            'effective_from' => now()->subDay(),
        ]);

        return [$productType, $item];
    }
}
