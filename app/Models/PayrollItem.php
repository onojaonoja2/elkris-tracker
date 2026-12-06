<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class PayrollItem extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'payroll_run_id',
        'employee_id',
        'employee_number',
        'employee_name',
        'department',
        'gross_salary',
        'basic_salary',
        'housing_allowance',
        'transport_allowance',
        'other_allowances',
        'pension_employee',
        'pension_employer',
        'paye',
        'nhf',
        'nsitf',
        'itf',
        'other_deductions',
        'net_pay',
    ];

    protected function casts(): array
    {
        return [
            'gross_salary' => 'decimal:2',
            'basic_salary' => 'decimal:2',
            'housing_allowance' => 'decimal:2',
            'transport_allowance' => 'decimal:2',
            'other_allowances' => 'decimal:2',
            'pension_employee' => 'decimal:2',
            'pension_employer' => 'decimal:2',
            'paye' => 'decimal:2',
            'nhf' => 'decimal:2',
            'nsitf' => 'decimal:2',
            'itf' => 'decimal:2',
            'other_deductions' => 'decimal:2',
            'net_pay' => 'decimal:2',
        ];
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
