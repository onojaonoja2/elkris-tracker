<?php

namespace App\Filament\Resources\DocumentFingerprints;

use App\Enums\DocumentKind;
use App\Filament\Resources\DocumentFingerprints\Pages\ManageDocumentFingerprints;
use App\Models\DocumentFingerprint;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class DocumentFingerprintResource extends Resource
{
    protected static ?string $model = DocumentFingerprint::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentMagnifyingGlass;

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Upload Audit';

    protected static ?string $slug = 'upload-audit';

    protected static ?string $modelLabel = 'Upload Fingerprint';

    protected static ?string $pluralModelLabel = 'Upload Audit';

    protected static ?int $navigationSort = 91;

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('owner.name')
                    ->label('Agent')
                    ->searchable()
                    ->sortable()
                    ->placeholder('—'),

                TextColumn::make('document_kind')
                    ->label('Document Type')
                    ->badge()
                    ->sortable(),

                TextColumn::make('document_label')
                    ->label('Record')
                    ->state(fn (DocumentFingerprint $record): string => $record->documentLabel())
                    ->searchable(false),

                TextColumn::make('original_name')
                    ->label('File')
                    ->limit(30)
                    ->searchable()
                    ->placeholder('—'),

                TextColumn::make('sha256')
                    ->label('Fingerprint')
                    ->formatStateUsing(fn (string $state): string => substr($state, 0, 12))
                    ->copyable()
                    ->copyableState(fn (string $state): string => $state)
                    ->tooltip('Copy full SHA-256 hash'),

                TextColumn::make('is_legacy')
                    ->label('Source')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Legacy' : 'New')
                    ->color(fn (bool $state): string => $state ? 'warning' : 'success'),

                TextColumn::make('legacy_approved_at')
                    ->label('Legacy Approval')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Pending')
                    ->sortable(),

                TextColumn::make('legacyApprover.name')
                    ->label('Approved By')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Uploaded')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('document_kind')
                    ->label('Document Type')
                    ->options(DocumentKind::class),

                SelectFilter::make('is_legacy')
                    ->label('Source')
                    ->options([
                        '1' => 'Legacy uploads',
                        '0' => 'New uploads',
                    ]),

                SelectFilter::make('legacy_approval')
                    ->label('Legacy approval')
                    ->options([
                        'pending' => 'Pending approval',
                        'approved' => 'Approved',
                    ])
                    ->query(function ($query, array $data) {
                        return match ($data['value'] ?? null) {
                            'pending' => $query->where('is_legacy', true)->whereNull('legacy_approved_at'),
                            'approved' => $query->where('is_legacy', true)->whereNotNull('legacy_approved_at'),
                            default => $query,
                        };
                    }),

                SelectFilter::make('owner_id')
                    ->label('Agent')
                    ->options(fn (): array => User::query()
                        ->whereIn('role', [
                            'community_sales_representative',
                            'open_market',
                            'retail_market',
                            'field_agent',
                            'sales',
                            'rep',
                            'lead',
                        ])
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable(),
            ])
            ->recordActions([
                static::makeAllowAction('allowLegacy'),
            ])
            ->toolbarActions([
                BulkAction::make('allowSelectedLegacy')
                    ->label('Allow selected legacy uploads')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->requiresConfirmation()
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records): void {
                        $count = 0;

                        foreach ($records as $record) {
                            if (! $record instanceof DocumentFingerprint) {
                                continue;
                            }

                            if (! $record->is_legacy || $record->legacy_approved_at !== null) {
                                continue;
                            }

                            $record->update([
                                'legacy_approved_by' => auth()->id(),
                                'legacy_approved_at' => now(),
                            ]);

                            $count++;
                        }

                        Notification::make()
                            ->title("{$count} legacy upload(s) allowed")
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function makeAllowAction(string $name): Action
    {
        return Action::make($name)
            ->label('Allow')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Allow legacy upload')
            ->modalDescription('This keeps the pre-existing upload and records that you approved it. New uploads are still checked against it.')
            ->visible(fn (DocumentFingerprint $record): bool => $record->is_legacy && $record->legacy_approved_at === null)
            ->action(function (DocumentFingerprint $record): void {
                $record->update([
                    'legacy_approved_by' => auth()->id(),
                    'legacy_approved_at' => now(),
                ]);

                Notification::make()
                    ->title('Legacy upload allowed')
                    ->success()
                    ->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDocumentFingerprints::route('/'),
        ];
    }
}
