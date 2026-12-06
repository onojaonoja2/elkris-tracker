<?php

namespace Database\Factories;

use App\Models\DeliveryRun;
use App\Models\DeliveryStop;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryStop>
 */
class DeliveryStopFactory extends Factory
{
    protected $model = DeliveryStop::class;

    public function definition(): array
    {
        return [
            'delivery_run_id' => DeliveryRun::factory(),
            'sequence' => 1,
            'deliverable_type' => Order::class,
            'deliverable_id' => Order::factory(),
            'status' => 'pending',
            'recipient_name' => null,
            'delivered_at' => null,
            'failure_reason' => null,
            'notes' => null,
        ];
    }
}
