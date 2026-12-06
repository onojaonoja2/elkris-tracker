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
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('distributor_id')
                ->nullable()
                ->after('area_sales_manager_id')
                ->constrained('distributors')
                ->nullOnDelete();

            $table->foreignId('merchandiser_team_lead_id')
                ->nullable()
                ->after('distributor_id')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merchandiser_team_lead_id');
            $table->dropConstrainedForeignId('distributor_id');
        });
    }
};
