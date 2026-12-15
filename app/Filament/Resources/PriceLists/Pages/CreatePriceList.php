<?php

namespace App\Filament\Resources\PriceLists\Pages;

use App\Filament\Resources\PriceLists\PriceListResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreatePriceList extends CreateRecord
{
    protected static string $resource = PriceListResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $items = $data['items'] ?? [];

        unset($data['items']);

        return DB::transaction(function () use ($data, $items): Model {
            $record = parent::handleRecordCreation($data);

            foreach ($items as $item) {
                if (! is_array($item)
                    || blank($item['product_type_id'] ?? null)
                    || blank($item['grammage'] ?? null)) {
                    continue;
                }

                $record->items()->create([
                    'product_type_id' => (int) $item['product_type_id'],
                    'grammage' => (int) $item['grammage'],
                    'unit_price' => $item['unit_price'] ?? null,
                    'carton_price' => $item['carton_price'] ?? null,
                    'wholesale_piece_price' => $item['wholesale_piece_price'] ?? null,
                    'wholesale_carton_price' => $item['wholesale_carton_price'] ?? null,
                    'staff_piece_price' => $item['staff_piece_price'] ?? null,
                    'staff_carton_price' => $item['staff_carton_price'] ?? null,
                    'effective_from' => $item['effective_from'] ?? now()->toDateString(),
                    'effective_to' => $item['effective_to'] ?? null,
                    'is_active' => $item['is_active'] ?? true,
                    'notes' => $item['notes'] ?? null,
                ]);
            }

            return $record;
        });
    }
}
