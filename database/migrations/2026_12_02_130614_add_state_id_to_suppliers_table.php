<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->foreignId('state_id')
                ->nullable()
                ->after('state')
                ->constrained('states')
                ->nullOnDelete();
        });

        DB::table('suppliers')
            ->whereNotNull('state')
            ->where('state', '<>', '')
            ->orderBy('id')
            ->get()
            ->each(function (object $supplier): void {
                $stateName = trim((string) $supplier->state);
                $stateName = preg_replace('/\s+state$/i', '', $stateName) ?? $stateName;

                $stateId = DB::table('states')
                    ->whereRaw('LOWER(name) = ?', [strtolower($stateName)])
                    ->value('id');

                if ($stateId !== null) {
                    DB::table('suppliers')
                        ->where('id', $supplier->id)
                        ->update(['state_id' => $stateId]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('state_id');
        });
    }
};
