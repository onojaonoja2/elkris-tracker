<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('cartons')->nullable()->after('quantity');
            $table->unsignedInteger('pieces')->nullable()->after('cartons');
            $table->unsignedInteger('carton_quantity')->nullable()->after('pieces');
            $table->decimal('carton_price', 15, 2)->nullable()->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['cartons', 'pieces', 'carton_quantity', 'carton_price']);
        });
    }
};
