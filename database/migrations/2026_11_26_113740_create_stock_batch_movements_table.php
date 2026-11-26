<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_batch_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_batch_id')->nullable()->constrained('stock_batches')->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->foreignId('product_type_id')->constrained('product_types');
            $table->unsignedInteger('grammage');
            $table->string('batch_number')->nullable();
            $table->string('movement_type');
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_cost', 15, 4)->default(0);
            $table->decimal('total_cost', 15, 2)->default(0);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reason')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['reference_type', 'reference_id'], 'sbm_ref_index');
            $table->index(['warehouse_id', 'product_type_id', 'grammage'], 'sbm_wh_product_grammage_index');
            $table->index(['movement_type', 'occurred_at'], 'sbm_type_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_batch_movements');
    }
};
