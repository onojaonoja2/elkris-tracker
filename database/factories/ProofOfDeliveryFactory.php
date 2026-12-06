<?php

namespace Database\Factories;

use App\Models\DeliveryStop;
use App\Models\ProofOfDelivery;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProofOfDelivery>
 */
class ProofOfDeliveryFactory extends Factory
{
    protected $model = ProofOfDelivery::class;

    public function definition(): array
    {
        return [
            'delivery_stop_id' => DeliveryStop::factory(),
            'file_path' => 'delivery-proofs/'.fake()->uuid().'.jpg',
            'original_name' => 'pod.jpg',
            'received_by_name' => fake()->name(),
            'notes' => null,
            'captured_by' => User::factory(),
            'captured_at' => now(),
        ];
    }
}
