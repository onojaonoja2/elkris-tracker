<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_list_items', function (Blueprint $table) {
            $table->decimal('wholesale_piece_price', 15, 2)->nullable()->after('carton_price');
            $table->decimal('wholesale_carton_price', 15, 2)->nullable()->after('wholesale_piece_price');
            $table->decimal('staff_piece_price', 15, 2)->nullable()->after('wholesale_carton_price');
            $table->decimal('staff_carton_price', 15, 2)->nullable()->after('staff_piece_price');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('price_tier', 20)->default('retail')->after('carton_price');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('price_tier');
        });

        Schema::table('price_list_items', function (Blueprint $table) {
            $table->dropColumn([
                'wholesale_piece_price',
                'wholesale_carton_price',
                'staff_piece_price',
                'staff_carton_price',
            ]);
        });
    }
};
