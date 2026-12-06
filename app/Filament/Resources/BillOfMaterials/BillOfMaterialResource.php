<?php

namespace App\Filament\Resources\BillOfMaterials;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\BillOfMaterials\Pages\CreateBillOfMaterial;
use App\Filament\Resources\BillOfMaterials\Pages\EditBillOfMaterial;
use App\Filament\Resources\BillOfMaterials\Pages\ListBillOfMaterials;
use App\Models\BillOfMaterial;
use App\Models\ProductType;
use App\Models\RawMaterial;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class BillOfMaterialResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = BillOfMaterial::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static ?string $navigationLabel = 'Bills of Materials';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 120;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'production_management',
        'accountant',
        'general_accountant',
        'auditor',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('BOM Code')
                ->helperText('Leave blank to generate automatically.')
                ->maxLength(50)
                ->unique(ignoreRecord: true),
            TextInput::make('name')
                ->required()
                ->maxLength(255),
            Select::make('product_type_id')
                ->label('Finished Product')
                ->options(fn (): array => ProductType::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->required()
                ->live(),
            TextInput::make('grammage')
                ->label('Finished Weight (g)')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->required(),
            TextInput::make('output_quantity')
                ->label('Batch Output Quantity')
                ->numeric()
                ->default(1)
                ->minValue(0.0001)
                ->required(),
            TextInput::make('output_unit')
                ->default('units')
                ->required()
                ->maxLength(50),
            TextInput::make('labor_cost')
                ->label('Standard Labour Cost')
                ->numeric()
                ->prefix('₦')
                ->default(0)
                ->minValue(0),
            TextInput::make('overhead_cost')
                ->label('Standard Overhead Cost')
                ->numeric()
                ->prefix('₦')
                ->default(0)
                ->minValue(0),
            Toggle::make('is_active')
                ->label('Active')
                ->default(true),
            Textarea::make('notes')
                ->rows(2)
                ->columnSpanFull(),
            Repeater::make('items')
                ->label('Raw Material Components')
                ->schema([
                    Select::make('raw_material_id')
                        ->label('Raw Material')
                        ->options(fn (): array => RawMaterial::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Set $set, mixed $state): void {
                            $material = RawMaterial::query()->find($state);
                            $set('unit_cost', (float) ($material?->unit_cost ?? 0));
                        }),
                    TextInput::make('quantity')
                        ->numeric()
                        ->default(1)
                        ->minValue(0.0001)
                        ->required(),
                    TextInput::make('wastage_percent')
                        ->label('Wastage (%)')
                        ->numeric()
                        ->default(0)
                        ->minValue(0)
                        ->maxValue(100),
                    TextInput::make('unit_cost')
                        ->label('Unit Cost')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0)
                        ->default(0),
                ])
                ->columns(4)
                ->defaultItems(1)
                ->minItems(1)
                ->required()
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('productType.name')->label('Product')->placeholder('—'),
                TextColumn::make('grammage')->suffix('g')->sortable(),
                TextColumn::make('output_quantity')->label('Batch Output')->numeric(decimalPlaces: 4),
                TextColumn::make('standard_cost')
                    ->label('Standard Cost')
                    ->state(fn (BillOfMaterial $record): float => $record->standardTotalCost())
                    ->money('NGN'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasAnyRole([
            'admin', 'general_manager', 'manager', 'production_management', 'accountant', 'general_accountant',
            'auditor',
        ]) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'general_manager', 'manager', 'production_management', 'auditor']) ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'general_manager', 'manager', 'production_management', 'auditor']) ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBillOfMaterials::route('/'),
            'create' => CreateBillOfMaterial::route('/create'),
            'edit' => EditBillOfMaterial::route('/{record}/edit'),
        ];
    }
}
