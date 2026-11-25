<?php

namespace Database\Seeders;

use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class RetailPriceListSeeder extends Seeder
{
    public function run(): void
    {
        $effectiveFrom = Carbon::parse('2026-08-01')->toDateString();

        PriceList::query()
            ->where('code', '!=', 'retail')
            ->update(['is_default' => false]);

        $priceList = PriceList::query()->updateOrCreate(
            ['code' => 'retail'],
            [
                'name' => 'Retail Trade',
                'currency' => 'NGN',
                'is_default' => true,
                'is_active' => true,
                'notes' => 'Approved retail trade price list effective August 2026.',
            ],
        );

        $oatFlour = ProductType::query()->where('name', 'Elkris Oat Flour')->first();
        $plantainFlour = ProductType::query()->where('name', 'Elkris Plantain Flour')->first();
        $oatAndFibre = $this->resolveOatAndFibreProductType();

        $items = [
            [$oatFlour, 650, 2500],
            [$oatFlour, 1300, 5000],
            [$oatFlour, 5000, 20000],
            [$plantainFlour, 900, 3000],
            [$plantainFlour, 1800, 6000],
            [$oatAndFibre, 1000, 5000],
            [$oatAndFibre, 2500, 12500],
        ];

        foreach ($items as [$productType, $grammage, $unitPrice]) {
            if (! $productType) {
                continue;
            }

            $item = PriceListItem::query()
                ->where('price_list_id', $priceList->id)
                ->where('product_type_id', $productType->id)
                ->where('grammage', $grammage)
                ->whereDate('effective_from', $effectiveFrom)
                ->first();

            if (! $item) {
                $item = new PriceListItem([
                    'price_list_id' => $priceList->id,
                    'product_type_id' => $productType->id,
                    'grammage' => $grammage,
                    'effective_from' => $effectiveFrom,
                ]);
            }

            $item->unit_price = $unitPrice;
            $item->effective_to = null;
            $item->is_active = true;
            $item->save();
        }
    }

    private function resolveOatAndFibreProductType(): ?ProductType
    {
        $names = [
            'Oat & Fiber Flour',
            'Elkris Oats and Fibres',
            'Elkris Oat and Fibres',
            'Oats and Fibres',
        ];

        foreach ($names as $name) {
            $productType = ProductType::query()->where('name', $name)->first();

            if ($productType) {
                $this->ensureGrammages($productType);

                return $productType;
            }
        }

        $productType = ProductType::query()->create([
            'name' => 'Oat & Fiber Flour',
            'available_grammages' => [
                ['grammage' => 2500, 'carton_quantity' => 1, 'display_unit' => 'kg', 'packaging' => 'carton', 'visibility' => 'all'],
                ['grammage' => 1000, 'carton_quantity' => 1, 'display_unit' => 'kg', 'packaging' => 'carton', 'visibility' => 'all'],
                ['grammage' => 650, 'carton_quantity' => 24, 'display_unit' => 'g', 'packaging' => 'carton', 'visibility' => 'all'],
            ],
            'is_active' => true,
        ]);

        return $productType;
    }

    private function ensureGrammages(ProductType $productType): void
    {
        $entries = $productType->availableGrammageEntries();
        $existing = collect($entries)->pluck('grammage')->all();
        $changed = false;

        foreach ([
            ['grammage' => 2500, 'carton_quantity' => 1, 'display_unit' => 'kg', 'packaging' => 'carton', 'visibility' => 'all'],
            ['grammage' => 1000, 'carton_quantity' => 1, 'display_unit' => 'kg', 'packaging' => 'carton', 'visibility' => 'all'],
        ] as $entry) {
            if (! in_array($entry['grammage'], $existing, true)) {
                $entries[] = $entry;
                $changed = true;
            }
        }

        if ($changed) {
            $productType->update(['available_grammages' => $entries]);
        }
    }
}
