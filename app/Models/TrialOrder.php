<?php

namespace App\Models;

use App\Enums\DocumentKind;
use App\Enums\PaymentStatus;
use App\Enums\TrialOrderStatus;
use App\Models\Concerns\HasSanitization;
use App\Models\Concerns\TracksUploadedDocuments;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class TrialOrder extends Model implements Auditable
{
    use AuditableTrait, HasFactory, HasSanitization, TracksUploadedDocuments;

    protected $fillable = [
        'agent_id',
        'products',
        'receipt_path',
        'receipt_original_name',
        'total_value',
        'status',
        'payment_status',
        'agent_balance',
        'accountant_verified_at',
        'accountant_verified_by',
        'supervisor_verified_at',
        'supervisor_verified_by',
        'accountant_notes',
        'supervisor_notes',
        'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => TrialOrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'products' => 'array',
            'total_value' => 'decimal:2',
            'agent_balance' => 'decimal:2',
            'accountant_verified_at' => 'datetime',
            'supervisor_verified_at' => 'datetime',
        ];
    }

    protected array $sanitizableFields = [
        'accountant_notes',
        'supervisor_notes',
    ];

    protected static function booted(): void
    {
        static::saving(function (TrialOrder $trialOrder) {
            $trialOrder->sanitizeFields($trialOrder->sanitizableFields);
        });
    }

    /**
     * @return array<string, DocumentKind>
     */
    public function documentUploads(): array
    {
        return [
            'receipt_path' => DocumentKind::TrialOrderReceipt,
        ];
    }

    public function documentOwnerId(string $field): ?int
    {
        return $this->agent_id ?? auth()->id();
    }

    public function documentUploaderId(string $field): ?int
    {
        return auth()->id() ?? $this->agent_id;
    }

    /**
     * Check if the trial order is locked (non-editable)
     */
    public function isLocked(): bool
    {
        return $this->payment_status === PaymentStatus::Completed
            && $this->status === TrialOrderStatus::Approved;
    }

    public function isOpenForReceiptResubmission(): bool
    {
        return in_array($this->status, [
            TrialOrderStatus::Pending,
            TrialOrderStatus::ReceiptUploaded,
            TrialOrderStatus::Rejected,
        ], true);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function accountantVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accountant_verified_by');
    }

    public function supervisorVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_verified_by');
    }
}
