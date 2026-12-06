<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Throwable;

class BankStatementCsvParser
{
    /**
     * @var array<string, list<string>>
     */
    private const HEADER_ALIASES = [
        'date' => ['date', 'transaction date', 'trans date', 'value date', 'posting date'],
        'description' => ['description', 'narration', 'narrative', 'details', 'particulars', 'remarks', 'transaction details'],
        'reference' => ['reference', 'ref', 'transaction reference', 'cheque no', 'cheque number', 'cheque'],
        'type' => ['type', 'transaction type', 'dr cr', 'drcr'],
        'amount' => ['amount', 'transaction amount', 'value', 'amount ngn'],
        'debit' => ['debit', 'withdrawal', 'withdrawals', 'dr', 'debit amount'],
        'credit' => ['credit', 'deposit', 'deposits', 'cr', 'credit amount'],
    ];

    /**
     * @var list<string>
     */
    private const DATE_FORMATS = [
        'd/m/Y',
        'd-m-Y',
        'j/n/Y',
        'j-n-Y',
        'd/m/y',
        'd-m-y',
        'Y-m-d',
        'Y/m/d',
        'd M Y',
        'd-M-Y',
    ];

    public function parse(string $contents): BankStatementCsvParseResult
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return new BankStatementCsvParseResult(errors: [1 => 'The CSV file could not be read.']);
        }

        fwrite($stream, $contents);
        rewind($stream);

        $header = null;
        $headerRowNumber = 0;
        $rowNumber = 0;
        $rows = [];
        $errors = [];

        while (($values = fgetcsv($stream, 0, ',', '"', '\\')) !== false) {
            $rowNumber++;

            if ($this->isEmptyRow($values)) {
                continue;
            }

            if ($header === null) {
                $header = $this->mapHeader($values);
                $headerRowNumber = $rowNumber;

                if (! isset($header['date'])) {
                    $errors[$headerRowNumber] = 'The CSV must include a date column.';
                }

                if (! isset($header['amount']) && ! isset($header['debit']) && ! isset($header['credit'])) {
                    $errors[$headerRowNumber] = 'The CSV must include an amount column or debit/credit columns.';
                }

                if (isset($errors[$headerRowNumber])) {
                    break;
                }

                continue;
            }

            $row = $this->mapRow($values, $header);

            if ($this->isRepeatedHeader($row)) {
                continue;
            }

            $dateValue = trim((string) ($row['date'] ?? ''));
            $description = trim((string) ($row['description'] ?? ''));
            $reference = trim((string) ($row['reference'] ?? ''));

            if ($dateValue === '') {
                if ($this->isSummaryText($description) || $this->rowHasNoAmounts($row)) {
                    continue;
                }

                $errors[$rowNumber] = 'The date is required.';

                continue;
            }

            $date = $this->parseDate($dateValue);

            if ($date === null) {
                if ($this->isSummaryText($dateValue) || $this->isSummaryText($description)) {
                    continue;
                }

                $errors[$rowNumber] = "The date '{$dateValue}' is not valid.";

                continue;
            }

            $parsed = $this->parseTransactionAmount($row);

            if (is_string($parsed)) {
                $errors[$rowNumber] = $parsed;

                continue;
            }

            $rows[] = [
                'row' => $rowNumber,
                'date' => $date,
                'description' => $description !== '' ? $description : 'Bank statement line',
                'reference' => $reference !== '' ? $reference : null,
                'type' => $parsed['type'],
                'amount' => $parsed['amount'],
            ];
        }

        fclose($stream);

        if ($header === null && $errors === []) {
            $errors[1] = 'The CSV file is empty.';
        }

        return new BankStatementCsvParseResult($rows, $errors);
    }

    /**
     * @param  list<string|null>  $values
     * @return array<string, int>
     */
    private function mapHeader(array $values): array
    {
        $header = [];

        foreach ($values as $index => $value) {
            $canonical = $this->canonicalHeader($value);

            if ($canonical !== null && ! isset($header[$canonical])) {
                $header[$canonical] = $index;
            }
        }

        return $header;
    }

    private function canonicalHeader(?string $value): ?string
    {
        $normalised = strtolower(trim((string) $value));
        $normalised = preg_replace('/[^a-z0-9]+/', ' ', $normalised) ?? $normalised;
        $normalised = trim(preg_replace('/\s+/', ' ', $normalised) ?? $normalised);

        foreach (self::HEADER_ALIASES as $canonical => $aliases) {
            if (in_array($normalised, $aliases, true)) {
                return $canonical;
            }
        }

        return null;
    }

    /**
     * @param  list<string|null>  $values
     * @param  array<string, int>  $header
     * @return array<string, string|null>
     */
    private function mapRow(array $values, array $header): array
    {
        $row = [];

        foreach ($header as $key => $index) {
            $row[$key] = isset($values[$index]) ? trim((string) $values[$index]) : null;
        }

        return $row;
    }

    /**
     * @param  array<string, string|null>  $row
     */
    private function isRepeatedHeader(array $row): bool
    {
        $date = strtolower(trim((string) ($row['date'] ?? '')));

        return $date === 'date';
    }

    private function isSummaryText(string $value): bool
    {
        return preg_match(
            '/\b(opening balance|closing balance|brought forward|carried forward|balance b\/?f|balance c\/?f|total)\b/i',
            $value,
        ) === 1;
    }

    /**
     * @param  array<string, string|null>  $row
     */
    private function rowHasNoAmounts(array $row): bool
    {
        foreach (['amount', 'debit', 'credit'] as $key) {
            if (trim((string) ($row[$key] ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    private function parseDate(string $value): ?string
    {
        $value = trim($value);

        foreach (self::DATE_FORMATS as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);

                if ($date !== false && $date->format($format) === $value) {
                    return $date->toDateString();
                }
            } catch (Throwable) {
                // Try the next format.
            }
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, string|null>  $row
     * @return array{type: string, amount: float}|string
     */
    private function parseTransactionAmount(array $row): array|string
    {
        $debit = $this->parseAmount($row['debit'] ?? null);
        $credit = $this->parseAmount($row['credit'] ?? null);

        if ($debit !== null || $credit !== null) {
            if ($debit !== null && $debit < 0) {
                $debit = abs($debit);
            }

            if ($credit !== null && $credit < 0) {
                $credit = abs($credit);
            }

            if (($debit ?? 0) > 0 && ($credit ?? 0) > 0) {
                return 'Enter either a debit or a credit amount, not both.';
            }

            if (($debit ?? 0) > 0) {
                return ['type' => 'debit', 'amount' => (float) $debit];
            }

            if (($credit ?? 0) > 0) {
                return ['type' => 'credit', 'amount' => (float) $credit];
            }

            return 'The debit or credit amount is required.';
        }

        $amount = $this->parseAmount($row['amount'] ?? null);

        if ($amount === null || $amount === 0.0) {
            return 'The amount is required.';
        }

        $type = $this->parseType($row['type'] ?? null);

        if ($type === null) {
            if ($amount < 0) {
                return ['type' => 'debit', 'amount' => abs($amount)];
            }

            $suffix = strtolower((string) ($row['amount'] ?? ''));

            if (preg_match('/\bdr\b/i', $suffix) === 1) {
                return ['type' => 'debit', 'amount' => abs($amount)];
            }

            if (preg_match('/\bcr\b/i', $suffix) === 1) {
                return ['type' => 'credit', 'amount' => abs($amount)];
            }

            return 'The type is required when using a single amount column. Use credit/deposit or debit/withdrawal, or use debit and credit columns.';
        }

        return ['type' => $type, 'amount' => abs($amount)];
    }

    private function parseType(?string $value): ?string
    {
        $value = strtolower(trim((string) $value));

        if (in_array($value, ['credit', 'deposit', 'deposits', 'inflow', 'cr', 'c'], true)) {
            return 'credit';
        }

        if (in_array($value, ['debit', 'withdrawal', 'withdrawals', 'outflow', 'dr', 'd'], true)) {
            return 'debit';
        }

        return null;
    }

    private function parseAmount(?string $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $value = str_replace(['₦', 'NGN', 'N', ' ', ','], '', $value);
        $negative = false;

        if (preg_match('/^\((.*)\)$/', $value, $matches) === 1) {
            $negative = true;
            $value = $matches[1];
        }

        $value = preg_replace('/[^0-9.\-]/', '', $value) ?? '';

        if ($value === '' || ! is_numeric($value)) {
            return null;
        }

        $amount = (float) $value;

        return $negative ? -abs($amount) : $amount;
    }

    /**
     * @param  list<string|null>  $values
     */
    private function isEmptyRow(array $values): bool
    {
        foreach ($values as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }
}
