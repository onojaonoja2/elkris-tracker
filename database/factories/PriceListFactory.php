<?php

namespace Database\Factories;

use App\Models\PriceList;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceList>
 */
class PriceListFactory extends Factory
{
    protected $model = PriceList::class;

    public function definition(): array
    {
        return [
            'name' => 'Retail Trade',
            'code' => 'retail-'.fake()->unique()->numerify('####'),
            'currency' => 'NGN',
            'is_default' => false,
            'is_active' => true,
            'notes' => null,
        ];
    }

    public function default(): static
    {
        return $this->state(fn (): array => [
            'is_default' => true,
        ]);
    }
}
