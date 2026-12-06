<?php

namespace App\Models;

use App\Enums\EmployeeStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class Employee extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'employee_number',
        'user_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'department',
        'job_title',
        'employment_date',
        'status',
        'basic_salary',
        'housing_allowance',
        'transport_allowance',
        'other_allowances',
        'pension_enabled',
        'nhf_enabled',
        'bank_name',
        'bank_account_number',
        'tax_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'employment_date' => 'date',
            'status' => EmployeeStatus::class,
            'basic_salary' => 'decimal:2',
            'housing_allowance' => 'decimal:2',
            'transport_allowance' => 'decimal:2',
            'other_allowances' => 'decimal:2',
            'pension_enabled' => 'boolean',
            'nhf_enabled' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', EmployeeStatus::Active->value);
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function grossSalary(): float
    {
        return round((float) $this->basic_salary + (float) $this->housing_allowance + (float) $this->transport_allowance + (float) $this->other_allowances, 2);
    }

    public function pensionableEarnings(): float
    {
        return round((float) $this->basic_salary + (float) $this->housing_allowance + (float) $this->transport_allowance, 2);
    }
}
