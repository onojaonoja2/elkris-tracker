<?php

namespace Tests\Feature;

use App\Models\ProductType;
use App\Support\ProductTypeOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProductTypeVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_scalar_grammages_are_normalized_to_system_wide_visibility(): void
    {
        $productType = ProductType::factory()->create([
            'name' => 'Legacy Product',
            'available_grammages' => [100, 200],
        ]);

        $this->assertSame([
            [
                'grammage' => 100,
                'carton_quantity' => 1,
                'display_unit' => 'g',
                'packaging' => 'carton',
                'visibility' => 'all',
            ],
            [
                'grammage' => 200,
                'carton_quantity' => 1,
                'display_unit' => 'g',
                'packaging' => 'carton',
                'visibility' => 'all',
            ],
        ], $productType->fresh()->availableGrammageEntries());
    }

    public function test_agent_options_exclude_warehouse_only_and_inactive_product_types(): void
    {
        $availableToAgents = $this->productTypeWithGrammages('Available To Agents', [
            ['grammage' => 100, 'visibility' => 'agents'],
            ['grammage' => 200, 'visibility' => 'all'],
        ]);

        $warehouseOnly = $this->productTypeWithGrammages('Warehouse Only', [
            ['grammage' => 100, 'visibility' => 'warehouses'],
        ]);

        $inactive = $this->productTypeWithGrammages('Inactive', [
            ['grammage' => 100, 'visibility' => 'agents'],
        ], false);

        $options = ProductTypeOptions::forAgents();

        $this->assertArrayHasKey($availableToAgents->id, $options);
        $this->assertArrayNotHasKey($warehouseOnly->id, $options);
        $this->assertArrayNotHasKey($inactive->id, $options);
    }

    public function test_agent_grammages_exclude_warehouse_only_weights(): void
    {
        $productType = $this->productTypeWithGrammages('Mixed Visibility', [
            ['grammage' => 100, 'visibility' => 'all'],
            ['grammage' => 200, 'visibility' => 'agents'],
            ['grammage' => 300, 'visibility' => 'warehouses'],
        ]);

        $this->assertSame([
            '100' => '100g',
            '200' => '200g',
        ], ProductTypeOptions::grammagesForAgents($productType->id));

        $this->assertSame([
            '100' => '100g',
            '200' => '200g',
            '300' => '300g',
        ], ProductTypeOptions::grammagesForWarehouses($productType->id));
    }

    public function test_assert_agent_visible_lines_accepts_agent_visible_weights(): void
    {
        $productType = $this->productTypeWithGrammages('Accepted Weight', [
            ['grammage' => 100, 'visibility' => 'agents'],
        ]);

        $this->expectNotToPerformAssertions();

        ProductTypeOptions::assertAgentVisibleLines([
            ['product_type_id' => $productType->id, 'grammage' => 100],
        ]);
    }

    public function test_assert_agent_visible_lines_rejects_warehouse_only_weights(): void
    {
        $productType = $this->productTypeWithGrammages('Rejected Weight', [
            ['grammage' => 100, 'visibility' => 'warehouses'],
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('not available to agents');

        ProductTypeOptions::assertAgentVisibleLines([
            ['product_type_id' => $productType->id, 'grammage' => 100],
        ]);
    }

    public function test_assert_agent_visible_lines_rejects_inactive_product_types(): void
    {
        $productType = $this->productTypeWithGrammages('Inactive Rejected', [
            ['grammage' => 100, 'visibility' => 'all'],
        ], false);

        $this->expectException(ValidationException::class);

        ProductTypeOptions::assertAgentVisibleLines([
            ['product_type_id' => $productType->id, 'grammage' => 100],
        ]);
    }

    public function test_assert_agent_visible_lines_ignores_unresolved_legacy_lines(): void
    {
        $this->expectNotToPerformAssertions();

        ProductTypeOptions::assertAgentVisibleLines([
            ['product_name' => 'Unknown Legacy Product', 'grammage' => 100],
        ]);
    }

    /**
     * @param  array<int, array{grammage: int, visibility: string}>  $grammages
     */
    private function productTypeWithGrammages(string $name, array $grammages, bool $isActive = true): ProductType
    {
        return ProductType::factory()->create([
            'name' => $name,
            'is_active' => $isActive,
            'available_grammages' => array_map(fn (array $grammage): array => [
                'grammage' => $grammage['grammage'],
                'carton_quantity' => 10,
                'display_unit' => 'g',
                'packaging' => 'carton',
                'visibility' => $grammage['visibility'],
            ], $grammages),
        ]);
    }
}
