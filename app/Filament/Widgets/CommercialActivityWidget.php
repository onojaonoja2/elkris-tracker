<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Services\CommercialActivityService;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use OwenIt\Auditing\Models\Audit;

class CommercialActivityWidget extends TableWidget
{
    protected static ?string $heading = 'Commercial Activity Timeline';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(array_keys(CommercialActivityService::viewerRoles())) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => CommercialActivityService::query()->with('user'))
            ->columns([
                TextColumn::make('created_at')
                    ->label('When')
                    ->dateTime('d M Y H:i')
                    ->sortable(),

                TextColumn::make('user.name')
                    ->label('User')
                    ->placeholder('System')
                    ->state(fn (Audit $record): string => $record->user?->name ?? 'System'),

                TextColumn::make('event')
                    ->label('Event')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        'created' => 'success',
                        'updated' => 'info',
                        'deleted' => 'danger',
                        'restored' => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('auditable_type')
                    ->label('Record Type')
                    ->state(fn (Audit $record): string => CommercialActivityService::modelLabel($record->auditable_type)),

                TextColumn::make('auditable_id')
                    ->label('Record #')
                    ->sortable(),

                TextColumn::make('summary')
                    ->label('Activity')
                    ->state(fn (Audit $record): string => CommercialActivityService::summary($record))
                    ->wrap()
                    ->lineClamp(2),

                TextColumn::make('ip_address')
                    ->label('IP')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('event')
                    ->label('Event')
                    ->options(CommercialActivityService::eventOptions()),

                SelectFilter::make('auditable_type')
                    ->label('Record Type')
                    ->options(CommercialActivityService::modelOptions()),

                SelectFilter::make('user_id')
                    ->label('User')
                    ->searchable()
                    ->options(fn (): array => User::query()
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            filled($data['value'] ?? null),
                            fn (Builder $query) => $query
                                ->where('user_type', User::class)
                                ->where('user_id', $data['value']),
                        )),

                Filter::make('activity_period')
                    ->label('Date Range')
                    ->form([
                        DatePicker::make('from')
                            ->label('From')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('until')
                            ->label('To')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            filled($data['from'] ?? null),
                            fn (Builder $query) => $query->whereDate('created_at', '>=', $data['from']),
                        )
                        ->when(
                            filled($data['until'] ?? null),
                            fn (Builder $query) => $query->whereDate('created_at', '<=', $data['until']),
                        )),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('No commercial activity yet')
            ->emptyStateDescription('Orders, sales, pricing and delivery changes will appear here.');
    }
}
