<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('customer_id')->constrained('suppliers')->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->after('sales_record_id')->constrained('purchase_orders')->nullOnDelete();
            $table->foreignId('goods_receipt_note_id')->nullable()->after('purchase_order_id')->constrained('goods_receipt_notes')->nullOnDelete();
            $table->string('supplier_invoice_number')->nullable()->after('number');
            $table->string('match_status')->default('unmatched')->after('status');
            $table->timestamp('matched_at')->nullable()->after('match_status');
            $table->foreignId('matched_by')->nullable()->after('matched_at')->constrained('users')->nullOnDelete();
            $table->text('match_notes')->nullable()->after('matched_by');

            $table->index(['supplier_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['supplier_id']);
            $table->dropForeign(['purchase_order_id']);
            $table->dropForeign(['goods_receipt_note_id']);
            $table->dropForeign(['matched_by']);
            $table->dropColumn([
                'supplier_id',
                'purchase_order_id',
                'goods_receipt_note_id',
                'supplier_invoice_number',
                'match_status',
                'matched_at',
                'matched_by',
                'match_notes',
            ]);
        });
    }
};
