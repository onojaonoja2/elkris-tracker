<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\TrialOrderStatus;
use App\Models\AgentStock;
use App\Models\ProductType;
use App\Models\TrialOrder;
use App\Models\User;
use App\Support\ProductTypeOptions;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class TrialOrderService
{
    public function approveByAccountant(TrialOrder $record, ?string $notes): ?Notification
    {
        $products = $record->products ?? [];

        ProductTypeOptions::assertAgentVisibleLines($products);

        DB::transaction(function () use ($record, $products, $notes) {
            foreach ($products as $product) {
                $productName = $product['product_name'] ?? null;
                $grammage = $product['grammage'] ?? null;
                $quantity = $product['quantity'] ?? 0;

                if (! $productName || ! $grammage || $quantity <= 0) {
                    continue;
                }

                if ($record->agent_id) {
                    $agentStock = AgentStock::where('user_id', $record->agent_id)
                        ->where('product_name', $productName)
                        ->where('grammage', $grammage)
                        ->lockForUpdate()
                        ->first();

                    if (! $agentStock || $agentStock->quantity < $quantity) {
                        return Notification::make()
                            ->danger()
                            ->title('Insufficient agent stock')
                            ->body("Agent doesn't have enough {$productName} (".ProductType::formatGrammage(ProductType::where('name', $productName)->first(), (int) $grammage).'). Available: '.($agentStock->quantity ?? 0));
                    }

                    $agentStock->decrement('quantity', $quantity);
                }
            }

            if ($record->agent_id) {
                $record->agent?->increment('stock_balance', $record->total_value);
            }

            $record->update([
                'status' => TrialOrderStatus::Approved,
                'accountant_verified_at' => now(),
                'accountant_verified_by' => auth()->id(),
                'accountant_notes' => $notes,
                'payment_status' => PaymentStatus::Completed,
            ]);
        });

        Notification::make()->title('Trial order approved and stock deducted')->success()->send();

        return null;
    }

    public function rejectByAccountant(TrialOrder $record, string $reason): void
    {
        $record->update([
            'status' => TrialOrderStatus::Rejected,
            'accountant_verified_at' => now(),
            'accountant_verified_by' => auth()->id(),
            'accountant_notes' => $reason,
        ]);

        Notification::make()->title('Trial order rejected')->danger()->send();
    }

    public function actorCanResubmitReceipt(TrialOrder $record, ?User $actor = null): bool
    {
        $actor ??= auth()->user();

        if (! $actor || $record->isLocked()) {
            return false;
        }

        if (! in_array($record->status, [
            TrialOrderStatus::Pending,
            TrialOrderStatus::ReceiptUploaded,
            TrialOrderStatus::Rejected,
        ], true)) {
            return false;
        }

        if ($actor->hasRole('admin')) {
            return true;
        }

        return (int) $record->agent_id === (int) $actor->id
            && $actor->canResubmitReceipts();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function resubmitReceipt(TrialOrder $record, array $data, User $actor): void
    {
        DB::transaction(function () use ($record, $data, $actor): void {
            $record = TrialOrder::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if (! $this->actorCanResubmitReceipt($record, $actor)) {
                throw ValidationException::withMessages([
                    'receipt_path' => 'You are not permitted to re-upload this receipt.',
                ]);
            }

            $oldPath = $record->receipt_path;

            $attributes = [
                'receipt_path' => $data['receipt_path'],
                'receipt_original_name' => $data['receipt_original_name'] ?? $record->receipt_original_name,
                'status' => TrialOrderStatus::ReceiptUploaded,
            ];

            if ($record->status === TrialOrderStatus::Rejected) {
                $attributes['accountant_verified_at'] = null;
                $attributes['accountant_verified_by'] = null;
                $attributes['accountant_notes'] = null;
            }

            $record->update($attributes);

            if ($oldPath && $oldPath !== $data['receipt_path']) {
                Storage::disk('s3')->delete($oldPath);
            }
        });
    }

    public function attributeSale(TrialOrder $record): void
    {
        $products = $record->products ?? [];

        DB::transaction(function () use ($record, $products) {
            if ($record->agent_id) {
                $agent = $record->agent;
                if ($agent) {
                    $agent->increment('stock_balance', $record->total_value);
                }

                foreach ($products as $product) {
                    $productName = $product['product_name'] ?? null;
                    $grammage = $product['grammage'] ?? null;
                    $quantity = $product['quantity'] ?? 0;

                    if ($productName && $grammage && $quantity > 0) {
                        $stock = AgentStock::where('user_id', $record->agent_id)
                            ->where('product_name', $productName)
                            ->where('grammage', $grammage)
                            ->first();

                        if ($stock && $stock->quantity >= $quantity) {
                            $stock->decrement('quantity', $quantity);
                        }
                    }
                }
            }

            $record->update([
                'payment_status' => PaymentStatus::Completed,
            ]);
        });
    }
}
