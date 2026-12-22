<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\DocumentKind;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Concerns\HasSanitization;
use App\Models\Concerns\TracksUploadedDocuments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class Order extends Model implements Auditable
{
    use AuditableTrait, HasFactory, HasSanitization, TracksUploadedDocuments;

    protected $fillable = [
        'customer_id',
        'user_id',
        'lga_id',
        'status',
        'is_migrated_order',
        'expected_delivery_date',
        'total_price',
        'payment_proof_path',
        'payment_proof_uploaded_by',
        'payment_proof_uploaded_at',
        'requires_payment_verification',
        'payment_verified_at',
        'payment_verified_by',
        'payment_rejection_reason',
        'preferred_payment_option',
        'preferred_delivery_date',
        'delivery_details',
        'assigned_to',
        'assigned_by',
        'assigned_at',
        'assignment_status',
        'assignment_notes',
        'stock_source',
        'warehouse_id',
        'is_staff_raised',
        'delivered_at',
        'delivered_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'expected_delivery_date' => 'date',
            'assigned_at' => 'datetime',
            'payment_proof_uploaded_at' => 'datetime',
            'requires_payment_verification' => 'boolean',
            'payment_verified_at' => 'datetime',
            'assignment_status' => AssignmentStatus::class,
            'is_staff_raised' => 'boolean',
            'delivered_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function paymentProofUploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payment_proof_uploaded_by');
    }

    public function paymentVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payment_verified_by');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class, 'order_id');
    }

    public function deliveryNote(): HasOne
    {
        return $this->hasOne(DeliveryNote::class);
    }

    public function deliveredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }

    public function isStaffRaised(): bool
    {
        return (bool) $this->is_staff_raised;
    }

    public function fulfillmentTransfers(): HasMany
    {
        return $this->hasMany(StockTransfer::class, 'order_id');
    }

    public function fulfillmentTransfer(): HasOne
    {
        return $this->hasOne(StockTransfer::class, 'order_id')->latestOfMany();
    }

    public function deliveryStops(): MorphMany
    {
        return $this->morphMany(DeliveryStop::class, 'deliverable');
    }

    public function hasPaymentProof(): bool
    {
        return ! empty($this->payment_proof_path);
    }

    public function isOpenForReceiptResubmission(): bool
    {
        return $this->status === OrderStatus::Pending
            && ! $this->hasVerifiedPayment();
    }

    public function requiresPaymentVerification(): bool
    {
        return (bool) $this->requires_payment_verification;
    }

    public function hasVerifiedPayment(): bool
    {
        return $this->payment_verified_at !== null;
    }

    public function isPaymentClearedForDelivery(): bool
    {
        return ! $this->requiresPaymentVerification() || $this->hasVerifiedPayment();
    }

    public function scopePendingDelivery(Builder $query): Builder
    {
        return $query->whereNotIn('status', [OrderStatus::Delivered, OrderStatus::Cancelled]);
    }

    public function isAssigned(): bool
    {
        return $this->assignment_status !== AssignmentStatus::None && $this->assigned_to !== null;
    }

    public function isBeingProcessedBySales(): bool
    {
        return $this->assigned_to !== null
            && $this->assignedTo?->role === 'sales'
            && $this->assignment_status === AssignmentStatus::Accepted;
    }

    public function isBeingProcessedByCsr(): bool
    {
        return $this->assigned_to !== null
            && $this->assignedTo?->role === 'community_sales_representative'
            && $this->assignment_status === AssignmentStatus::Accepted;
    }

    public function getProcessor(): ?User
    {
        return $this->assignedTo ?? $this->user;
    }

    /**
     * Admins may delete any order. An EPA or Team Lead may only delete an
     * undelivered order they created themselves.
     */
    public function canBeDeletedBy(User $actor): bool
    {
        if ($actor->hasRole(UserRole::Admin->value)) {
            return true;
        }

        if (! $actor->hasAnyRole([UserRole::Rep->value, UserRole::Lead->value])) {
            return false;
        }

        if ((int) $this->user_id !== (int) $actor->id || $this->is_migrated_order) {
            return false;
        }

        return in_array($this->status, [
            OrderStatus::Pending,
            OrderStatus::Assigned,
            OrderStatus::Dispatched,
        ], true);
    }

    protected array $sanitizableFields = [
        'delivery_details',
        'assignment_notes',
    ];

    /**
     * @return array<string, DocumentKind>
     */
    public function documentUploads(): array
    {
        return [
            'payment_proof_path' => DocumentKind::OrderPaymentProof,
        ];
    }

    public function documentOwnerId(string $field): ?int
    {
        return $this->assigned_to ?? $this->user_id;
    }

    public function documentUploaderId(string $field): ?int
    {
        return $this->payment_proof_uploaded_by ?? auth()->id() ?? $this->user_id;
    }

    protected static function booted(): void
    {
        static::saving(function (Order $order) {
            $order->sanitizeFields($order->sanitizableFields);
        });

        static::created(function (Order $order) {
            if ($order->status === OrderStatus::Delivered && $order->customer) {
                $customer = $order->customer;
                $purchases = $customer->lifetime_purchases ?? [];

                foreach ($order->products as $product) {
                    $key = $product->product_name.' - '.$product->grammage.'g';
                    $purchases[$key] = ($purchases[$key] ?? 0) + $product->quantity;
                }

                $customer->update(['lifetime_purchases' => $purchases]);
            }
        });

        static::updated(function (Order $order) {
            if (! $order->isDirty('status') || ! $order->customer) {
                return;
            }

            $customer = $order->customer;
            $purchases = $customer->lifetime_purchases ?? [];
            $wasDelivered = $order->getOriginal('status') === OrderStatus::Delivered || $order->getOriginal('status') === OrderStatus::Delivered->value;
            $isDelivered = $order->status === OrderStatus::Delivered;

            if ($isDelivered && ! $wasDelivered) {
                foreach ($order->products as $product) {
                    $key = $product->product_name.' - '.$product->grammage.'g';
                    $purchases[$key] = ($purchases[$key] ?? 0) + $product->quantity;
                }
                $customer->update(['lifetime_purchases' => $purchases]);
            } elseif (! $isDelivered && $wasDelivered) {
                foreach ($order->products as $product) {
                    $key = $product->product_name.' - '.$product->grammage.'g';
                    $purchases[$key] = max(0, ($purchases[$key] ?? 0) - $product->quantity);
                    if ($purchases[$key] === 0) {
                        unset($purchases[$key]);
                    }
                }
                $customer->update(['lifetime_purchases' => $purchases]);
            }
        });
    }
}
