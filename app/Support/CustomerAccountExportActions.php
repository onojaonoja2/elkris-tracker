<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Order;
use App\Services\CustomerAccountExporter;
use Closure;
use Filament\Actions\Action;

class CustomerAccountExportActions
{
    public static function pdf(string $name = 'exportAccountPdf', ?Closure $resolveCustomer = null): Action
    {
        return self::make($name, 'Export PDF', 'heroicon-o-document-arrow-down', $resolveCustomer, fn (Customer $customer) => CustomerAccountExporter::pdf($customer));
    }

    public static function xlsx(string $name = 'exportAccountXlsx', ?Closure $resolveCustomer = null): Action
    {
        return self::make($name, 'Export Excel', 'heroicon-o-table-cells', $resolveCustomer, fn (Customer $customer) => CustomerAccountExporter::xlsx($customer));
    }

    private static function make(
        string $name,
        string $label,
        string $icon,
        ?Closure $resolveCustomer,
        Closure $exporter,
    ): Action {
        $action = Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color('gray');

        if ($resolveCustomer !== null) {
            return $action->action(function () use ($resolveCustomer, $exporter) {
                $customer = $resolveCustomer();

                return $customer instanceof Customer ? $exporter($customer) : null;
            });
        }

        return $action->action(function (Customer|Order $record) use ($exporter) {
            $customer = $record instanceof Order ? $record->customer : $record;

            return $customer instanceof Customer ? $exporter($customer) : null;
        });
    }
}
