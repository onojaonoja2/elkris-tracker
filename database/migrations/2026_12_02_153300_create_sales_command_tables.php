<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_regions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('code', 20)->unique();
            $table->timestamps();
        });

        $northId = DB::table('sales_regions')->insertGetId([
            'name' => 'North',
            'code' => 'NORTH',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $southId = DB::table('sales_regions')->insertGetId([
            'name' => 'South',
            'code' => 'SOUTH',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('states', function (Blueprint $table) {
            $table->foreignId('sales_region_id')
                ->nullable()
                ->after('region_id')
                ->constrained('sales_regions')
                ->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('supervisor_scope', 20)->nullable()->after('role');
            $table->foreignId('sales_region_id')
                ->nullable()
                ->after('state_id')
                ->constrained('sales_regions')
                ->nullOnDelete();
            $table->foreignId('regional_manager_id')
                ->nullable()
                ->after('sales_region_id')
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('area_sales_manager_id')
                ->nullable()
                ->after('regional_manager_id')
                ->constrained('users')
                ->nullOnDelete();
        });

        Schema::create('area_sales_manager_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_sales_manager_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('state_id')->constrained('states')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['area_sales_manager_id', 'state_id']);
        });

        Schema::create('sales_targets', function (Blueprint $table) {
            $table->id();
            $table->string('scope_type', 20);
            $table->foreignId('sales_region_id')->nullable()->constrained('sales_regions')->nullOnDelete();
            $table->foreignId('state_id')->nullable()->constrained('states')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('period_type', 20)->default('monthly');
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('target_amount', 15, 2)->default(0);
            $table->decimal('target_units', 15, 2)->nullable();
            $table->string('status', 20)->default('active');
            $table->boolean('is_master_target')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('supersedes_target_id')->nullable()->constrained('sales_targets')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['scope_type', 'period_start', 'period_end', 'status']);
            $table->index(['sales_region_id', 'period_start', 'period_end']);
            $table->index(['state_id', 'period_start', 'period_end']);
            $table->index(['user_id', 'period_start', 'period_end']);
        });

        Schema::table('sales_records', function (Blueprint $table) {
            $table->foreignId('sales_region_id')
                ->nullable()
                ->after('agent_id')
                ->constrained('sales_regions')
                ->nullOnDelete();
            $table->foreignId('state_id')
                ->nullable()
                ->after('sales_region_id')
                ->constrained('states')
                ->nullOnDelete();
            $table->foreignId('area_sales_manager_id')
                ->nullable()
                ->after('state_id')
                ->constrained('users')
                ->nullOnDelete();
        });

        $this->mapExistingStates($northId, $southId);
        $this->backfillSupervisorScopes();
        $this->backfillSalesRecordAttribution();
    }

    public function down(): void
    {
        Schema::table('sales_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('area_sales_manager_id');
            $table->dropConstrainedForeignId('state_id');
            $table->dropConstrainedForeignId('sales_region_id');
        });

        Schema::dropIfExists('sales_targets');
        Schema::dropIfExists('area_sales_manager_states');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('area_sales_manager_id');
            $table->dropConstrainedForeignId('regional_manager_id');
            $table->dropConstrainedForeignId('sales_region_id');
            $table->dropColumn('supervisor_scope');
        });

        Schema::table('states', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_region_id');
        });

        Schema::dropIfExists('sales_regions');
    }

    private function mapExistingStates(int $northId, int $southId): void
    {
        $northCodes = ['NC', 'NE', 'NW'];

        DB::table('states')
            ->join('regions', 'states.region_id', '=', 'regions.id')
            ->select('states.id', 'regions.code')
            ->orderBy('states.id')
            ->get()
            ->each(function (object $state) use ($northCodes, $northId, $southId): void {
                DB::table('states')
                    ->where('id', $state->id)
                    ->update([
                        'sales_region_id' => in_array($state->code, $northCodes, true) ? $northId : $southId,
                    ]);
            });
    }

    private function backfillSupervisorScopes(): void
    {
        DB::table('users')
            ->where('role', 'supervisor')
            ->whereNull('supervisor_scope')
            ->update(['supervisor_scope' => 'national']);
    }

    private function backfillSalesRecordAttribution(): void
    {
        DB::table('sales_records')
            ->whereNotNull('agent_id')
            ->orderBy('id')
            ->chunkById(200, function ($records): void {
                $agentIds = $records->pluck('agent_id')->filter()->unique()->values();
                $agents = DB::table('users')
                    ->leftJoin('lgas', 'users.lga_id', '=', 'lgas.id')
                    ->select(
                        'users.id',
                        'users.state_id',
                        'users.area_sales_manager_id',
                        'lgas.state_id as lga_state_id',
                    )
                    ->whereIn('users.id', $agentIds)
                    ->get()
                    ->keyBy('id');

                $stateIds = $agents
                    ->map(fn (object $agent): ?int => $agent->state_id ?? $agent->lga_state_id)
                    ->filter()
                    ->unique()
                    ->values();

                $regionsByState = DB::table('states')
                    ->whereIn('id', $stateIds)
                    ->pluck('sales_region_id', 'id');

                foreach ($records as $record) {
                    $agent = $agents->get($record->agent_id);

                    if (! $agent) {
                        continue;
                    }

                    $stateId = $agent->state_id ?? $agent->lga_state_id;

                    DB::table('sales_records')
                        ->where('id', $record->id)
                        ->update([
                            'state_id' => $stateId,
                            'sales_region_id' => $stateId ? $regionsByState->get($stateId) : null,
                            'area_sales_manager_id' => $agent->area_sales_manager_id,
                        ]);
                }
            });
    }
};
