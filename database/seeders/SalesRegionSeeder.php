<?php

namespace Database\Seeders;

use App\Models\SalesRegion;
use App\Models\State;
use Illuminate\Database\Seeder;

class SalesRegionSeeder extends Seeder
{
    public function run(): void
    {
        $north = SalesRegion::firstOrCreate(
            ['code' => 'NORTH'],
            ['name' => 'North'],
        );

        $south = SalesRegion::firstOrCreate(
            ['code' => 'SOUTH'],
            ['name' => 'South'],
        );

        $northCodes = ['NC', 'NE', 'NW'];

        State::query()
            ->with('region')
            ->whereNull('sales_region_id')
            ->each(function (State $state) use ($north, $south, $northCodes): void {
                $state->update([
                    'sales_region_id' => in_array($state->region?->code, $northCodes, true)
                        ? $north->id
                        : $south->id,
                ]);
            });
    }
}
