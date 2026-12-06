<?php

namespace App\Models;

use App\Enums\DocumentKind;
use App\Models\Concerns\HasSanitization;
use App\Models\Concerns\TracksUploadedDocuments;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CreditCollection extends Model
{
    use HasFactory, HasSanitization, TracksUploadedDocuments;

    protected $fillable = [
        'sales_record_id',
        'collected_amount',
        'collected_at',
        'collected_by',
        'payment_proof_path',
        'notes',
    ];

    protected array $sanitizableFields = [
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'collected_amount' => 'decimal:2',
            'collected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (CreditCollection $collection) {
            $collection->sanitizeFields($collection->sanitizableFields);
        });
    }

    public function salesRecord(): BelongsTo
    {
        return $this->belongsTo(SalesRecord::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function paymentVoucher(): HasOne
    {
        return $this->hasOne(PaymentVoucher::class);
    }

    /**
     * @return array<string, DocumentKind>
     */
    public function documentUploads(): array
    {
        return [
            'payment_proof_path' => DocumentKind::CreditCollectionProof,
        ];
    }

    public function documentOwnerId(string $field): ?int
    {
        return $this->salesRecord?->agent_id ?? $this->collected_by ?? auth()->id();
    }

    public function documentUploaderId(string $field): ?int
    {
        return $this->collected_by ?? auth()->id();
    }
}
