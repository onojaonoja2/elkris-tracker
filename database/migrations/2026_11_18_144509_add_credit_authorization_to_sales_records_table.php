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
            $table->string('credit_authorization_path')->nullable()->after('receipt_original_name');
            $table->string('credit_authorization_original_name')->nullable()->after('credit_authorization_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales_records', function (Blueprint $table) {
            $table->dropColumn(['credit_authorization_path', 'credit_authorization_original_name']);
        });
    }
};
