<?php

namespace App\Filament\Resources\JournalEntries\Pages;

use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Services\AccountingService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateJournalEntry extends CreateRecord
{
    protected static string $resource = JournalEntryResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $post = (bool) ($data['post_immediately'] ?? true);
        unset($data['post_immediately']);

        return AccountingService::createEntry(array_merge($data, ['post' => $post]), auth()->user());
    }
}
