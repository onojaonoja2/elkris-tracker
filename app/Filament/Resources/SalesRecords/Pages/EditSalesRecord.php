<?php

namespace App\Filament\Resources\SalesRecords\Pages;

use App\Enums\PriceTier;
use App\Filament\Resources\SalesRecords\SalesRecordResource;
use App\Models\ProductType;
use App\Services\CustomerResolver;
use App\Services\PriceResolver;
use App\Services\SalesRecordDeletionService;
use App\Support\ProductLinePricing;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class EditSalesRecord extends EditRecord
{
    protected static string $resource = SalesRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('deleteSalesRecord')
                ->label('Delete')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible(fn (): bool => auth()->user()?->hasRole('admin') ?? false)
                ->form([
                    Textarea::make('reason')
                        ->label('Reason for deletion')
                        ->helperText('This is recorded on the reversal entries and related financial documents.')
                        ->required()
                        ->rows(3),
                ])
                ->modalHeading('Permanently delete this sales record')
                ->modalDescription('Stock, agent balances, invoices, vouchers, collections and uploaded files will be reversed or removed. This cannot be undone.')
                ->modalSubmitActionLabel('Delete Sales Record')
                ->action(function (array $data): void {
                    try {
                        SalesRecordDeletionService::delete($this->getRecord(), auth()->id(), $data['reason']);
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Sales record could not be deleted')
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Sales record deleted')
                        ->send();

                    $this->redirect(SalesRecordResource::getUrl('index'));
                }),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $products = $data['products'] ?? [];
        $data['price_tier'] = collect($products)->first()['price_tier'] ?? PriceTier::Retail->value;

        $data['products'] = array_map(function (array $product): array {
            $productType = ProductType::where('name', $product['product_name'] ?? null)->first();
            $cartonQuantity = $productType?->cartonQuantityFor((int) ($product['grammage'] ?? 0)) ?? 1;

            if (array_key_exists('cartons', $product) && array_key_exists('pieces', $product)) {
                $product['carton_quantity'] = $product['carton_quantity'] ?? $cartonQuantity;

                return $product;
            }

            $quantity = (int) ($product['quantity'] ?? 0);

            $product['cartons'] = intdiv($quantity, $cartonQuantity);
            $product['pieces'] = $quantity % $cartonQuantity;
            $product['carton_quantity'] = $product['carton_quantity'] ?? $cartonQuantity;

            return $product;
        }, $products);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['products'] = $this->normaliseCartonLines($data['products'] ?? [], $data['price_tier'] ?? null);
        unset($data['price_tier']);
        $data['total_value'] = round(ProductLinePricing::total($data['products']), 2);
        $data = $this->linkCreditCustomer($data);

        if (($data['is_credit'] ?? false) && blank($this->record->credit_status)) {
            $data['credit_status'] = 'pending_payment';
        }

        if (empty($data['is_credit'])) {
            $data['credit_status'] = null;
            $data['expected_collection_date'] = null;

            if ($this->record->credit_authorization_path) {
                Storage::disk('s3')->delete($this->record->credit_authorization_path);
            }

            $data['credit_authorization_path'] = null;
            $data['credit_authorization_original_name'] = null;
        } else {
            $oldAuthorizationPath = $this->record->credit_authorization_path;
            $newAuthorizationPath = $data['credit_authorization_path'] ?? $oldAuthorizationPath;

            if ($oldAuthorizationPath && $newAuthorizationPath !== $oldAuthorizationPath) {
                Storage::disk('s3')->delete($oldAuthorizationPath);
            }
        }

        if (! in_array($this->record->status, ['approved', 'rejected'], true)) {
            $data['status'] = 'pending';
        }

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

    protected function afterSave(): void
    {
        $this->dispatch('refresh-dashboard');
    }

    public function getFormActions(): array
    {
        if ($this->getRecord()->isLocked()) {
            return [];
        }

        return parent::getFormActions();
    }

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        if ($this->getRecord()->isLocked()) {
            throw new \Exception('Cannot modify a locked sales record.');
        }

        parent::save($shouldRedirect, $shouldSendSavedNotification);
    }

    protected function getRedirectUrl(): ?string
    {
        if ($this->getRecord()->isLocked()) {
            return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()->getKey()]);
        }

        return parent::getRedirectUrl();
    }
}
