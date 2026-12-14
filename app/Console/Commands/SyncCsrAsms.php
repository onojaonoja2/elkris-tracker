<?php

namespace App\Console\Commands;

use App\Services\CsrAsmAssignmentService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('csrs:sync-asms')]
#[Description('Assign unassigned or invalid CSRs to the active ASM covering their state when unambiguous.')]
class SyncCsrAsms extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $changed = CsrAsmAssignmentService::syncAll();

        $this->info("Updated {$changed} CSR ASM assignment(s).");

        return self::SUCCESS;
    }
}
