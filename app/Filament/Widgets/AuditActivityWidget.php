<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Audits\AuditResource;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use OwenIt\Auditing\Models\Audit;

class AuditActivityWidget extends TableWidget
{
    protected static ?string $heading = 'Recent Audit Activity';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['auditor', 'admin', 'manager', 'general_manager']) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Audit::query()->latest('created_at')->limit(10))
            ->columns([
                TextColumn::make('created_at')
                    ->label('When')
                    ->since()
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label('User')
                    ->default('System'),
                TextColumn::make('event')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'created' => 'success',
                        'updated' => 'warning',
                        'deleted' => 'danger',
                        'restored' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('auditable_type')
                    ->label('Model')
                    ->formatStateUsing(fn (?string $state): string => $state ? class_basename($state) : 'N/A'),
                TextColumn::make('auditable_id')
                    ->label('Record'),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated(false)
            ->headerActions([
                Action::make('viewAll')
                    ->label('View Audit Trail')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(AuditResource::getUrl('index')),
            ]);
    }
}
