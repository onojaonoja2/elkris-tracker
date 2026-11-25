<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_type_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('grammage');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('carton_price', 15, 2)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(
                ['price_list_id', 'product_type_id', 'grammage', 'effective_from'],
                'price_list_items_unique_price'
            );
            $table->index(['product_type_id', 'grammage'], 'price_list_items_product_weight_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_list_items');
    }
};
