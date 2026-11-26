<?php

namespace App\Filament\Resources\GoodsReceiptNotes\Pages;

use App\Enums\StockBatchStatus;
use App\Filament\Resources\GoodsReceiptNotes\GoodsReceiptNoteResource;
use App\Models\PurchaseOrder;
use App\Services\GoodsReceiptService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateGoodsReceiptNote extends CreateRecord
{
    protected static string $resource = GoodsReceiptNoteResource::class;

    public function mount(): void
    {
        parent::mount();

        $orderId = request()->integer('purchase_order_id');

        if ($orderId <= 0) {
            return;
        }

        $order = PurchaseOrder::query()->with('items')->find($orderId);

        if (! $order) {
            return;
        }

        $this->form->fill([
            'purchase_order_id' => $order->id,
            'warehouse_id' => $order->warehouse_id,
            'received_date' => now()->toDateString(),
            'items' => $order->items->map(fn ($item): array => [
                'purchase_order_item_id' => $item->id,
                'product_type_id' => $item->product_type_id,
                'description' => $item->description,
                'grammage' => $item->grammage,
                'quantity_received' => (float) $item->remainingQuantity(),
                'quantity_rejected' => 0,
                'unit_cost' => (float) $item->unit_price,
                'batch_number' => null,
                'manufacturing_date' => null,
                'expiry_date' => null,
                'batch_status' => StockBatchStatus::Available->value,
            ])->all(),
        ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        return GoodsReceiptService::create($data, auth()->user());
    }
}
