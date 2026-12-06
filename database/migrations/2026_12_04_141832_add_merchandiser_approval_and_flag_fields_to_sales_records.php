<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sales_records', function (Blueprint $table) {
            $table->foreignId('field_approved_by')
                ->nullable()
                ->after('supervisor_verified_by')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('field_approved_at')->nullable()->after('field_approved_by');
            $table->string('field_approval_role', 50)->nullable()->after('field_approved_at');

            $table->foreignId('accountant_flagged_by')
                ->nullable()
                ->after('field_approval_role')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('accountant_flagged_at')->nullable()->after('accountant_flagged_by');
            $table->text('accountant_flag_reason')->nullable()->after('accountant_flagged_at');
            $table->foreignId('accountant_flag_resolved_by')
                ->nullable()
                ->after('accountant_flag_reason')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('accountant_flag_resolved_at')->nullable()->after('accountant_flag_resolved_by');
            $table->text('accountant_flag_resolution_notes')->nullable()->after('accountant_flag_resolved_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('accountant_flag_resolved_by');
            $table->dropConstrainedForeignId('accountant_flagged_by');
            $table->dropConstrainedForeignId('field_approved_by');

            $table->dropColumn([
                'field_approved_at',
                'field_approval_role',
                'accountant_flagged_at',
                'accountant_flag_reason',
                'accountant_flag_resolved_at',
                'accountant_flag_resolution_notes',
            ]);
        });
    }
};
