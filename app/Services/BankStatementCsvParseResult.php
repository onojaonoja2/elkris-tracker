<?php

namespace App\Services;

class BankStatementCsvParseResult
{
    /**
     * @param  array<int, array{row: int, date: string, description: string, reference: ?string, type: string, amount: float}>  $rows
     * @param  array<int, string>  $errors
     */
    public function __construct(
        public array $rows = [],
        public array $errors = [],
    ) {}

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }
}
