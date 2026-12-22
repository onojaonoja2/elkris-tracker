<?php

namespace Tests\Feature\Finance;

use App\Filament\Pages\InvoiceSettings;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\ProductType;
use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FinanceDocumentExporter;
use App\Services\InvoiceService;
use App\Services\InvoiceSettingsService;
use App\Services\StaffOrderService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class InvoicePresentationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
    }

    public function test_admin_can_save_invoice_settings_with_logo_default_number_and_offices(): void
    {
        Storage::fake('s3');

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(InvoiceSettings::class)
            ->fillForm([
                'logo_path' => UploadedFile::fake()->image('logo.png'),
                'default_number' => '08012345678',
                'offices' => [
                    [
                        'key' => 'lagos',
                        'name' => 'Lagos Office',
                        'address' => "12 Main Street\nLagos",
                        'is_default' => false,
                    ],
                    [
                        'key' => 'abuja',
                        'name' => 'Abuja Office',
                        'address' => "9 City Road\nAbuja",
                        'is_default' => true,
                    ],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Invoice settings saved');

        $this->assertSame('08012345678', Setting::getValue(InvoiceSettingsService::DEFAULT_NUMBER_KEY));

        $offices = InvoiceSettingsService::offices();
        $this->assertCount(2, $offices);
        $this->assertSame('Abuja Office', InvoiceSettingsService::defaultOffice()['name'] ?? null);

        $logoPath = InvoiceSettingsService::logoPath();
        $this->assertNotNull($logoPath);
        Storage::disk('s3')->assertExists($logoPath);
    }

    public function test_first_office_becomes_default_when_none_is_marked_default(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(InvoiceSettings::class)
            ->fillForm([
                'default_number' => null,
                'offices' => [
                    ['key' => 'one', 'name' => 'First Office', 'address' => 'Address One', 'is_default' => false],
                    ['key' => 'two', 'name' => 'Second Office', 'address' => 'Address Two', 'is_default' => false],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('First Office', InvoiceSettingsService::defaultOffice()['name'] ?? null);
    }

    public function test_non_admin_cannot_access_invoice_settings(): void
    {
        $this->actingAs(User::factory()->manager()->create());

        $this->get(InvoiceSettings::getUrl())->assertForbidden();
    }

    public function test_invoice_creation_and_form_store_office_snapshot_and_agent_number(): void
    {
        $this->configureOffices();

        $customer = Customer::factory()->create();
        $admin = User::factory()->admin()->create();

        $invoice = InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $customer->id,
            'invoice_date' => now()->toDateString(),
            'office_key' => 'abuja',
            'agent_number' => '08099999999',
            'lines' => [[
                'description' => 'Service item',
                'quantity' => 1,
                'unit_price' => 100,
                'discount' => 0,
                'tax_rate' => 0,
            ]],
        ], $admin);

        $this->assertSame('abuja', $invoice->office_key);
        $this->assertSame('Abuja Office', $invoice->office_name);
        $this->assertSame("9 City Road\nAbuja", $invoice->office_address);
        $this->assertSame('08099999999', $invoice->agent_number);

        $defaultInvoice = InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $customer->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Default office item',
                'quantity' => 1,
                'unit_price' => 50,
                'discount' => 0,
                'tax_rate' => 0,
            ]],
        ], $admin);

        $this->assertSame('lagos', $defaultInvoice->office_key);
        $this->assertSame('Lagos Office', $defaultInvoice->office_name);

        $this->actingAs($admin);

        Livewire::test(CreateInvoice::class)
            ->fillForm([
                'type' => 'sales',
                'customer_id' => $customer->id,
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(14)->toDateString(),
                'office_key' => 'abuja',
                'agent_number' => '08077777777',
                'lines' => [[
                    'description' => 'Form item',
                    'quantity' => 1,
                    'unit_price' => 200,
                    'discount' => 0,
                    'tax_rate' => 0,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $formInvoice = Invoice::query()->latest('id')->firstOrFail();

        $this->assertSame('Abuja Office', $formInvoice->office_name);
        $this->assertSame('08077777777', $formInvoice->agent_number);
    }

    public function test_staff_order_passes_office_and_agent_number_to_its_invoice(): void
    {
        $this->configureOffices();

        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'Presentation Product', 'available_grammages' => [100]]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'office_key' => 'abuja',
            'agent_number' => '08066666666',
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 1,
                'price' => 100,
            ]],
        ], $accountant);

        $invoice = $order->invoice;

        $this->assertSame('abuja', $invoice->office_key);
        $this->assertSame('Abuja Office', $invoice->office_name);
        $this->assertSame('08066666666', $invoice->agent_number);
    }

    public function test_invoice_pdf_view_shows_branding_and_hides_unentered_optional_fields(): void
    {
        $this->configureOffices();
        Storage::fake('s3');
        Storage::disk('s3')->put(InvoiceSettingsService::LOGO_DIRECTORY.'/logo.png', 'fake-image');
        Setting::setValue(InvoiceSettingsService::LOGO_KEY, InvoiceSettingsService::LOGO_DIRECTORY.'/logo.png');

        $customer = Customer::factory()->create();
        $admin = User::factory()->admin()->create();

        $invoice = InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $customer->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(10)->toDateString(),
            'agent_number' => '08055555555',
            'lines' => [[
                'description' => 'Plain item',
                'quantity' => 1,
                'unit_price' => 100,
                'discount' => 0,
                'tax_rate' => 0,
            ]],
        ], $admin);

        $invoice->update(['due_date' => null]);

        $invoice->load('lines', 'customer');

        $html = view('pdf.invoice', [
            'invoice' => $invoice,
            'generatedAt' => now(),
            'branding' => [
                'logo' => InvoiceSettingsService::logoDataUri(),
                'defaultNumber' => InvoiceSettingsService::defaultNumber(),
                'office' => InvoiceSettingsService::officeForInvoice($invoice),
            ],
        ])->render();

        $this->assertStringContainsString('data:image/', $html);
        $this->assertStringContainsString('Lagos Office', $html);
        $this->assertStringContainsString('12 Main Street', $html);
        $this->assertStringContainsString('08012345678', $html);
        $this->assertStringContainsString('08055555555', $html);
        $this->assertStringContainsString('Agent:', $html);

        $this->assertStringNotContainsString('<th class="right">Tax</th>', $html);
        $this->assertStringNotContainsString('<th class="right">Discount</th>', $html);
        $this->assertStringNotContainsString('Amount Paid', $html);
        $this->assertStringNotContainsString('Credited', $html);
        $this->assertStringNotContainsString('Due Date', $html);

        $pdf = FinanceDocumentExporter::invoice($invoice);
        $this->assertSame(200, $pdf->getStatusCode());
        $this->assertStringStartsWith('%PDF', $this->streamedContent($pdf));
    }

    public function test_invoice_pdf_view_shows_tax_and_discount_when_present(): void
    {
        $this->configureOffices();

        $customer = Customer::factory()->create();
        $admin = User::factory()->admin()->create();

        $invoice = InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $customer->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(10)->toDateString(),
            'lines' => [[
                'description' => 'Taxed item',
                'quantity' => 1,
                'unit_price' => 100,
                'discount' => 10,
                'tax_rate' => 10,
            ]],
        ], $admin);

        $invoice->load('lines', 'customer');

        $html = view('pdf.invoice', [
            'invoice' => $invoice,
            'generatedAt' => now(),
            'branding' => [
                'logo' => null,
                'defaultNumber' => InvoiceSettingsService::defaultNumber(),
                'office' => InvoiceSettingsService::officeForInvoice($invoice),
            ],
        ])->render();

        $this->assertStringContainsString('<th class="right">Tax</th>', $html);
        $this->assertStringContainsString('<th class="right">Discount</th>', $html);
        $this->assertStringContainsString('>Tax</td>', $html);
        $this->assertStringContainsString('>Discount</td>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('Agent:', $html);
    }

    public function test_optional_branding_is_omitted_when_not_configured(): void
    {
        $customer = Customer::factory()->create();
        $admin = User::factory()->admin()->create();

        $invoice = InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $customer->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(10)->toDateString(),
            'lines' => [[
                'description' => 'No branding item',
                'quantity' => 1,
                'unit_price' => 50,
                'discount' => 0,
                'tax_rate' => 0,
            ]],
        ], $admin);

        $invoice->load('lines', 'customer');

        $html = view('pdf.invoice', [
            'invoice' => $invoice,
            'generatedAt' => now(),
            'branding' => [
                'logo' => null,
                'defaultNumber' => null,
                'office' => null,
            ],
        ])->render();

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('Tel:', $html);
        $this->assertStringNotContainsString('Agent:', $html);
        $this->assertStringNotContainsString('Lagos Office', $html);
    }

    public function test_old_invoice_without_office_snapshot_falls_back_to_default_office(): void
    {
        $this->configureOffices();

        $customer = Customer::factory()->create();
        $admin = User::factory()->admin()->create();

        $invoice = InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $customer->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Legacy item',
                'quantity' => 1,
                'unit_price' => 50,
                'discount' => 0,
                'tax_rate' => 0,
            ]],
        ], $admin);

        $invoice->update([
            'office_key' => null,
            'office_name' => null,
            'office_address' => null,
        ]);

        $office = InvoiceSettingsService::officeForInvoice($invoice->fresh());

        $this->assertSame('Lagos Office', $office['name'] ?? null);
        $this->assertSame("12 Main Street\nLagos", $office['address'] ?? null);
    }

    private function configureOffices(): void
    {
        InvoiceSettingsService::save(null, '08012345678', [
            ['key' => 'lagos', 'name' => 'Lagos Office', 'address' => "12 Main Street\nLagos", 'is_default' => true],
            ['key' => 'abuja', 'name' => 'Abuja Office', 'address' => "9 City Road\nAbuja", 'is_default' => false],
        ]);
    }

    private function streamedContent(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        return is_string($content) ? $content : '';
    }
}
