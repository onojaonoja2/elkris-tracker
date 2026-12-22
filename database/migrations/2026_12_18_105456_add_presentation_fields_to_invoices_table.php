<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('agent_number')->nullable()->after('notes');
            $table->string('office_key')->nullable()->after('agent_number');
            $table->string('office_name')->nullable()->after('office_key');
            $table->text('office_address')->nullable()->after('office_name');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn([
                'agent_number',
                'office_key',
                'office_name',
                'office_address',
            ]);
        });
    }
};
