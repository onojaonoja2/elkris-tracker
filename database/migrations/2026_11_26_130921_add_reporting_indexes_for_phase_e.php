<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<int, array{0: string, 1: array<int, string>, 2: string}>
     */
    private array $indexes = [
        ['invoices', ['type', 'status', 'invoice_date'], 'invoices_type_status_invoice_date_index'],
        ['payment_vouchers', ['type', 'status', 'voucher_date'], 'payment_vouchers_type_status_voucher_date_index'],
        ['payroll_runs', ['status', 'period_end'], 'payroll_runs_status_period_end_index'],
        ['production_runs', ['production_date', 'status'], 'production_runs_production_date_status_index'],
        ['fixed_assets', ['status', 'acquisition_date'], 'fixed_assets_status_acquisition_date_index'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as [$table, $columns, $name]) {
            if (Schema::hasIndex($table, $name)) {
                continue;
            }

            Schema::table($table, function (Blueprint $table) use ($columns, $name): void {
                $table->index($columns, $name);
            });
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as [$table, $columns, $name]) {
            if (! Schema::hasIndex($table, $name)) {
                continue;
            }

            Schema::table($table, function (Blueprint $table) use ($name): void {
                $table->dropIndex($name);
            });
        }
    }
};
