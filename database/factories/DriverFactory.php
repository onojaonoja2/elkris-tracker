<?php

namespace Database\Factories;

use App\Models\Driver;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Driver>
 */
class DriverFactory extends Factory
{
    protected $model = Driver::class;

    public function definition(): array
    {
        return [
            'user_id' => null,
            'name' => fake()->name(),
            'phone' => fake()->numerify('080########'),
            'license_number' => strtoupper(fake()->bothify('LIC-####??')),
            'is_active' => true,
            'notes' => null,
        ];
    }
}
