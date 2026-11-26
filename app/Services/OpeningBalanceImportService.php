<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

class OpeningBalanceImportService
{
    /**
     * @return array{entry: JournalEntry, lines: int, debit: float, credit: float}
     */
    public static function import(
        string $path,
        CarbonInterface $date,
        ?User $actor = null,
        bool $force = false,
    ): array {
        if (! File::exists($path)) {
            throw ValidationException::withMessages([
                'file' => 'The opening balance file does not exist.',
            ]);
        }

        if (! $force && JournalEntry::query()
            ->where('description', 'Opening balances')
            ->where('status', '!=', 'reversed')
            ->exists()) {
            throw ValidationException::withMessages([
                'file' => 'Opening balances have already been imported. Use --force to import another opening balance entry.',
            ]);
        }

        $rows = self::readRows($path);
        $lines = self::prepareLines($rows);

        $debit = round(array_sum(array_column($lines, 'debit')), 2);
        $credit = round(array_sum(array_column($lines, 'credit')), 2);

        if ($debit <= 0) {
            throw ValidationException::withMessages([
                'file' => 'The opening balance file contains no debit or credit amounts.',
            ]);
        }

        if (abs($debit - $credit) >= 0.005) {
            throw ValidationException::withMessages([
                'file' => "Opening balances are not balanced. Debits {$debit} do not equal credits {$credit}.",
            ]);
        }

        $entry = AccountingService::createEntry([
            'entry_date' => Carbon::parse($date),
            'description' => 'Opening balances',
            'reference' => DocumentNumberService::next('opening_balance', Carbon::parse($date)),
            'lines' => $lines,
        ], $actor);

        return [
            'entry' => $entry,
            'lines' => count($lines),
            'debit' => $debit,
            'credit' => $credit,
        ];
    }

    public static function writeTemplate(string $path): string
    {
        $directory = dirname($path);

        if (! File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $handle = fopen($path, 'w');

        if ($handle === false) {
            throw ValidationException::withMessages([
                'template' => 'Unable to create the opening balance template.',
            ]);
        }

        fputcsv($handle, ['account_code', 'account_name', 'debit', 'credit', 'description']);

        Account::query()
            ->active()
            ->whereIn('type', [AccountType::Asset->value, AccountType::Liability->value, AccountType::Equity->value])
            ->orderBy('code')
            ->each(function (Account $account) use ($handle): void {
                fputcsv($handle, [$account->code, $account->name, 0, 0, '']);
            });

        fclose($handle);

        return $path;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private static function readRows(string $path): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($extension === 'xlsx') {
            $reader = new XlsxReader;
        } else {
            $reader = new CsvReader;
        }

        $reader->open($path);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $values = [];

                foreach ($row->getCells() as $cell) {
                    $values[] = $cell->getValue();
                }

                if (array_filter($values, fn (mixed $value): bool => filled($value)) !== []) {
                    $rows[] = $values;
                }
            }

            break;
        }

        $reader->close();

        if ($rows === []) {
            throw ValidationException::withMessages([
                'file' => 'The opening balance file is empty.',
            ]);
        }

        return $rows;
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private static function prepareLines(array $rows): array
    {
        $header = array_map(
            fn (mixed $value): string => self::normaliseHeader((string) $value),
            array_shift($rows),
        );

        $required = ['account_code', 'debit', 'credit'];

        foreach ($required as $column) {
            if (! in_array($column, $header, true)) {
                throw ValidationException::withMessages([
                    'file' => "The opening balance file is missing the {$column} column.",
                ]);
            }
        }

        $indexes = array_flip($header);
        $lines = [];
        $errors = [];

        foreach ($rows as $rowNumber => $row) {
            $code = self::cellValue($row, $indexes['account_code']);

            if (blank($code)) {
                continue;
            }

            $account = Account::query()->where('code', self::accountCode($code))->first();

            if (! $account) {
                $errors[] = 'Row '.($rowNumber + 2).': account code '.$code.' does not exist.';

                continue;
            }

            $debit = self::parseAmount(self::cellValue($row, $indexes['debit']));
            $credit = self::parseAmount(self::cellValue($row, $indexes['credit']));

            if ($debit < 0) {
                $credit += abs($debit);
                $debit = 0.0;
            }

            if ($credit < 0) {
                $debit += abs($credit);
                $credit = 0.0;
            }

            if ($debit <= 0 && $credit <= 0) {
                continue;
            }

            if ($debit > 0 && $credit > 0) {
                $errors[] = 'Row '.($rowNumber + 2).': a line cannot contain both debit and credit.';

                continue;
            }

            $description = isset($indexes['description'])
                ? trim((string) self::cellValue($row, $indexes['description']))
                : '';

            $lines[] = [
                'account_id' => $account->id,
                'description' => $description !== '' ? $description : 'Opening balance - '.$account->name,
                'debit' => round($debit, 2),
                'credit' => round($credit, 2),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages([
                'file' => implode(' ', $errors),
            ]);
        }

        if ($lines === []) {
            throw ValidationException::withMessages([
                'file' => 'The opening balance file contains no usable account lines.',
            ]);
        }

        return $lines;
    }

    private static function normaliseHeader(string $header): string
    {
        $header = str_replace("\xEF\xBB\xBF", '', $header);

        return strtolower(str_replace([' ', '-'], '_', trim($header)));
    }

    private static function accountCode(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            return (string) (int) $value;
        }

        return trim((string) $value);
    }

    private static function parseAmount(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $normalised = str_replace([',', '₦', '$', ' ', "\u{00A0}"], '', (string) $value);

        return is_numeric($normalised) ? (float) $normalised : 0.0;
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private static function cellValue(array $row, int $index): mixed
    {
        return $row[$index] ?? null;
    }
}
