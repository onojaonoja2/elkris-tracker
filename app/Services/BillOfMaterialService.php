<?php

namespace App\Services;

use App\Models\BillOfMaterial;
use App\Models\BillOfMaterialItem;
use App\Models\RawMaterial;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillOfMaterialService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): BillOfMaterial
    {
        $items = self::normaliseItems($data['items'] ?? []);

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one raw material to the bill of materials.',
            ]);
        }

        return DB::transaction(function () use ($data, $actor, $items): BillOfMaterial {
            $bom = BillOfMaterial::create([
                'code' => $data['code'] ?? DocumentNumberService::next('bill_of_material'),
                'name' => $data['name'],
                'product_type_id' => $data['product_type_id'],
                'grammage' => (int) $data['grammage'],
                'output_quantity' => max(0.0001, (float) ($data['output_quantity'] ?? 1)),
                'output_unit' => $data['output_unit'] ?? 'units',
                'labor_cost' => max(0, (float) ($data['labor_cost'] ?? 0)),
                'overhead_cost' => max(0, (float) ($data['overhead_cost'] ?? 0)),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            foreach ($items as $item) {
                $bom->items()->create($item);
            }

            return $bom->fresh('items.rawMaterial');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function update(BillOfMaterial $bom, array $data, User $actor): BillOfMaterial
    {
        $items = self::normaliseItems($data['items'] ?? []);

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one raw material to the bill of materials.',
            ]);
        }

        return DB::transaction(function () use ($bom, $data, $items): BillOfMaterial {
            $bom->update([
                'name' => $data['name'] ?? $bom->name,
                'product_type_id' => $data['product_type_id'] ?? $bom->product_type_id,
                'grammage' => (int) ($data['grammage'] ?? $bom->grammage),
                'output_quantity' => max(0.0001, (float) ($data['output_quantity'] ?? $bom->output_quantity)),
                'output_unit' => $data['output_unit'] ?? $bom->output_unit,
                'labor_cost' => max(0, (float) ($data['labor_cost'] ?? $bom->labor_cost)),
                'overhead_cost' => max(0, (float) ($data['overhead_cost'] ?? $bom->overhead_cost)),
                'is_active' => (bool) ($data['is_active'] ?? $bom->is_active),
                'notes' => $data['notes'] ?? $bom->notes,
            ]);

            $bom->items()->delete();

            foreach ($items as $item) {
                $bom->items()->create($item);
            }

            return $bom->fresh('items.rawMaterial');
        });
    }

    /**
     * @return array<int, array{raw_material_id: int, quantity_used: float}>
     */
    public static function materialsForRun(BillOfMaterial $bom, float $finishedQuantity): array
    {
        $bom->loadMissing('items');
        $scale = $bom->output_quantity > 0 ? ($finishedQuantity / (float) $bom->output_quantity) : 0;

        return $bom->items->map(fn (BillOfMaterialItem $item): array => [
            'raw_material_id' => $item->raw_material_id,
            'quantity_used' => round($item->extendedQuantity() * $scale, 4),
        ])->all();
    }

    /**
     * @return array{standard_material: float, standard_total: float, labor: float, overhead: float}
     */
    public static function standardCostsForRun(BillOfMaterial $bom, float $finishedQuantity): array
    {
        $bom->loadMissing('items');
        $scale = $bom->output_quantity > 0 ? ($finishedQuantity / (float) $bom->output_quantity) : 0;
        $material = round((float) $bom->items->sum(fn (BillOfMaterialItem $item): float => $item->extendedQuantity() * (float) $item->unit_cost) * $scale, 2);
        $labor = round((float) $bom->labor_cost * $scale, 2);
        $overhead = round((float) $bom->overhead_cost * $scale, 2);

        return [
            'standard_material' => $material,
            'standard_total' => round($material + $labor + $overhead, 2),
            'labor' => $labor,
            'overhead' => $overhead,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private static function normaliseItems(array $items): array
    {
        $normalised = [];

        foreach ($items as $item) {
            $rawMaterialId = (int) ($item['raw_material_id'] ?? 0);
            $quantity = max(0, (float) ($item['quantity'] ?? 0));

            if ($rawMaterialId <= 0 || $quantity <= 0) {
                continue;
            }

            $rawMaterial = RawMaterial::query()->find($rawMaterialId);
            $unitCost = (float) ($item['unit_cost'] ?? $rawMaterial?->unit_cost ?? 0);

            $normalised[] = [
                'raw_material_id' => $rawMaterialId,
                'quantity' => $quantity,
                'wastage_percent' => max(0, (float) ($item['wastage_percent'] ?? 0)),
                'unit_cost' => max(0, $unitCost),
            ];
        }

        return $normalised;
    }
}
