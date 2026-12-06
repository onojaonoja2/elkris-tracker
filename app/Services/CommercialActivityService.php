<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\BankStatementLine;
use App\Models\BillOfMaterial;
use App\Models\CreditCollection;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\DamagedStockReturn;
use App\Models\DeliveryRun;
use App\Models\DeliveryStop;
use App\Models\GoodsReceiptNote;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\LandedCost;
use App\Models\Order;
use App\Models\PaymentVoucher;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductionRun;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\SalesRecord;
use App\Models\Shipment;
use App\Models\StockAdjustment;
use App\Models\StockBatch;
use App\Models\StockBatchMovement;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\WarehouseReturn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use OwenIt\Auditing\Models\Audit;

class CommercialActivityService
{
    /**
     * @var array<class-string, string>
     */
    public const MODELS = [
        Order::class => 'Order',
        SalesRecord::class => 'Sales Record',
        Customer::class => 'Customer',
        PriceList::class => 'Price List',
        PriceListItem::class => 'Price',
        StockTransfer::class => 'Stock Transfer',
        DeliveryRun::class => 'Delivery Run',
        DeliveryStop::class => 'Delivery Stop',
        CreditCollection::class => 'Credit Collection',
        WarehouseReturn::class => 'Warehouse Return',
        DamagedStockReturn::class => 'Damaged Return',
        Account::class => 'Account',
        AccountingPeriod::class => 'Accounting Period',
        JournalEntry::class => 'Journal Entry',
        Invoice::class => 'Invoice',
        CreditNote::class => 'Credit Note',
        PaymentVoucher::class => 'Payment Voucher',
        BankStatementLine::class => 'Bank Statement Line',
        Supplier::class => 'Supplier',
        PurchaseRequisition::class => 'Purchase Requisition',
        PurchaseOrder::class => 'Purchase Order',
        GoodsReceiptNote::class => 'Goods Receipt Note',
        Shipment::class => 'Shipment',
        LandedCost::class => 'Landed Cost',
        StockBatch::class => 'Stock Batch',
        StockBatchMovement::class => 'Stock Batch Movement',
        StockAdjustment::class => 'Stock Adjustment',
        BillOfMaterial::class => 'Bill of Materials',
        ProductionRun::class => 'Production Run',
    ];

    /**
     * @return Builder<Audit>
     */
    public static function query(): Builder
    {
        return Audit::query()->whereIn('auditable_type', array_keys(self::MODELS));
    }

    /**
     * @return array<class-string, string>
     */
    public static function modelOptions(): array
    {
        return self::MODELS;
    }

    /**
     * @return array<string, string>
     */
    public static function eventOptions(): array
    {
        return [
            'created' => 'Created',
            'updated' => 'Updated',
            'deleted' => 'Deleted',
            'restored' => 'Restored',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function viewerRoles(): array
    {
        return [
            UserRole::Admin->value => 'Admin',
            UserRole::Manager->value => 'Manager',
            UserRole::GeneralManager->value => 'General Manager',
            UserRole::Accountant->value => 'Accountant',
            UserRole::GeneralAccountant->value => 'General Accountant',
            UserRole::Auditor->value => 'Auditor',
            UserRole::ProcurementOfficer->value => 'Procurement Officer',
            UserRole::Supervisor->value => 'Supervisor',
            UserRole::WarehouseManager->value => 'Warehouse Manager',
        ];
    }

    public static function modelLabel(?string $class): string
    {
        return self::MODELS[$class] ?? ($class ? Str::headline(class_basename($class)) : 'Unknown');
    }

    public static function summary(Audit $audit): string
    {
        $newValues = $audit->new_values ?? [];
        $oldValues = $audit->old_values ?? [];
        $ignored = ['created_at', 'updated_at', 'deleted_at', 'password', 'remember_token'];

        $changes = [];
        $keys = self::orderedKeys(array_keys($newValues), $ignored);

        foreach ($keys as $key) {
            $value = $newValues[$key];
            $label = Str::headline((string) $key);

            if ($audit->event === 'updated' && array_key_exists($key, $oldValues)) {
                $changes[] = $label.': '.self::formatValue($oldValues[$key], $key).' → '.self::formatValue($value, $key);
            } else {
                $changes[] = $label.': '.self::formatValue($value, $key);
            }
        }

        if ($changes === []) {
            return $audit->event === 'deleted' ? 'Record deleted' : 'No field changes captured';
        }

        $visible = array_slice($changes, 0, 4);
        $summary = implode('; ', $visible);

        if (count($changes) > 4) {
            $summary .= ' (+'.(count($changes) - 4).' more)';
        }

        return $summary;
    }

    /**
     * @param  array<int, int|string>  $keys
     * @param  array<int, string>  $ignored
     * @return array<int, int|string>
     */
    private static function orderedKeys(array $keys, array $ignored): array
    {
        $priority = [
            'status' => 0,
            'assignment_status' => 1,
            'credit_status' => 2,
            'event' => 3,
            'total_price' => 4,
            'total_value' => 5,
            'unit_price' => 6,
            'carton_price' => 7,
            'quantity' => 8,
            'customer_name' => 9,
            'name' => 10,
        ];

        $scored = [];

        foreach ($keys as $index => $key) {
            if (in_array($key, $ignored, true)) {
                continue;
            }

            $score = $priority[$key]
                ?? (str_ends_with((string) $key, '_id') || $key === 'id' ? 100 : 50);

            $scored[] = ['key' => $key, 'score' => $score, 'index' => $index];
        }

        usort($scored, fn (array $a, array $b): int => [$a['score'], $a['index']] <=> [$b['score'], $b['index']]);

        return array_column($scored, 'key');
    }

    private static function formatValue(mixed $value, ?string $key = null): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (is_string($value) && in_array($key, ['status', 'assignment_status', 'credit_status', 'priority'], true)) {
            return Str::headline($value);
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            return Str::limit($encoded === false ? 'Array' : $encoded, 80);
        }

        if (is_object($value)) {
            return class_basename($value);
        }

        return Str::limit((string) $value, 80);
    }
}
