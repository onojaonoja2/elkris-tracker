<?php

namespace Database\Factories;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    public function definition(): array
    {
        return [
            'plate_number' => strtoupper(fake()->unique()->bothify('???-###??')),
            'type' => fake()->randomElement(['Truck', 'Van', 'Bike']),
            'capacity' => fake()->randomElement(['1 ton', '3 tons', '5 tons']),
            'is_active' => true,
            'notes' => null,
        ];
    }
}
