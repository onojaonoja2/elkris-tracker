<?php

namespace App\Console\Commands;

use App\Models\ReportSubscription;
use App\Services\ScheduledReportService;
use Illuminate\Console\Command;

class RunScheduledReports extends Command
{
    protected $signature = 'reports:run-scheduled
        {--subscription= : Run a single subscription ID}
        {--force : Run even when the subscription is not yet due}';

    protected $description = 'Generate and deliver due scheduled reports';

    public function handle(): int
    {
        if ($this->option('subscription')) {
            $subscription = ReportSubscription::query()->find($this->option('subscription'));

            if (! $subscription) {
                $this->error('Report subscription not found.');

                return self::FAILURE;
            }

            try {
                $path = ScheduledReportService::run($subscription, (bool) $this->option('force'));
                $this->info("Report generated: {$path}");

                return self::SUCCESS;
            } catch (\Throwable $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
        }

        $result = ScheduledReportService::runDue();
        $this->info("Generated {$result['run']} report(s); {$result['failed']} failed.");

        return self::SUCCESS;
    }
}
