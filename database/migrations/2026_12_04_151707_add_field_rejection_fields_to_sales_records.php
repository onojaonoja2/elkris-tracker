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
            $table->foreignId('field_rejected_by')
                ->nullable()
                ->after('field_approval_role')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('field_rejected_at')->nullable()->after('field_rejected_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('field_rejected_by');
            $table->dropColumn('field_rejected_at');
        });
    }
};
