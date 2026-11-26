<?php

namespace App\Services;

use App\Enums\GoodsReceiptStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\SupplierInvoiceMatchStatus;
use App\Models\GoodsReceiptNote;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class SupplierInvoiceMatchingService
{
    public static function match(Invoice $invoice, User $actor, bool $throwOnException = false): SupplierInvoiceMatchStatus
    {
        if ($invoice->type !== InvoiceType::Purchase || ! $invoice->purchase_order_id) {
            return $invoice->match_status ?? SupplierInvoiceMatchStatus::Unmatched;
        }

        $status = SupplierInvoiceMatchStatus::Matched;
        $notes = 'Matched to purchase order and goods receipt.';

        $order = PurchaseOrder::query()->with('items')->find($invoice->purchase_order_id);

        if (! $order) {
            $status = SupplierInvoiceMatchStatus::Exception;
            $notes = 'The linked purchase order no longer exists.';
        } elseif ($invoice->supplier_id && $order->supplier_id !== $invoice->supplier_id) {
            $status = SupplierInvoiceMatchStatus::Exception;
            $notes = 'The supplier on the invoice does not match the purchase order supplier.';
        } else {
            $receipts = GoodsReceiptNote::query()
                ->where('purchase_order_id', $order->id)
                ->where('status', GoodsReceiptStatus::Posted->value)
                ->with('items')
                ->get();

            if ($invoice->goods_receipt_note_id) {
                $receipts = $receipts->where('id', $invoice->goods_receipt_note_id);
            }

            if ($receipts->isEmpty()) {
                $status = SupplierInvoiceMatchStatus::Exception;
                $notes = 'No posted goods receipt exists for this purchase order.';
            } else {
                $receivedValue = round((float) $receipts->flatMap->items->sum(
                    fn ($item): float => max(0, (float) $item->quantity_received - (float) $item->quantity_rejected) * (float) $item->unit_cost
                ), 2);

                $priorInvoiced = round((float) Invoice::query()
                    ->where('purchase_order_id', $order->id)
                    ->whereKeyNot($invoice->id)
                    ->whereNot('status', InvoiceStatus::Void->value)
                    ->sum('subtotal'), 2);

                $tolerance = round($receivedValue * max(0, (float) config('procurement.invoice_match_tolerance_percent', 2)) / 100, 2);
                $cumulative = round($priorInvoiced + (float) $invoice->subtotal, 2);

                if ($cumulative > $receivedValue + $tolerance) {
                    $status = SupplierInvoiceMatchStatus::Exception;
                    $notes = sprintf(
                        'Invoice value %.2f exceeds received value %.2f (tolerance %.2f).',
                        $cumulative,
                        $receivedValue,
                        $tolerance,
                    );
                }
            }
        }

        $invoice->update([
            'match_status' => $status,
            'matched_at' => $status === SupplierInvoiceMatchStatus::Matched ? now() : null,
            'matched_by' => $status === SupplierInvoiceMatchStatus::Matched ? $actor->id : null,
            'match_notes' => $notes,
        ]);

        if ($throwOnException && $status === SupplierInvoiceMatchStatus::Exception) {
            throw ValidationException::withMessages([
                'status' => $notes,
            ]);
        }

        return $status;
    }

    public static function assertMatch(Invoice $invoice, User $actor): void
    {
        self::match($invoice, $actor, true);
    }
}
