<?php

namespace Database\Factories;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    public function definition(): array
    {
        return [
            'employee_number' => 'EMP-'.$this->faker->unique()->numerify('####'),
            'first_name' => $this->faker->firstName(),
            'last_name' => $this->faker->lastName(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $this->faker->numerify('080########'),
            'department' => $this->faker->randomElement(['Finance', 'Sales', 'Operations', 'Production', 'Warehouse']),
            'job_title' => $this->faker->jobTitle(),
            'employment_date' => $this->faker->dateTimeBetween('-5 years', 'now')->format('Y-m-d'),
            'status' => EmployeeStatus::Active,
            'basic_salary' => 300_000,
            'housing_allowance' => 100_000,
            'transport_allowance' => 50_000,
            'other_allowances' => 20_000,
            'pension_enabled' => true,
            'nhf_enabled' => true,
            'bank_name' => $this->faker->randomElement(['Access Bank', 'GTBank', 'Zenith Bank', 'First Bank']),
            'bank_account_number' => $this->faker->numerify('##########'),
            'tax_id' => $this->faker->numerify('TIN-########'),
            'notes' => null,
        ];
    }

    public function inactive(): self
    {
        return $this->state(fn (array $attributes): array => [
            'status' => EmployeeStatus::Inactive,
        ]);
    }
}
