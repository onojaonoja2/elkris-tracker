<?php

namespace Tests\Feature\Reporting;

use App\Enums\ReportFormat;
use App\Enums\ReportFrequency;
use App\Enums\ReportType;
use App\Models\ReportSubscription;
use App\Models\User;
use App\Notifications\ScheduledReportMail;
use App\Services\ScheduledReportService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScheduledReportServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_subscription_can_generate_a_report_and_email_it(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        Storage::fake('local');
        Mail::fake();

        $user = User::factory()->manager()->create();
        $subscription = ReportSubscription::create([
            'user_id' => $user->id,
            'name' => 'Monthly sales',
            'report_type' => ReportType::SalesSummary,
            'format' => ReportFormat::Csv,
            'frequency' => ReportFrequency::Monthly,
            'recipients' => 'finance@example.com',
            'is_active' => true,
        ]);

        $path = ScheduledReportService::run($subscription, true);

        Storage::disk('local')->assertExists($path);
        $this->assertSame('sent', $subscription->fresh()->last_status);
        $this->assertNotNull($subscription->fresh()->last_run_at);
        $this->assertNotNull($subscription->fresh()->next_run_at);
        Mail::assertSent(ScheduledReportMail::class);
    }

    public function test_the_due_runner_only_processes_due_subscriptions(): void
    {
        $user = User::factory()->manager()->create();

        $due = ReportSubscription::create([
            'user_id' => $user->id,
            'name' => 'Due report',
            'report_type' => ReportType::SalesSummary,
            'format' => ReportFormat::Csv,
            'frequency' => ReportFrequency::Daily,
            'is_active' => true,
            'next_run_at' => now()->subMinute(),
        ]);

        $future = ReportSubscription::create([
            'user_id' => $user->id,
            'name' => 'Future report',
            'report_type' => ReportType::SalesSummary,
            'format' => ReportFormat::Csv,
            'frequency' => ReportFrequency::Monthly,
            'is_active' => true,
            'next_run_at' => now()->addDay(),
        ]);

        $result = ScheduledReportService::runDue();

        $this->assertSame(1, $result['run']);
        $this->assertSame(0, $result['failed']);
        $this->assertNotNull($due->fresh()->last_run_at);
        $this->assertNull($future->fresh()->last_run_at);
    }
}
