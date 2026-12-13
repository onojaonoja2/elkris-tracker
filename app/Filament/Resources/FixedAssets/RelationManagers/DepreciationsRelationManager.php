<?php

namespace App\Filament\Resources\FixedAssets\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DepreciationsRelationManager extends RelationManager
{
    protected static string $relationship = 'depreciations';

    protected static ?string $title = 'Depreciation Schedule';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('period_start')
            ->columns([
                TextColumn::make('period_start')->label('Period Start')->date('d/m/Y')->sortable(),
                TextColumn::make('period_end')->label('Period End')->date('d/m/Y')->sortable(),
                TextColumn::make('amount')->money('NGN'),
                TextColumn::make('accumulated_after')->label('Accumulated')->money('NGN'),
                TextColumn::make('journalEntry.reference')->label('Journal')->placeholder('Not posted'),
                TextColumn::make('posted_at')->dateTime('d/m/Y H:i')->placeholder('-'),
            ])
            ->defaultSort('period_start', 'desc')
            ->paginated([12, 25, 50]);
    }

    public static function canViewForRecord($ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->canAccessFinance() ?? false;
    }
}
