<?php

namespace App\Filament\Exports;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Str;

class AdminUserExporter extends Exporter
{
    protected static ?string $model = User::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name')->label('Name'),
            ExportColumn::make('email')->label('Email'),
            ExportColumn::make('is_active')
                ->label('Status')
                ->formatStateUsing(fn (mixed $state): string => $state ? 'Active' : 'Suspended'),
            ExportColumn::make('role')
                ->label('Primary Role')
                ->formatStateUsing(fn (?string $state): string => UserRole::tryFrom((string) $state)?->getLabel() ?? (string) $state),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your user export has completed and '.Str::of('row')->counted($export->successful_rows).' exported.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' '.Str::of('row')->counted($failedRowsCount).' failed to export.';
        }

        return $body;
    }

    public function getJobConnection(): ?string
    {
        return 'sync';
    }
}
