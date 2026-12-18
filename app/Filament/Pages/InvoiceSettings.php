<?php

namespace App\Filament\Pages;

use App\Services\InvoiceSettingsService;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;

class InvoiceSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $slug = 'invoice-settings';

    protected static ?string $title = 'Invoice Settings';

    protected static ?string $navigationLabel = 'Invoice Settings';

    protected string $view = 'filament.pages.invoice-settings';

    public ?array $data = [];

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasRole('admin') ?? false, 403);

        $this->form->fill($this->currentSettings());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Invoice Branding')
                    ->description('These details appear on generated invoice PDFs when provided.')
                    ->columns(2)
                    ->schema([
                        FileUpload::make('logo_path')
                            ->label('Invoice Logo')
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(2048)
                            ->disk(InvoiceSettingsService::LOGO_DISK)
                            ->directory(InvoiceSettingsService::LOGO_DIRECTORY)
                            ->visibility('private')
                            ->nullable()
                            ->helperText('Optional. Upload the logo shown on invoice PDFs.'),
                        TextInput::make('default_number')
                            ->label('Default Company Phone Number')
                            ->tel()
                            ->maxLength(50)
                            ->nullable()
                            ->helperText('Optional. Shown as the primary contact number on invoices.'),
                    ]),
                Section::make('Office Addresses')
                    ->description('Add one or more office addresses. Select which office should appear on each invoice/order; the default is used when none is selected.')
                    ->schema([
                        Repeater::make('offices')
                            ->label('Offices')
                            ->schema([
                                Hidden::make('key'),
                                TextInput::make('name')
                                    ->label('Office Name')
                                    ->placeholder('e.g. Lagos Office')
                                    ->maxLength(150)
                                    ->required(),
                                Textarea::make('address')
                                    ->label('Office Address')
                                    ->rows(3)
                                    ->required(),
                                Toggle::make('is_default')
                                    ->label('Default office for invoices')
                                    ->default(false),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel('Add Office')
                            ->itemLabel(fn (array $state): ?string => filled($state['name'] ?? null) ? (string) $state['name'] : null),
                    ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->hasRole('admin') ?? false, 403);

        $state = $this->form->getState();

        $oldLogo = InvoiceSettingsService::logoPath();
        $logoPath = $state['logo_path'] ?? null;

        if (is_array($logoPath)) {
            $logoPath = reset($logoPath) ?: null;
        }

        $logoPath = filled($logoPath) ? (string) $logoPath : null;

        if ($oldLogo && $oldLogo !== $logoPath) {
            try {
                Storage::disk(InvoiceSettingsService::LOGO_DISK)->delete($oldLogo);
            } catch (\Throwable) {
                // Ignore cleanup failures so settings can still be saved.
            }
        }

        $defaultNumber = filled($state['default_number'] ?? null)
            ? trim((string) $state['default_number'])
            : null;

        $offices = InvoiceSettingsService::normaliseOfficesForStorage($state['offices'] ?? []);

        InvoiceSettingsService::save($logoPath, $defaultNumber, $offices);

        $this->form->fill($this->currentSettings());

        Notification::make()
            ->title('Invoice settings saved')
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    private function currentSettings(): array
    {
        return [
            'logo_path' => InvoiceSettingsService::logoPath(),
            'default_number' => InvoiceSettingsService::defaultNumber(),
            'offices' => InvoiceSettingsService::offices(),
        ];
    }
}
