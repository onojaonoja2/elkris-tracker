<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $productTypes = DB::table('product_types')->get();

        foreach ($productTypes as $productType) {
            $grammages = is_string($productType->available_grammages)
                ? json_decode($productType->available_grammages, true)
                : $productType->available_grammages;

            $updated = collect($grammages ?? [])
                ->map(function (mixed $entry): array {
                    if (is_array($entry)) {
                        return array_merge($entry, [
                            'grammage' => (int) ($entry['grammage'] ?? $entry['weight'] ?? 0),
                            'visibility' => $entry['visibility'] ?? 'all',
                        ]);
                    }

                    return [
                        'grammage' => (int) $entry,
                        'visibility' => 'all',
                    ];
                })
                ->all();

            DB::table('product_types')
                ->where('id', $productType->id)
                ->update(['available_grammages' => json_encode($updated)]);
        }
    }

    public function down(): void
    {
        $productTypes = DB::table('product_types')->get();

        foreach ($productTypes as $productType) {
            $grammages = is_string($productType->available_grammages)
                ? json_decode($productType->available_grammages, true)
                : $productType->available_grammages;

            $updated = collect($grammages ?? [])
                ->map(function (mixed $entry): mixed {
                    if (is_array($entry)) {
                        unset($entry['visibility']);

                        return $entry;
                    }

                    return $entry;
                })
                ->all();

            DB::table('product_types')
                ->where('id', $productType->id)
                ->update(['available_grammages' => json_encode($updated)]);
        }
    }
};
