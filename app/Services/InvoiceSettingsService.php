<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InvoiceSettingsService
{
    public const LOGO_KEY = 'invoice_logo_path';

    public const DEFAULT_NUMBER_KEY = 'invoice_default_number';

    public const OFFICES_KEY = 'invoice_offices';

    public const LOGO_DISK = 's3';

    public const LOGO_DIRECTORY = 'settings/invoice';

    /**
     * @return array<int, array{key: string, name: string, address: string, is_default: bool}>
     */
    public static function offices(): array
    {
        $raw = Setting::getValue(self::OFFICES_KEY, '[]');

        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        if (! is_array($decoded)) {
            return [];
        }

        $offices = [];

        foreach ($decoded as $office) {
            if (! is_array($office)) {
                continue;
            }

            $name = trim((string) ($office['name'] ?? ''));
            $address = trim((string) ($office['address'] ?? ''));

            if ($name === '' || $address === '') {
                continue;
            }

            $offices[] = [
                'key' => filled($office['key'] ?? null) ? (string) $office['key'] : (string) Str::uuid(),
                'name' => $name,
                'address' => $address,
                'is_default' => (bool) ($office['is_default'] ?? false),
            ];
        }

        return $offices;
    }

    /**
     * @return array<string, string>
     */
    public static function officeOptions(): array
    {
        return collect(self::offices())
            ->mapWithKeys(fn (array $office): array => [$office['key'] => $office['name']])
            ->all();
    }

    /**
     * @return array{key: string, name: string, address: string, is_default: bool}|null
     */
    public static function defaultOffice(): ?array
    {
        $offices = self::offices();

        if ($offices === []) {
            return null;
        }

        foreach ($offices as $office) {
            if ($office['is_default']) {
                return $office;
            }
        }

        return $offices[0];
    }

    public static function defaultOfficeKey(): ?string
    {
        return self::defaultOffice()['key'] ?? null;
    }

    /**
     * @return array{key: string, name: string, address: string, is_default: bool}|null
     */
    public static function resolveOffice(?string $key): ?array
    {
        $selectedKey = filled($key) ? trim((string) $key) : null;

        if ($selectedKey !== null) {
            foreach (self::offices() as $office) {
                if ($office['key'] === $selectedKey) {
                    return $office;
                }
            }
        }

        return self::defaultOffice();
    }

    /**
     * @return array{key: ?string, name: ?string, address: ?string}|null
     */
    public static function officeForInvoice(Invoice $invoice): ?array
    {
        if (filled($invoice->office_address)) {
            return [
                'key' => $invoice->office_key,
                'name' => $invoice->office_name,
                'address' => $invoice->office_address,
            ];
        }

        $default = self::defaultOffice();

        if (! $default) {
            return null;
        }

        return [
            'key' => $default['key'],
            'name' => $default['name'],
            'address' => $default['address'],
        ];
    }

    public static function defaultNumber(): ?string
    {
        $value = Setting::getValue(self::DEFAULT_NUMBER_KEY);

        return filled($value) ? trim((string) $value) : null;
    }

    public static function logoPath(): ?string
    {
        $value = Setting::getValue(self::LOGO_KEY);

        return filled($value) ? (string) $value : null;
    }

    public static function logoDataUri(): ?string
    {
        $path = self::logoPath();

        if (! $path) {
            return null;
        }

        try {
            $disk = Storage::disk(self::LOGO_DISK);

            if (! $disk->exists($path)) {
                return null;
            }

            $contents = $disk->get($path);
            $mime = $disk->mimeType($path) ?: 'image/png';

            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
                $mime = 'image/png';
            }

            return 'data:'.$mime.';base64,'.base64_encode($contents);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $offices
     */
    public static function save(
        ?string $logoPath,
        ?string $defaultNumber,
        array $offices,
    ): void {
        Setting::setValue(self::LOGO_KEY, $logoPath);
        Setting::setValue(self::DEFAULT_NUMBER_KEY, $defaultNumber);
        Setting::setValue(self::OFFICES_KEY, json_encode(self::normaliseOfficesForStorage($offices)));
    }

    /**
     * @param  array<int, array<string, mixed>>  $offices
     * @return array<int, array{key: string, name: string, address: string, is_default: bool}>
     */
    public static function normaliseOfficesForStorage(array $offices): array
    {
        $normalised = [];

        foreach ($offices as $office) {
            if (! is_array($office)) {
                continue;
            }

            $name = trim((string) ($office['name'] ?? ''));
            $address = trim((string) ($office['address'] ?? ''));

            if ($name === '' || $address === '') {
                continue;
            }

            $normalised[] = [
                'key' => filled($office['key'] ?? null) ? (string) $office['key'] : (string) Str::uuid(),
                'name' => $name,
                'address' => $address,
                'is_default' => (bool) ($office['is_default'] ?? false),
            ];
        }

        if ($normalised !== []) {
            $hasDefault = collect($normalised)->contains(fn (array $office): bool => $office['is_default']);

            if (! $hasDefault) {
                $normalised[0]['is_default'] = true;
            } else {
                $defaultFound = false;

                foreach ($normalised as $index => $office) {
                    if ($office['is_default'] && ! $defaultFound) {
                        $defaultFound = true;

                        continue;
                    }

                    if ($office['is_default']) {
                        $normalised[$index]['is_default'] = false;
                    }
                }
            }
        }

        return $normalised;
    }
}
