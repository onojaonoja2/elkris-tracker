<?php

namespace App\Filament\Resources\SalesRegions;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\SalesRegions\Pages\CreateSalesRegion;
use App\Filament\Resources\SalesRegions\Pages\EditSalesRegion;
use App\Filament\Resources\SalesRegions\Pages\ListSalesRegions;
use App\Models\SalesRegion;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MultiSelect;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SalesRegionResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = SalesRegion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?string $navigationLabel = 'Sales Zones';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 118;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->required()
                ->maxLength(50)
                ->unique(ignoreRecord: true),
            TextInput::make('code')
                ->required()
                ->maxLength(20)
                ->unique(ignoreRecord: true)
                ->helperText('Unique code for the zone, for example NORTH or SOUTH.'),
            MultiSelect::make('states')
                ->label('States in this zone')
                ->relationship('states', 'name', fn ($query) => $query->with('region')->orderBy('name'))
                ->searchable()
                ->preload()
                ->columnSpanFull()
                ->helperText('Each state can belong to one sales zone. Moving a state here removes it from its previous zone.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('code')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('states_count')
                    ->counts('states')
                    ->label('States')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('states_list')
                    ->label('Attached States')
                    ->getStateUsing(fn (SalesRegion $record): string => $record->states
                        ->pluck('name')
                        ->sort()
                        ->implode(', ') ?: 'No states')
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (SalesRegion $record): bool => static::canDelete($record)),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'general_manager']) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'general_manager']) ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'general_manager']) ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        if (! auth()->user()?->hasAnyRole(['admin', 'general_manager'])) {
            return false;
        }

        return ! $record->states()->exists()
            && ! $record->users()->exists()
            && ! $record->targets()->exists()
            && ! $record->salesRecords()->exists();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalesRegions::route('/'),
            'create' => CreateSalesRegion::route('/create'),
            'edit' => EditSalesRegion::route('/{record}/edit'),
        ];
    }
}
