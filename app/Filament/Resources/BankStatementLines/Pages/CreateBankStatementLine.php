<?php

namespace App\Filament\Resources\BankStatementLines\Pages;

use App\Filament\Resources\BankStatementLines\BankStatementLineResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBankStatementLine extends CreateRecord
{
    protected static string $resource = BankStatementLineResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['status'] = 'unmatched';
        $data['imported_by'] = auth()->id();

        return $data;
    }
}
