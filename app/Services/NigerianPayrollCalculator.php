<?php

namespace App\Services;

use App\Models\Employee;

class NigerianPayrollCalculator
{
    /**
     * @return array<string, float>
     */
    public static function calculate(Employee $employee, float $otherDeductions = 0): array
    {
        $gross = $employee->grossSalary();
        $pensionable = $employee->pensionableEarnings();
        $pensionEmployee = $employee->pension_enabled ? round($pensionable * 0.08, 2) : 0.0;
        $pensionEmployer = $employee->pension_enabled ? round($pensionable * 0.10, 2) : 0.0;
        $nhf = $employee->nhf_enabled ? round((float) $employee->basic_salary * 0.025, 2) : 0.0;

        $annualGross = $gross * 12;
        $annualPension = $pensionEmployee * 12;
        $annualNhf = $nhf * 12;
        $cra = max(200000, $annualGross * 0.01) + ($annualGross * 0.20);
        $taxable = max(0, $annualGross - $cra - $annualPension - $annualNhf);
        $annualPaye = self::payeOn($taxable);
        $paye = round($annualPaye / 12, 2);

        $nsitf = round($gross * 0.01, 2);
        $itf = round($gross * 0.01, 2);
        $otherDeductions = max(0, round($otherDeductions, 2));
        $net = max(0, round($gross - $pensionEmployee - $nhf - $paye - $otherDeductions, 2));

        return [
            'gross_salary' => round($gross, 2),
            'basic_salary' => round((float) $employee->basic_salary, 2),
            'housing_allowance' => round((float) $employee->housing_allowance, 2),
            'transport_allowance' => round((float) $employee->transport_allowance, 2),
            'other_allowances' => round((float) $employee->other_allowances, 2),
            'pension_employee' => $pensionEmployee,
            'pension_employer' => $pensionEmployer,
            'paye' => $paye,
            'nhf' => $nhf,
            'nsitf' => $nsitf,
            'itf' => $itf,
            'other_deductions' => $otherDeductions,
            'net_pay' => $net,
        ];
    }

    public static function payeOn(float $annualTaxable): float
    {
        $bands = [
            [300000, 0.07],
            [300000, 0.11],
            [500000, 0.15],
            [500000, 0.19],
            [1600000, 0.21],
            [PHP_FLOAT_MAX, 0.24],
        ];

        $remaining = max(0, $annualTaxable);
        $tax = 0.0;

        foreach ($bands as [$width, $rate]) {
            if ($remaining <= 0) {
                break;
            }

            $portion = min($remaining, $width);
            $tax += $portion * $rate;
            $remaining -= $portion;
        }

        return round($tax, 2);
    }
}
