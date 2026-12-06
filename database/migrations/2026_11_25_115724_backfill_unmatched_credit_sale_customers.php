<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('sales_records')
            ->where('is_credit', true)
            ->whereNull('customer_id')
            ->where(function ($query): void {
                $query->whereNotNull('customer_phone')
                    ->orWhereNotNull('customer_name');
            })
            ->orderBy('id')
            ->chunkById(200, function ($records): void {
                foreach ($records as $record) {
                    $name = filled($record->customer_name ?? null) ? trim($record->customer_name) : null;
                    $phone = $this->normalisePhone($record->customer_phone ?? null);

                    $customerId = $this->findCustomerId($phone, $name);

                    if (! $customerId) {
                        $customerId = DB::table('customers')->insertGetId([
                            'customer_name' => $name ?? 'Credit Customer',
                            'phone_number' => $phone,
                            'agent_id' => $record->agent_id ?? null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    DB::table('sales_records')
                        ->where('id', $record->id)
                        ->update([
                            'customer_id' => $customerId,
                            'updated_at' => now(),
                        ]);
                }
            });
    }

    public function down(): void
    {
        // Data backfill only.
    }

    private function findCustomerId(?string $phone, ?string $name): ?int
    {
        if ($phone) {
            $customerId = DB::table('customers')
                ->where('phone_number', $phone)
                ->value('id');

            if ($customerId) {
                return (int) $customerId;
            }
        }

        if ($name) {
            $customerId = DB::table('customers')
                ->whereRaw('LOWER(customer_name) = ?', [mb_strtolower($name)])
                ->value('id');

            if ($customerId) {
                return (int) $customerId;
            }
        }

        return null;
    }

    private function normalisePhone(?string $phone): ?string
    {
        if (blank($phone)) {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $phone);

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 10) {
            $digits = '0'.$digits;
        }

        return $digits;
    }
};
