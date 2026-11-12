<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->where('role', 'community_sales_representative')
            ->whereNotNull('portfolio_agent_id')
            ->orderBy('id')
            ->chunkById(100, function ($csrs): void {
                $leadIds = DB::table('users')
                    ->whereIn('id', $csrs->pluck('portfolio_agent_id')->unique()->all())
                    ->where('role', 'lead')
                    ->pluck('id')
                    ->flip();

                foreach ($csrs as $csr) {
                    if (! $leadIds->has($csr->portfolio_agent_id)) {
                        continue;
                    }

                    $updates = ['portfolio_agent_id' => null];

                    if ($csr->lead_id === null) {
                        $updates['lead_id'] = $csr->portfolio_agent_id;
                    }

                    DB::table('users')
                        ->where('id', $csr->id)
                        ->update($updates);
                }
            });
    }

    public function down(): void
    {
        //
    }
};
