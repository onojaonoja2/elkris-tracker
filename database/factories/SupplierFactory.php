<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    public function definition(): array
    {
        return [
            'code' => 'SUP-'.fake()->unique()->numerify('######'),
            'name' => fake()->company(),
            'contact_person' => fake()->name(),
            'phone' => fake()->numerify('080########'),
            'email' => fake()->unique()->companyEmail(),
            'address' => fake()->address(),
            'city' => 'Lagos',
            'state' => 'Lagos',
            'country' => 'Nigeria',
            'tax_id' => fake()->numerify('TIN-########'),
            'payment_terms_days' => 30,
            'is_active' => true,
            'notes' => null,
        ];
    }
}
