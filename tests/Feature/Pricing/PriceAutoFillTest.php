<?php

namespace Tests\Feature\Pricing;

use App\Filament\Resources\SalesRecords\Pages\CreateSalesRecord;
use App\Models\AgentStock;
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

class PriceAutoFillTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_record_form_fills_the_unit_price_from_the_default_list(): void
    {
        $priceList = PriceList::factory()->default()->create();

        $productType = ProductType::factory()->create([
            'name' => 'Ora herbal mix',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 20],
            ],
        ]);

        PriceListItem::factory()->create([
            'price_list_id' => $priceList->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'unit_price' => 5000,
            'effective_from' => now()->subDay(),
        ]);

        $csr = User::factory()->communitySalesRepresentative()->create();

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 50,
        ]);

        $this->actingAs($csr);

        Livewire::test(CreateSalesRecord::class)
            ->fillForm([
                'products' => [[
                    'product_name' => $productType->name,
                    'grammage' => '100',
                ]],
            ])
            ->assertFormSet([
                'products.0.price' => 5000,
            ]);
    }

    public function test_sales_record_persists_the_carton_breakdown_and_carton_quantity(): void
    {
        Storage::fake('s3');

        $priceList = PriceList::factory()->default()->create();

        $productType = ProductType::factory()->create([
            'name' => 'Carton Persistence Flour',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 20],
            ],
        ]);

        PriceListItem::factory()->create([
            'price_list_id' => $priceList->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'unit_price' => 5000,
            'effective_from' => now()->subDay(),
        ]);

        $csr = User::factory()->communitySalesRepresentative()->create();

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 50,
        ]);

        $this->actingAs($csr);

        Livewire::test(CreateSalesRecord::class)
            ->fillForm([
                'is_credit' => false,
                'receipt_path' => UploadedFile::fake()->image('receipt.png'),
                'products' => [[
                    'product_name' => $productType->name,
                    'grammage' => '100',
                    'cartons' => 2,
                    'pieces' => 3,
                    'quantity' => 43,
                    'price' => 5000,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $record = SalesRecord::where('agent_id', $csr->id)->firstOrFail();
        $product = $record->products[0];

        $this->assertSame(2, $product['cartons']);
        $this->assertSame(3, $product['pieces']);
        $this->assertSame(20, $product['carton_quantity']);
        $this->assertSame(43, $product['quantity']);
        $this->assertSame('215000.00', $record->total_value);
    }
}
