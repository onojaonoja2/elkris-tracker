<?php

namespace App\Filament\Resources\Suppliers;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\Suppliers\Pages\CreateSupplier;
use App\Filament\Resources\Suppliers\Pages\EditSupplier;
use App\Filament\Resources\Suppliers\Pages\ListSuppliers;
use App\Models\State;
use App\Models\Supplier;
use App\Rules\ElevenDigitPhoneNumber;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SupplierResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $navigationLabel = 'Suppliers';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 110;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
        'procurement_officer',
        'warehouse_manager',
        'supervisor',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('Supplier Code')
                ->helperText('Leave blank to generate automatically.')
                ->maxLength(50)
                ->unique(ignoreRecord: true),
            TextInput::make('name')
                ->required()
                ->maxLength(255),
            TextInput::make('contact_person')
                ->maxLength(255),
            TextInput::make('phone')
                ->tel()
                ->maxLength(11)
                ->rule(new ElevenDigitPhoneNumber),
            TextInput::make('email')
                ->email()
                ->maxLength(255),
            TextInput::make('tax_id')
                ->label('Tax ID / TIN')
                ->maxLength(100),
            TextInput::make('payment_terms_days')
                ->label('Payment Terms (days)')
                ->numeric()
                ->integer()
                ->default(30)
                ->minValue(0),
            Textarea::make('address')
                ->rows(2)
                ->columnSpanFull(),
            TextInput::make('city')
                ->maxLength(100),
            Select::make('state_id')
                ->label('State')
                ->options(fn (): array => State::pluck('name', 'id')->all())
                ->searchable()
                ->nullable()
                ->exists('states', 'id'),
            TextInput::make('country')
                ->default('Nigeria')
                ->maxLength(100),
            Toggle::make('is_active')
                ->label('Active')
                ->default(true),
            Textarea::make('notes')
                ->rows(2)
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('contact_person')->placeholder('—')->toggleable(),
                TextColumn::make('phone')->placeholder('—')->toggleable(),
                TextColumn::make('email')->placeholder('—')->toggleable(),
                TextColumn::make('payment_terms_days')->label('Terms (days)')->sortable(),
                TextColumn::make('purchase_orders_count')->counts('purchaseOrders')->label('POs'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isProcurementViewer() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isProcurementCreator() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->isProcurementCreator() ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSuppliers::route('/'),
            'create' => CreateSupplier::route('/create'),
            'edit' => EditSupplier::route('/{record}/edit'),
        ];
    }
}
