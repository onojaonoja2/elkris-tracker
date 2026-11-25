<?php

namespace Database\Factories;

use App\Models\DeliveryRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryRun>
 */
class DeliveryRunFactory extends Factory
{
    protected $model = DeliveryRun::class;

    public function definition(): array
    {
        return [
            'run_date' => now()->toDateString(),
            'driver_id' => null,
            'vehicle_id' => null,
            'delivery_route_id' => null,
            'provider_name' => null,
            'status' => 'planned',
            'notes' => null,
            'created_by' => User::factory(),
            'dispatched_at' => null,
            'completed_at' => null,
            'cancelled_at' => null,
            'cancellation_reason' => null,
        ];
    }
}
