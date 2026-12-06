<?php

namespace Database\Factories;

use App\Models\AssetDepreciation;
use App\Models\FixedAsset;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssetDepreciation>
 */
class AssetDepreciationFactory extends Factory
{
    protected $model = AssetDepreciation::class;

    public function definition(): array
    {
        $amount = $this->faker->randomFloat(2, 1_000, 50_000);

        return [
            'fixed_asset_id' => FixedAsset::factory(),
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'amount' => $amount,
            'accumulated_after' => $amount,
            'created_by' => User::factory(),
            'posted_at' => null,
        ];
    }
}
