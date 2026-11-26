<?php

namespace Database\Factories;

use App\Enums\DepreciationMethod;
use App\Enums\FixedAssetStatus;
use App\Models\FixedAsset;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FixedAsset>
 */
class FixedAssetFactory extends Factory
{
    protected $model = FixedAsset::class;

    public function definition(): array
    {
        $cost = $this->faker->randomFloat(2, 50_000, 5_000_000);

        return [
            'code' => 'FA-'.$this->faker->unique()->numerify('#####'),
            'name' => $this->faker->words(3, true),
            'category' => $this->faker->randomElement(['Plant & Machinery', 'Motor Vehicle', 'Furniture & Fittings', 'IT Equipment']),
            'acquisition_date' => $this->faker->dateTimeBetween('-5 years', 'now')->format('Y-m-d'),
            'cost' => $cost,
            'residual_value' => round($cost * 0.1, 2),
            'useful_life_months' => 60,
            'depreciation_method' => DepreciationMethod::StraightLine,
            'depreciation_rate' => null,
            'accumulated_depreciation' => 0,
            'status' => FixedAssetStatus::Active,
            'location' => $this->faker->city(),
            'serial_number' => $this->faker->bothify('SN-####-????'),
            'custodian_id' => User::factory(),
            'notes' => $this->faker->optional()->sentence(),
            'created_by' => User::factory(),
        ];
    }

    public function reducingBalance(float $rate = 20): self
    {
        return $this->state(fn (array $attributes): array => [
            'depreciation_method' => DepreciationMethod::ReducingBalance,
            'depreciation_rate' => $rate,
        ]);
    }

    public function disposed(): self
    {
        return $this->state(fn (array $attributes): array => [
            'status' => FixedAssetStatus::Disposed,
            'disposal_date' => now()->subMonth()->toDateString(),
            'disposal_proceeds' => round((float) $attributes['cost'] * 0.4, 2),
        ]);
    }
}
