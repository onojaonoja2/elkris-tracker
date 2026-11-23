<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('damaged_stock_returns', function (Blueprint $table) {
            $table->string('source')->default('agent_return')->after('status');
            $table->uuid('damage_batch_id')->nullable()->after('source');
            $table->index('damage_batch_id');
        });
    }

    public function down(): void
    {
        Schema::table('damaged_stock_returns', function (Blueprint $table) {
            $table->dropIndex(['damage_batch_id']);
            $table->dropColumn(['source', 'damage_batch_id']);
        });
    }
};
