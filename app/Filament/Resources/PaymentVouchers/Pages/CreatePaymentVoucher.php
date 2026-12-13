<?php

namespace App\Filament\Resources\PaymentVouchers\Pages;

use App\Enums\VoucherType;
use App\Filament\Resources\PaymentVouchers\PaymentVoucherResource;
use App\Models\Customer;
use App\Services\FinanceDocumentService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePaymentVoucher extends CreateRecord
{
    protected static string $resource = PaymentVoucherResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return FinanceDocumentService::createPaymentVoucher(
            self::prepareVoucherData($data),
            auth()->user(),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepareVoucherData(array $data): array
    {
        $type = $data['type'] ?? null;
        $typeValue = $type instanceof VoucherType ? $type->value : $type;
        $data['type'] = $typeValue;

        if ($typeValue === VoucherType::Receipt->value && filled($data['customer_id'] ?? null)) {
            $customer = Customer::query()->find($data['customer_id']);
            $data['party_type'] = Customer::class;
            $data['party_id'] = $customer?->id;
            $data['party_name'] = $customer?->customer_name;
        }

        unset($data['customer_id']);

        return $data;
    }
}
