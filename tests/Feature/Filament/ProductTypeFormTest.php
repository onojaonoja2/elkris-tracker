<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ProductTypes\Pages\CreateProductType;
use App\Models\ProductType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductTypeFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_type_weights_can_be_saved_with_different_visibilities(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(CreateProductType::class)
            ->fillForm([
                'name' => 'Visibility Product',
                'is_active' => true,
                'available_grammages' => [
                    [
                        'grammage' => 100,
                        'packaging' => 'carton',
                        'carton_quantity' => 10,
                        'visibility' => 'agents',
                    ],
                    [
                        'grammage' => 200,
                        'packaging' => 'carton',
                        'carton_quantity' => 5,
                        'visibility' => 'warehouses',
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $productType = ProductType::where('name', 'Visibility Product')->firstOrFail();
        $entries = $productType->availableGrammageEntries();

        $this->assertSame('agents', $entries[0]['visibility']);
        $this->assertSame('warehouses', $entries[1]['visibility']);
    }
}
