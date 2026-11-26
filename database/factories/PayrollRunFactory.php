<?php

namespace Database\Factories;

use App\Enums\PayrollRunStatus;
use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollRun>
 */
class PayrollRunFactory extends Factory
{
    protected $model = PayrollRun::class;

    public function definition(): array
    {
        return [
            'reference' => 'PAY-'.$this->faker->unique()->numerify('######'),
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'pay_date' => now()->endOfMonth()->toDateString(),
            'status' => PayrollRunStatus::Draft,
            'gross_total' => 0,
            'paye_total' => 0,
            'pension_employee_total' => 0,
            'pension_employer_total' => 0,
            'nhf_total' => 0,
            'nsitf_total' => 0,
            'itf_total' => 0,
            'other_deductions_total' => 0,
            'net_total' => 0,
            'created_by' => User::factory(),
        ];
    }

    public function calculated(): self
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PayrollRunStatus::Calculated,
        ]);
    }

    public function approved(): self
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PayrollRunStatus::Approved,
            'approved_by' => User::factory(),
            'approved_at' => now(),
        ]);
    }
}
