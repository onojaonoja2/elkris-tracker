<?php

namespace App\Services;

use App\Models\DocumentSequence;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DocumentNumberService
{
    public static function next(string $documentType, CarbonInterface|string|null $date = null): string
    {
        $date = $date ? Carbon::parse($date) : now();
        $prefix = config("finance.document_prefixes.{$documentType}")
            ?? config("procurement.document_prefixes.{$documentType}")
            ?? 'DOC';
        $year = (int) $date->format('Y');

        return DB::transaction(function () use ($documentType, $prefix, $year): string {
            $sequence = DocumentSequence::query()
                ->where('document_type', $documentType)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = DocumentSequence::create([
                    'document_type' => $documentType,
                    'year' => $year,
                    'prefix' => $prefix,
                    'next_number' => 1,
                ]);
            }

            $number = (int) $sequence->next_number;
            $sequence->increment('next_number');

            return sprintf('%s-%d-%06d', $sequence->prefix, $year, $number);
        });
    }
}
