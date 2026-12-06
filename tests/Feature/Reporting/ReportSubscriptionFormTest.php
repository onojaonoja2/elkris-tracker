<?php

namespace Tests\Feature\Reporting;

use App\Filament\Resources\ReportSubscriptions\Pages\CreateReportSubscription;
use App\Models\User;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReportSubscriptionFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_scheduled_report_can_be_created_through_the_form(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        $user = User::factory()->manager()->create();
        $this->actingAs($user);

        Livewire::test(CreateReportSubscription::class)
            ->fillForm([
                'name' => 'Weekly sales report',
                'report_type' => 'sales_summary',
                'frequency' => 'weekly',
                'format' => 'csv',
                'recipients' => 'ops@example.com',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('report_subscriptions', [
            'user_id' => $user->id,
            'name' => 'Weekly sales report',
            'report_type' => 'sales_summary',
            'frequency' => 'weekly',
            'is_active' => 1,
        ]);
    }
}
