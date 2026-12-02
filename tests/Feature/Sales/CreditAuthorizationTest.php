<?php

namespace Tests\Feature\Sales;

use App\Filament\Resources\SalesRecords\Pages\CreateSalesRecord;
use App\Filament\Resources\SalesRecords\Pages\ListSalesRecords;
use App\Filament\Widgets\AccountantCreditSalesWidget;
use App\Filament\Widgets\CsrSalesRecordsWidget;
use App\Filament\Widgets\SupervisorSalesRecordsWidget;
use App\Models\AgentStock;
use App\Models\ProductType;
use App\Models\Region;
use App\Models\SalesRecord;
use App\Models\State;
use App\Models\User;
use App\Services\SalesRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreditAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function makeState(): State
    {
        $region = Region::firstOrCreate(
            ['code' => 'SW'],
            ['name' => 'South West'],
        );

        return State::firstOrCreate(
            ['code' => 'NG-LA'],
            ['name' => 'Lagos', 'region_id' => $region->id],
        );
    }

    /**
     * @return array{0: User, 1: ProductType}
     */
    private function makeCsrWithStock(): array
    {
        $csr = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create([
            'name' => 'Ora herbal mix',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 20],
                200,
                500,
            ],
        ]);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 50,
        ]);

        return [$csr, $productType];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeCreditSale(User $agent, array $attributes = []): SalesRecord
    {
        return SalesRecord::factory()->create(array_merge([
            'agent_id' => $agent->id,
            'is_credit' => true,
            'credit_status' => 'pending_payment',
            'status' => 'pending',
            'credit_authorization_path' => 'receipts/credit-authorizations/existing.pdf',
            'credit_authorization_original_name' => 'existing.pdf',
        ], $attributes));
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $products
     * @return array<string, mixed>
     */
    private function creditFormData(ProductType $productType, ?array $products = null): array
    {
        return [
            'is_credit' => true,
            'customer_name' => 'Jane Doe',
            'customer_phone' => '08012345678',
            'customer_state_id' => $this->makeState()->id,
            'expected_collection_date' => now()->addDays(7)->toDateString(),
            'products' => $products ?? [[
                'product_name' => $productType->name,
                'grammage' => '100',
                'cartons' => 0,
                'pieces' => 2,
                'quantity' => 2,
                'price' => 1000,
            ]],
        ];
    }

    public function test_credit_authorization_document_is_required_for_credit_sales(): void
    {
        Storage::fake('s3');

        [$csr, $productType] = $this->makeCsrWithStock();
        $this->actingAs($csr);

        Livewire::test(CreateSalesRecord::class)
            ->fillForm($this->creditFormData($productType))
            ->call('create')
            ->assertHasFormErrors(['credit_authorization_path']);

        $this->assertDatabaseMissing('sales_records', ['agent_id' => $csr->id]);
    }

    public function test_credit_authorization_document_is_hidden_and_not_required_for_cash_sales(): void
    {
        Storage::fake('s3');

        [$csr, $productType] = $this->makeCsrWithStock();
        $this->actingAs($csr);

        Livewire::test(CreateSalesRecord::class)
            ->assertFormFieldHidden('credit_authorization_path')
            ->fillForm([
                'is_credit' => false,
                'receipt_path' => UploadedFile::fake()->image('receipt.png'),
                'products' => [[
                    'product_name' => $productType->name,
                    'grammage' => '100',
                    'cartons' => 0,
                    'pieces' => 2,
                    'quantity' => 2,
                    'price' => 1000,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();
    }

    public function test_credit_authorization_document_is_stored_on_the_private_disk(): void
    {
        Storage::fake('s3');

        [$csr, $productType] = $this->makeCsrWithStock();
        $this->actingAs($csr);

        Livewire::test(CreateSalesRecord::class)
            ->fillForm(array_merge($this->creditFormData($productType), [
                'credit_authorization_path' => UploadedFile::fake()->image('signed-authorization.png'),
            ]))
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $record = SalesRecord::where('agent_id', $csr->id)->firstOrFail();

        $this->assertStringStartsWith('receipts/credit-authorizations/', $record->credit_authorization_path);
        $this->assertSame('signed-authorization.png', $record->credit_authorization_original_name);
        Storage::disk('s3')->assertExists($record->credit_authorization_path);
    }

    public function test_owner_can_replace_credit_authorization_document(): void
    {
        Storage::fake('s3');

        $agent = User::factory()->communitySalesRepresentative()->create();
        $record = $this->makeCreditSale($agent);
        Storage::disk('s3')->put('receipts/credit-authorizations/existing.pdf', 'old-content');

        $this->actingAs($agent);

        Livewire::test(ListSalesRecords::class)
            ->mountTableAction('replaceCreditAuthorization', $record->id)
            ->setTableActionData([
                'credit_authorization_path' => UploadedFile::fake()->image('corrected.png'),
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $record->refresh();

        $this->assertStringStartsWith('receipts/credit-authorizations/', $record->credit_authorization_path);
        $this->assertNotSame('receipts/credit-authorizations/existing.pdf', $record->credit_authorization_path);
        $this->assertSame('corrected.png', $record->credit_authorization_original_name);
        Storage::disk('s3')->assertMissing('receipts/credit-authorizations/existing.pdf');
    }

    public function test_credit_authorization_document_cannot_be_replaced_on_locked_records(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();
        $record = $this->makeCreditSale($agent, ['status' => 'approved']);

        $this->actingAs($agent);

        Livewire::test(ListSalesRecords::class)
            ->assertTableActionHidden('replaceCreditAuthorization', $record->id);
    }

    public function test_non_owner_cannot_replace_credit_authorization_document(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();
        $otherAgent = User::factory()->communitySalesRepresentative()->create();
        $record = $this->makeCreditSale($agent);

        $this->expectException(ValidationException::class);

        SalesRecordService::replaceCreditAuthorization($record, [
            'credit_authorization_path' => 'receipts/credit-authorizations/new.png',
        ], $otherAgent->id);
    }

    public function test_supervisor_can_open_credit_authorization_preview(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();
        $record = $this->makeCreditSale($agent);

        $this->actingAs(User::factory()->supervisor()->create());

        Livewire::test(ListSalesRecords::class)
            ->mountTableAction('viewCreditAuthorization', $record->id)
            ->assertMountedActionModalSee('Original file: existing.pdf')
            ->assertMountedActionModalSee('Download');
    }

    public function test_csr_can_view_own_credit_authorization_from_dashboard(): void
    {
        $csr = User::factory()->communitySalesRepresentative()->create();
        $record = $this->makeCreditSale($csr);

        $this->actingAs($csr);

        Livewire::test(CsrSalesRecordsWidget::class)
            ->assertTableActionVisible('viewCreditAuthorization', $record->id)
            ->assertTableActionVisible('replaceCreditAuthorization', $record->id);
    }

    #[DataProvider('resourceViewerRoleProvider')]
    public function test_privileged_roles_can_view_credit_authorization_from_sales_records(string $role): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();
        $record = $this->makeCreditSale($agent);

        $this->actingAs($this->makeUserWithRole($role));

        Livewire::test(ListSalesRecords::class)
            ->assertTableActionVisible('viewCreditAuthorization', $record->id);
    }

    public static function resourceViewerRoleProvider(): array
    {
        return [
            'supervisor' => ['supervisor'],
            'manager' => ['manager'],
            'accountant' => ['accountant'],
            'admin' => ['admin'],
        ];
    }

    public function test_supervisor_can_view_credit_authorization_from_dashboard(): void
    {
        $csr = User::factory()->communitySalesRepresentative()->create();
        $record = $this->makeCreditSale($csr);

        $this->actingAs(User::factory()->supervisor()->create());

        Livewire::test(SupervisorSalesRecordsWidget::class)
            ->assertTableActionVisible('viewCreditAuthorization', $record->id);
    }

    public function test_accountant_can_view_credit_authorization_from_credit_sales_widget(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();
        $record = $this->makeCreditSale($agent, ['status' => 'approved']);

        $this->actingAs(User::factory()->accountant()->create());

        Livewire::test(AccountantCreditSalesWidget::class)
            ->assertTableActionVisible('viewCreditAuthorization', $record->id);
    }

    public function test_general_accountant_can_view_credit_authorization_from_credit_sales_widget(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();
        $record = $this->makeCreditSale($agent, ['status' => 'approved']);

        $this->actingAs(User::factory()->create(['role' => 'general_accountant']));

        Livewire::test(AccountantCreditSalesWidget::class)
            ->assertTableActionVisible('viewCreditAuthorization', $record->id);
    }

    public function test_view_action_is_hidden_when_no_credit_authorization_was_uploaded(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();
        $record = $this->makeCreditSale($agent, [
            'credit_authorization_path' => null,
            'credit_authorization_original_name' => null,
        ]);

        $this->actingAs(User::factory()->supervisor()->create());

        Livewire::test(ListSalesRecords::class)
            ->assertTableActionHidden('viewCreditAuthorization', $record->id);
    }

    private function makeUserWithRole(string $role): User
    {
        return match ($role) {
            'supervisor' => User::factory()->supervisor()->create(),
            'manager' => User::factory()->manager()->create(),
            'accountant' => User::factory()->accountant()->create(),
            'admin' => User::factory()->admin()->create(),
            default => User::factory()->create(['role' => $role]),
        };
    }
}
