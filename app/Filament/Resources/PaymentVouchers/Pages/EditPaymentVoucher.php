<?php

namespace App\Filament\Resources\PaymentVouchers\Pages;

use App\Filament\Resources\PaymentVouchers\PaymentVoucherResource;
use App\Services\PaymentVoucherService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditPaymentVoucher extends EditRecord
{
    protected static string $resource = PaymentVoucherResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return PaymentVoucherService::update(
            $record,
            CreatePaymentVoucher::prepareVoucherData($data),
            auth()->user(),
        );
    }
}
