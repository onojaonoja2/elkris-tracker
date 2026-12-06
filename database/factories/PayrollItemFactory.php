<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollItem>
 */
class PayrollItemFactory extends Factory
{
    protected $model = PayrollItem::class;

    public function definition(): array
    {
        return [
            'payroll_run_id' => PayrollRun::factory(),
            'employee_id' => Employee::factory(),
            'employee_number' => 'EMP-'.$this->faker->unique()->numerify('####'),
            'employee_name' => $this->faker->name(),
            'department' => $this->faker->randomElement(['Finance', 'Sales', 'Operations']),
            'gross_salary' => 470_000,
            'basic_salary' => 300_000,
            'housing_allowance' => 100_000,
            'transport_allowance' => 50_000,
            'other_allowances' => 20_000,
            'pension_employee' => 36_000,
            'pension_employer' => 45_000,
            'paye' => 25_000,
            'nhf' => 7_500,
            'nsitf' => 4_700,
            'itf' => 4_700,
            'other_deductions' => 0,
            'net_pay' => 401_500,
        ];
    }
}
