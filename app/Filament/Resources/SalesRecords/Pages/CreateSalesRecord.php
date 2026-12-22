<?php

namespace App\Filament\Resources\SalesRecords\Pages;

use App\Enums\PriceTier;
use App\Filament\Resources\SalesRecords\SalesRecordResource;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Services\CustomerResolver;
use App\Services\PriceResolver;
use App\Services\SalesRecordService;
use App\Support\ProductLinePricing;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class CreateSalesRecord extends CreateRecord
{
    protected static string $resource = SalesRecordResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['agent_id'] = auth()->id();
        $data['agent_type'] = auth()->user()->getPrimaryRole();
        $data['products'] = $this->normaliseCartonLines($data['products'] ?? [], $data['price_tier'] ?? null);
        unset($data['price_tier']);
        $data = $this->linkCreditCustomer($data);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function linkCreditCustomer(array $data): array
    {
        if (empty($data['is_credit'])) {
            unset($data['customer_state_id']);

            return $data;
        }

        $stateId = isset($data['customer_state_id']) ? (int) $data['customer_state_id'] : null;

        $customer = CustomerResolver::resolveForCreditSale(
            isset($data['customer_id']) ? (int) $data['customer_id'] : null,
            $data['customer_name'] ?? null,
            $data['customer_phone'] ?? null,
            auth()->id(),
            $stateId,
        );

        unset($data['customer_state_id']);

        if (! $customer) {
            return $data;
        }

        $data['customer_id'] = $customer->id;
        $data['customer_name'] = $customer->customer_name;
        $data['customer_phone'] = $customer->phone_number;

        return $data;
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @return array<int, array<string, mixed>>
     */
    private function normaliseCartonLines(array $products, mixed $priceTier = null): array
    {
        $tier = PriceTier::resolve($priceTier);

        return array_map(function (array $product) use ($tier): array {
            $productType = ProductType::where('name', $product['product_name'] ?? null)->first();
            $cartonQuantity = $productType?->cartonQuantityFor((int) ($product['grammage'] ?? 0)) ?? 1;
            $cartons = (int) ($product['cartons'] ?? 0);
            $pieces = (int) ($product['pieces'] ?? 0);

            $product['carton_quantity'] = $cartonQuantity;
            $product['price_tier'] = $product['price_tier'] ?? $tier->value;

            if (blank($product['carton_price'] ?? null)) {
                $product['carton_price'] = $productType
                    ? PriceResolver::cartonPrice($productType, (int) ($product['grammage'] ?? 0), null, $tier)
                    : null;
            }

            $resolvedCartonPrice = filled($product['carton_price'] ?? null) ? (float) $product['carton_price'] : null;
            $unitPrice = (float) ($product['price'] ?? 0);

            if ($unitPrice <= 0) {
                $unitPrice = ProductLinePricing::resolveUnitPrice(null, $resolvedCartonPrice, $cartonQuantity)
                    ?? (float) (PriceResolver::unitPrice($productType, (int) ($product['grammage'] ?? 0), null, $tier) ?? 0);
            }

            if ($unitPrice > 0) {
                $product['price'] = round($unitPrice, 2);
            }

            if (($cartons + $pieces) > 0) {
                $product['quantity'] = ProductLinePricing::quantityFromCartons($cartons, $pieces, $cartonQuantity);
            }

            return $product;
        }, $products);
    }

    protected function handleRecordCreation(array $data): SalesRecord
    {
        try {
            return SalesRecordService::submitSale($data);
        } catch (ValidationException $e) {
            Notification::make()
                ->danger()
                ->title('Sales record could not be created')
                ->body(implode(' ', Arr::flatten($e->errors())))
                ->send();

            throw $e;
        }
    }

    protected function afterCreate(): void
    {
        $this->dispatch('refresh-dashboard');
    }

    protected function getCreatedNotification(): ?Notification
    {
        $warehouseFulfilled = $this->record->requiresWarehouseAllocation();

        return Notification::make()
            ->success()
            ->title('Sales record submitted successfully')
            ->body($warehouseFulfilled
                ? 'Stock request submitted and will be fulfilled from the warehouse upon approval.'
                : 'Stock deducted and record is pending verification.');
    }
}
