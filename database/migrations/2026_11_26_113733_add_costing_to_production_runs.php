<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_runs', function (Blueprint $table) {
            $table->foreignId('bill_of_material_id')->nullable()->after('product_type_id')->constrained('bill_of_materials')->nullOnDelete();
            $table->string('work_order_number')->nullable()->unique()->after('bill_of_material_id');
            $table->decimal('planned_output_quantity', 15, 4)->default(0)->after('finished_quantity');
            $table->decimal('standard_cost', 15, 2)->default(0)->after('planned_output_quantity');
            $table->decimal('actual_material_cost', 15, 2)->default(0)->after('standard_cost');
            $table->decimal('labor_cost', 15, 2)->default(0)->after('actual_material_cost');
            $table->decimal('overhead_cost', 15, 2)->default(0)->after('labor_cost');
            $table->decimal('total_cost', 15, 2)->default(0)->after('overhead_cost');
            $table->decimal('variance', 15, 2)->default(0)->after('total_cost');
            $table->foreignId('wip_journal_entry_id')->nullable()->after('variance')->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('completion_journal_entry_id')->nullable()->after('wip_journal_entry_id')->constrained('journal_entries')->nullOnDelete();
            $table->timestamp('wip_posted_at')->nullable()->after('completion_journal_entry_id');
            $table->timestamp('completed_at')->nullable()->after('wip_posted_at');
        });
    }

    public function down(): void
    {
        Schema::table('production_runs', function (Blueprint $table) {
            $table->dropForeign(['bill_of_material_id']);
            $table->dropForeign(['wip_journal_entry_id']);
            $table->dropForeign(['completion_journal_entry_id']);
            $table->dropColumn([
                'bill_of_material_id',
                'work_order_number',
                'planned_output_quantity',
                'standard_cost',
                'actual_material_cost',
                'labor_cost',
                'overhead_cost',
                'total_cost',
                'variance',
                'wip_journal_entry_id',
                'completion_journal_entry_id',
                'wip_posted_at',
                'completed_at',
            ]);
        });
    }
};
