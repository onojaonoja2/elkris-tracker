<?php

namespace Tests\Feature\Finance;

use App\Enums\FixedAssetStatus;
use App\Models\AssetDepreciation;
use App\Models\FixedAsset;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\DepreciationService;
use App\Services\FixedAssetService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FixedAssetDepreciationTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actor = User::factory()->admin()->create();
    }

    public function test_an_asset_acquisition_can_be_posted_to_the_ledger(): void
    {
        $asset = FixedAsset::factory()->create([
            'cost' => 100_000,
            'acquisition_date' => now()->toDateString(),
            'created_by' => $this->actor->id,
        ]);

        $bank = AccountingService::accountFor('bank');
        $asset = FixedAssetService::capitalize($asset, $bank, $this->actor, now()->toDateString());

        $this->assertNotNull($asset->acquisition_journal_entry_id);

        $entry = $asset->acquisitionJournalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(100_000.0, (float) $lines['1500']->debit);
        $this->assertSame(100_000.0, (float) $lines['1010']->credit);

        $this->expectException(ValidationException::class);

        FixedAssetService::capitalize($asset, $bank, $this->actor, now());
    }

    public function test_straight_line_depreciation_posts_to_the_ledger(): void
    {
        $asset = FixedAsset::factory()->create([
            'acquisition_date' => now()->subMonths(2)->toDateString(),
            'cost' => 120_000,
            'residual_value' => 0,
            'useful_life_months' => 12,
            'accumulated_depreciation' => 0,
            'created_by' => $this->actor->id,
        ]);

        $result = DepreciationService::run(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString(), $this->actor);

        $this->assertSame(1, $result['assets']);
        $this->assertSame(10_000.0, $result['total']);
        $this->assertNotNull($result['journal_entry_id']);

        $asset->refresh();
        $this->assertSame(10_000.0, (float) $asset->accumulated_depreciation);
        $this->assertSame(FixedAssetStatus::Active, $asset->status);

        $depreciation = AssetDepreciation::query()->where('fixed_asset_id', $asset->id)->firstOrFail();
        $this->assertNotNull($depreciation->journal_entry_id);

        $entry = $depreciation->journalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(10_000.0, (float) $lines['6400']->debit);
        $this->assertSame(10_000.0, (float) $lines['1510']->credit);
    }

    public function test_depreciation_for_the_same_period_is_not_repeated(): void
    {
        FixedAsset::factory()->create([
            'cost' => 60_000,
            'residual_value' => 0,
            'useful_life_months' => 12,
            'accumulated_depreciation' => 0,
            'created_by' => $this->actor->id,
        ]);

        DepreciationService::run(now()->startOfMonth(), now()->endOfMonth(), $this->actor);
        $second = DepreciationService::run(now()->startOfMonth(), now()->endOfMonth(), $this->actor);

        $this->assertSame(0, $second['assets']);
        $this->assertSame(0.0, $second['total']);
    }

    public function test_an_asset_becomes_fully_depreciated_at_its_depreciable_amount(): void
    {
        $asset = FixedAsset::factory()->create([
            'cost' => 120_000,
            'residual_value' => 0,
            'useful_life_months' => 12,
            'accumulated_depreciation' => 110_000,
            'created_by' => $this->actor->id,
        ]);

        DepreciationService::run(now()->startOfMonth(), now()->endOfMonth(), $this->actor);

        $asset->refresh();
        $this->assertSame(120_000.0, (float) $asset->accumulated_depreciation);
        $this->assertSame(FixedAssetStatus::FullyDepreciated, $asset->status);
        $this->assertSame(0.0, $asset->netBookValue());
    }

    public function test_reducing_balance_depreciation_uses_the_net_book_value(): void
    {
        $asset = FixedAsset::factory()->reducingBalance(20)->create([
            'acquisition_date' => now()->subMonths(3)->toDateString(),
            'cost' => 120_000,
            'residual_value' => 0,
            'accumulated_depreciation' => 0,
            'created_by' => $this->actor->id,
        ]);

        DepreciationService::run(now()->startOfMonth(), now()->endOfMonth(), $this->actor);

        $asset->refresh();
        $this->assertSame(2_000.0, (float) $asset->accumulated_depreciation);
    }

    public function test_disposing_an_asset_posts_a_gain_and_removes_the_asset(): void
    {
        $asset = FixedAsset::factory()->create([
            'cost' => 100_000,
            'accumulated_depreciation' => 40_000,
            'status' => FixedAssetStatus::Active,
            'created_by' => $this->actor->id,
        ]);

        $asset = DepreciationService::dispose($asset, 70_000, now()->toDateString(), $this->actor);

        $this->assertSame(FixedAssetStatus::Disposed, $asset->status);
        $this->assertSame(10_000.0, (float) $asset->disposal_gain_loss);
        $this->assertNotNull($asset->disposal_journal_entry_id);

        $entry = $asset->disposalJournalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(40_000.0, (float) $lines['1510']->debit);
        $this->assertSame(70_000.0, (float) $lines['1010']->debit);
        $this->assertSame(100_000.0, (float) $lines['1500']->credit);
        $this->assertSame(10_000.0, (float) $lines['4200']->credit);
    }

    public function test_disposing_an_asset_below_net_book_value_posts_a_loss(): void
    {
        $asset = FixedAsset::factory()->create([
            'cost' => 100_000,
            'accumulated_depreciation' => 40_000,
            'status' => FixedAssetStatus::Active,
            'created_by' => $this->actor->id,
        ]);

        $asset = DepreciationService::dispose($asset, 50_000, now(), $this->actor);

        $this->assertSame(-10_000.0, (float) $asset->disposal_gain_loss);

        $entry = $asset->disposalJournalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(10_000.0, (float) $lines['6520']->debit);
        $this->assertSame(100_000.0, (float) $lines['1500']->credit);
    }

    public function test_asset_ledger_accounts_are_seeded(): void
    {
        $this->assertNotNull(AccountingService::accountFor('fixed_assets'));
        $this->assertNotNull(AccountingService::accountFor('accumulated_depreciation'));
        $this->assertNotNull(AccountingService::accountFor('depreciation_expense'));
        $this->assertNotNull(AccountingService::accountFor('gain_on_disposal'));
        $this->assertNotNull(AccountingService::accountFor('loss_on_disposal'));
    }
}
