<?php

namespace App\Services;

class BankStatementCsvImportResult
{
    /**
     * @param  array<int, string>  $errors
     */
    public function __construct(
        public int $imported = 0,
        public int $duplicates = 0,
        public array $errors = [],
    ) {}

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function errorSummary(int $limit = 5): string
    {
        $errors = array_slice($this->errors, 0, $limit, true);
        $summary = [];

        foreach ($errors as $row => $message) {
            $summary[] = "Row {$row}: {$message}";
        }

        $remaining = count($this->errors) - count($errors);

        if ($remaining > 0) {
            $summary[] = "...and {$remaining} more row error(s).";
        }

        return implode("\n", $summary);
    }
}
