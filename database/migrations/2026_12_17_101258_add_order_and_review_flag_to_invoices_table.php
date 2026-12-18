<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('order_id')
                ->nullable()
                ->unique()
                ->after('sales_record_id')
                ->constrained('orders')
                ->nullOnDelete();

            $table->foreignId('flagged_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->timestamp('flagged_at')->nullable()->after('flagged_by');
            $table->text('flag_reason')->nullable()->after('flagged_at');
            $table->foreignId('flag_resolved_by')->nullable()->after('flag_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('flag_resolved_at')->nullable()->after('flag_resolved_by');
            $table->text('flag_resolution_notes')->nullable()->after('flag_resolved_at');

            $table->index('flagged_at');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['flagged_at']);
            $table->dropConstrainedForeignId('flag_resolved_by');
            $table->dropConstrainedForeignId('flagged_by');
            $table->dropConstrainedForeignId('order_id');
            $table->dropColumn([
                'flagged_at',
                'flag_reason',
                'flag_resolved_at',
                'flag_resolution_notes',
            ]);
        });
    }
};
