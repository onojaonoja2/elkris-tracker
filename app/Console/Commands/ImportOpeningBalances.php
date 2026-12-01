<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\OpeningBalanceImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

class ImportOpeningBalances extends Command
{
    protected $signature = 'finance:import-opening-balances
        {file? : Path to a CSV or XLSX opening balance file}
        {--date= : Posting date, defaults to 1 January of the current year}
        {--user= : User ID to attribute the journal entry to}
        {--template= : Write a CSV template of balance-sheet accounts and exit}
        {--force : Import even when opening balances already exist}';

    protected $description = 'Import balanced legacy opening balances into the general ledger';

    public function handle(): int
    {
        if ($this->option('template')) {
            return $this->writeTemplate((string) $this->option('template'));
        }

        $file = $this->argument('file');

        if (blank($file)) {
            $this->error('Provide an opening balance file or use --template to generate one.');

            return self::FAILURE;
        }

        $path = File::exists($file) ? $file : base_path($file);

        if (! File::exists($path)) {
            $this->error('Opening balance file not found: '.$file);

            return self::FAILURE;
        }

        try {
            $date = Carbon::parse($this->option('date') ?: now()->startOfYear());
        } catch (\Throwable) {
            $this->error('The --date option must be a valid date.');

            return self::FAILURE;
        }

        $actor = $this->resolveActor();

        try {
            $result = OpeningBalanceImportService::import(
                $path,
                $date,
                $actor,
                (bool) $this->option('force'),
            );
        } catch (ValidationException $exception) {
            $this->error(collect($exception->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }

        $this->info('Opening balances imported successfully.');
        $this->table(['Field', 'Value'], [
            ['Journal', $result['entry']->reference],
            ['Date', $date->format('d/m/Y')],
            ['Lines', $result['lines']],
            ['Total Debits', number_format($result['debit'], 2)],
            ['Total Credits', number_format($result['credit'], 2)],
        ]);

        return self::SUCCESS;
    }

    private function writeTemplate(string $path): int
    {
        $isAbsolute = str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1;

        $path = $isAbsolute ? $path : base_path($path);

        try {
            OpeningBalanceImportService::writeTemplate($path);
        } catch (ValidationException $exception) {
            $this->error(collect($exception->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }

        $this->info('Opening balance template written to '.$path);

        return self::SUCCESS;
    }

    private function resolveActor(): ?User
    {
        if ($this->option('user')) {
            return User::query()->find((int) $this->option('user'));
        }

        return User::query()
            ->whereIn('role', ['admin', 'general_manager', 'accountant', 'auditor'])
            ->orderBy('id')
            ->first();
    }
}
