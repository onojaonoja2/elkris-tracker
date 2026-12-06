<?php

namespace Database\Factories;

use App\Models\DeliveryRoute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryRoute>
 */
class DeliveryRouteFactory extends Factory
{
    protected $model = DeliveryRoute::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->city().' Route',
            'origin_warehouse_id' => null,
            'destination_state_id' => null,
            'description' => null,
            'is_active' => true,
        ];
    }
}
