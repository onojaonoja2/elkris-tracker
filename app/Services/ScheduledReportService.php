<?php

namespace App\Services;

use App\Enums\ReportFormat;
use App\Models\ReportSubscription;
use App\Notifications\ScheduledReportMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class ScheduledReportService
{
    public static function run(ReportSubscription $subscription, bool $force = false): string
    {
        if (! $force && $subscription->next_run_at && $subscription->next_run_at->isFuture()) {
            throw new \RuntimeException('This report is not due yet.');
        }

        $to = now();
        $from = $subscription->last_run_at
            ? $subscription->last_run_at->copy()
            : $subscription->frequency->lookbackStart($to);

        $data = ReportDataService::build($subscription->report_type, $from, $to);
        $path = self::writeFile($subscription, $data);

        $subscription->update([
            'last_run_at' => $to,
            'next_run_at' => $subscription->frequency->nextRunAt($to),
            'last_status' => 'generated',
            'last_error' => null,
            'last_file_path' => $path,
        ]);

        self::deliver($subscription->fresh(), $path);

        return $path;
    }

    /**
     * @return array{run: int, failed: int}
     */
    public static function runDue(): array
    {
        $run = 0;
        $failed = 0;

        ReportSubscription::query()->due()->each(function (ReportSubscription $subscription) use (&$run, &$failed): void {
            try {
                self::run($subscription, true);
                $run++;
            } catch (\Throwable $exception) {
                $failed++;
                $subscription->update([
                    'last_run_at' => now(),
                    'next_run_at' => $subscription->frequency->nextRunAt(),
                    'last_status' => 'failed',
                    'last_error' => $exception->getMessage(),
                ]);

                Log::error('Scheduled report failed', [
                    'subscription_id' => $subscription->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        });

        return ['run' => $run, 'failed' => $failed];
    }

    /**
     * @param  array{title: string, headers: array<int, string>, rows: array<int, array<int, mixed>>}  $data
     */
    private static function writeFile(ReportSubscription $subscription, array $data): string
    {
        $directory = 'reports/'.$subscription->user_id;
        Storage::disk('local')->makeDirectory($directory);

        $filename = $subscription->report_type->slug().'-'.now()->format('Ymd_His').'.'.$subscription->format->extension();
        $path = $directory.'/'.$filename;
        $absolutePath = Storage::disk('local')->path($path);

        if ($subscription->format === ReportFormat::Xlsx) {
            $writer = new Writer;
            $writer->openToFile($absolutePath);
            $writer->addRow(Row::fromValues([$data['title']]));
            $writer->addRow(Row::fromValues(['Generated', now()->format('d/m/Y H:i')]));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues($data['headers']));

            foreach ($data['rows'] as $row) {
                $writer->addRow(Row::fromValues($row));
            }

            $writer->close();

            return $path;
        }

        $handle = fopen($absolutePath, 'w');

        if ($handle === false) {
            throw new \RuntimeException('Unable to create the scheduled report file.');
        }

        fputcsv($handle, $data['headers']);

        foreach ($data['rows'] as $row) {
            fputcsv($handle, $row);
        }

        fclose($handle);

        return $path;
    }

    private static function deliver(ReportSubscription $subscription, string $path): void
    {
        $recipients = $subscription->recipientList();

        if ($recipients !== []) {
            try {
                Mail::to($recipients)->send(new ScheduledReportMail($subscription, $path));
                $subscription->update(['last_status' => 'sent']);
            } catch (\Throwable $exception) {
                $subscription->update([
                    'last_status' => 'generated',
                    'last_error' => 'Email delivery failed: '.$exception->getMessage(),
                ]);

                Log::error('Scheduled report email failed', [
                    'subscription_id' => $subscription->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        NotificationService::notifyUser(
            $subscription->user_id,
            'scheduled_report',
            'Scheduled report generated',
            "{$subscription->name} is ready at {$path}.",
            $subscription->id,
            'report_subscription',
        );
    }
}
