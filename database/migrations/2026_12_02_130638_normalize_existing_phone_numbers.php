<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<string, string>
     */
    private array $phoneColumns = [
        'users' => 'phone',
        'customers' => 'phone_number',
        'drivers' => 'phone',
        'employees' => 'phone',
        'suppliers' => 'phone',
        'warehouses' => 'phone',
    ];

    public function up(): void
    {
        foreach ($this->phoneColumns as $table => $column) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::table($table)
                ->whereNotNull($column)
                ->where($column, '<>', '')
                ->orderBy('id')
                ->get()
                ->each(function (object $record) use ($table, $column): void {
                    $normalized = $this->normalize((string) $record->{$column});

                    if ($normalized !== null && $normalized !== (string) $record->{$column}) {
                        DB::table($table)
                            ->where('id', $record->id)
                            ->update([$column => $normalized]);
                    }
                });
        }
    }

    public function down(): void
    {
        // The original formatting cannot be restored safely.
    }

    private function normalize(string $value): ?string
    {
        $digits = preg_replace('/\D/', '', $value) ?? '';

        if (strlen($digits) === 10) {
            return '0'.$digits;
        }

        if (strlen($digits) === 13 && str_starts_with($digits, '234')) {
            return '0'.substr($digits, 3);
        }

        if (strlen($digits) === 11) {
            return $digits;
        }

        return null;
    }
};
