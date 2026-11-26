<?php

namespace App\Enums;

use Carbon\CarbonInterface;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Carbon;

enum ReportFrequency: string implements HasLabel
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    public function getLabel(): string
    {
        return match ($this) {
            self::Daily => 'Daily',
            self::Weekly => 'Weekly',
            self::Monthly => 'Monthly',
        };
    }

    public function nextRunAt(?CarbonInterface $from = null): Carbon
    {
        $from = $from ? Carbon::parse($from) : now();

        return match ($this) {
            self::Daily => $from->copy()->addDay()->setTime(6, 0),
            self::Weekly => $from->copy()->addWeek()->startOfWeek()->setTime(6, 0),
            self::Monthly => $from->copy()->addMonthNoOverflow()->startOfMonth()->setTime(6, 0),
        };
    }

    public function lookbackStart(?CarbonInterface $from = null): Carbon
    {
        $from = $from ? Carbon::parse($from) : now();

        return match ($this) {
            self::Daily => $from->copy()->subDay(),
            self::Weekly => $from->copy()->subWeek(),
            self::Monthly => $from->copy()->subMonthNoOverflow(),
        };
    }
}
