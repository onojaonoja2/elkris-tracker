<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\CreditCollection;
use App\Models\SalesRecord;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\InvoiceService;
use App\Services\PaymentVoucherService;
use Illuminate\Console\Command;

class BackfillFinancePostings extends Command
{
    protected $signature = 'finance:backfill
        {--actor= : User ID to record as the posting user}
        {--dry-run : Count the records without posting them}';

    protected $description = 'Create and post invoices and receipt vouchers for existing approved sales and collections';

    public function handle(): int
    {
        if (! AccountingService::configured()) {
            $this->error('The chart of accounts is not configured. Seed the finance accounts first.');

            return self::FAILURE;
        }

        $actorId = $this->option('actor');
        $actor = $actorId
            ? User::query()->find($actorId)
            : User::query()->whereIn('role', UserRole::financeViewers())->orderBy('id')->first();

        if (! $actor) {
            $this->error('No finance user was found. Pass --actor with a valid user ID.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $invoices = 0;
        $vouchers = 0;

        SalesRecord::query()
            ->where('status', 'approved')
            ->whereDoesntHave('invoice')
            ->orderBy('id')
            ->each(function (SalesRecord $sale) use ($actor, $dryRun, &$invoices): void {
                if (! AccountingService::periodIsOpenFor($sale->created_at ?? now())) {
                    $this->warn("Skipped sales record #{$sale->id}: no open accounting period.");

                    return;
                }

                if (! $dryRun) {
                    InvoiceService::createFromSalesRecord($sale, $actor);
                }

                $invoices++;
            });

        CreditCollection::query()
            ->whereDoesntHave('paymentVoucher')
            ->orderBy('id')
            ->each(function (CreditCollection $collection) use ($actor, $dryRun, &$vouchers): void {
                if (! AccountingService::periodIsOpenFor($collection->collected_at ?? now())) {
                    $this->warn("Skipped collection #{$collection->id}: no open accounting period.");

                    return;
                }

                if (! $dryRun) {
                    PaymentVoucherService::createFromCreditCollection($collection, $actor);
                }

                $vouchers++;
            });

        $this->info(($dryRun ? 'Would post' : 'Posted')." {$invoices} sales invoice(s) and {$vouchers} receipt voucher(s).");

        return self::SUCCESS;
    }
}
