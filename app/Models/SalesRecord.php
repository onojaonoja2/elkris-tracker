<?php

namespace App\Models;

use App\Enums\DocumentKind;
use App\Models\Concerns\HasSanitization;
use App\Models\Concerns\TracksUploadedDocuments;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class SalesRecord extends Model implements Auditable
{
    use AuditableTrait, HasFactory, HasSanitization, TracksUploadedDocuments;

    protected array $sanitizableFields = [
        'vendor_name',
        'business_name',
        'accountant_notes',
        'supervisor_notes',
        'customer_name',
        'customer_phone',
        'credit_notes',
        'rejection_reason',
    ];

    protected $fillable = [
        'agent_id',
        'sales_region_id',
        'state_id',
        'area_sales_manager_id',
        'agent_type',
        'warehouse_id',
        'distributor_id',
        'stock_source',
        'customer_id',
        'products',
        'total_value',
        'vendor_name',
        'business_name',
        'receipt_path',
        'receipt_original_name',
        'credit_authorization_path',
        'credit_authorization_original_name',
        'payment_proof_path',
        'payment_proof_uploaded_by',
        'payment_proof_uploaded_at',
        'proof_review_requested_at',
        'proof_review_requested_by',
        'status',
        'stock_deducted_at',
        'rejection_reason',
        'accountant_verified_at',
        'accountant_verified_by',
        'supervisor_verified_at',
        'supervisor_verified_by',
        'field_approved_by',
        'field_approved_at',
        'field_approval_role',
        'field_rejected_by',
        'field_rejected_at',
        'accountant_flagged_by',
        'accountant_flagged_at',
        'accountant_flag_reason',
        'accountant_flag_resolved_by',
        'accountant_flag_resolved_at',
        'accountant_flag_resolution_notes',
        'accountant_notes',
        'supervisor_notes',
        'is_credit',
        'customer_name',
        'customer_phone',
        'expected_collection_date',
        'credit_status',
        'collected_at',
        'collected_by',
        'credit_notes',
    ];

    protected function casts(): array
    {
        return [
            'products' => 'array',
            'total_value' => 'decimal:2',
            'stock_deducted_at' => 'datetime',
            'payment_proof_uploaded_at' => 'datetime',
            'proof_review_requested_at' => 'datetime',
            'accountant_verified_at' => 'datetime',
            'supervisor_verified_at' => 'datetime',
            'field_approved_at' => 'datetime',
            'field_rejected_at' => 'datetime',
            'accountant_flagged_at' => 'datetime',
            'accountant_flag_resolved_at' => 'datetime',
            'is_credit' => 'boolean',
            'expected_collection_date' => 'date',
            'collected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SalesRecord $salesRecord): void {
            if (! $salesRecord->agent_id) {
                return;
            }

            $agent = User::find($salesRecord->agent_id);

            if (! $agent) {
                return;
            }

            $stateId = $agent->state_id ?? $agent->lga?->state_id;

            $salesRecord->state_id ??= $stateId;
            $salesRecord->sales_region_id ??= ($stateId
                ? State::find($stateId)?->sales_region_id
                : null) ?? $agent->currentSalesRegionId();
            $salesRecord->area_sales_manager_id ??= $agent->isCommunitySalesRep()
                ? $agent->area_sales_manager_id
                : ($agent->isAreaSalesManager() ? $agent->id : null);
        });

        static::saving(function (SalesRecord $salesRecord) {
            $salesRecord->sanitizeFields($salesRecord->sanitizableFields);
        });
    }

    /**
     * @return array<string, DocumentKind>
     */
    public function documentUploads(): array
    {
        return [
            'receipt_path' => DocumentKind::SalesReceipt,
            'payment_proof_path' => DocumentKind::SalesPaymentProof,
            'credit_authorization_path' => DocumentKind::SalesCreditAuthorization,
        ];
    }

    public function documentOwnerId(string $field): ?int
    {
        return $this->agent_id ?? auth()->id();
    }

    public function documentUploaderId(string $field): ?int
    {
        if ($field === 'payment_proof_path') {
            return $this->payment_proof_uploaded_by ?? auth()->id() ?? $this->agent_id;
        }

        return auth()->id() ?? $this->agent_id;
    }

    public function isLocked(): bool
    {
        return $this->status === 'approved' || $this->status === 'rejected';
    }

    public function isOpenForReceiptResubmission(): bool
    {
        return in_array($this->status, ['pending', 'receipt_uploaded', 'rejected'], true);
    }

    public function isCsrSale(): bool
    {
        return $this->agent?->hasRole('community_sales_representative') ?? false;
    }

    public function requiresSupervisorApproval(): bool
    {
        return $this->agent?->hasAnyRole([
            'community_sales_representative',
            'area_sales_manager',
        ]) ?? false;
    }

    public function isMerchandiserSale(): bool
    {
        return $this->agent_type === 'merchandiser'
            || $this->agent?->hasRole('merchandiser') === true;
    }

    public function isFlaggedByAccountant(): bool
    {
        return $this->accountant_flagged_at !== null
            && $this->accountant_flag_resolved_at === null;
    }

    public function requiresFieldApproval(): bool
    {
        return $this->isMerchandiserSale() && $this->field_approved_at === null;
    }

    public function requiresWarehouseAllocation(): bool
    {
        return in_array($this->agent_type, [
            'open_market',
            'retail_market',
            'sales',
            'community_sales_representative',
            'area_sales_manager',
        ], true)
            && $this->stock_source !== 'held'
            && $this->stock_deducted_at === null;
    }

    public function isOutstanding(): bool
    {
        return blank($this->credit_status)
            || in_array($this->credit_status, ['pending_payment', 'partially_collected'], true);
    }

    public function outstandingAmount(): float
    {
        $collected = (float) $this->collections()->sum('collected_amount');

        return max(0, (float) $this->total_value - $collected);
    }

    public function isOverdue(): bool
    {
        return $this->isOutstanding()
            && $this->expected_collection_date
            && $this->expected_collection_date->isBefore(now()->toDateString());
    }

    public function daysOverdue(): int
    {
        return max(0, (int) ($this->expected_collection_date?->diffInDays(now()->startOfDay()) ?? 0));
    }

    public function hasPendingProofReview(): bool
    {
        return $this->proof_review_requested_at !== null && ! $this->hasPaymentProof();
    }

    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->where('is_credit', true)
            ->where('status', '!=', 'rejected')
            ->where(function (Builder $query) {
                $query->whereNull('credit_status')
                    ->orWhereIn('credit_status', ['pending_payment', 'partially_collected']);
            });
    }

    public function scopeCashApproved(Builder $query): Builder
    {
        return $query->where('is_credit', false)
            ->where('status', 'approved');
    }

    /**
     * Calculate realized revenue: cash sales + collected credit amounts.
     */
    public static function revenue(?array $agentIds, Carbon $from, Carbon $to): float
    {
        $cashRevenue = static::cashApproved()
            ->when($agentIds, fn ($q) => $q->whereIn('agent_id', $agentIds))
            ->whereBetween('created_at', [$from, $to])
            ->sum('total_value');

        $collectedCredit = CreditCollection::whereHas('salesRecord', function ($q) use ($agentIds, $from, $to) {
            $q->where('status', 'approved')
                ->when($agentIds, fn ($q) => $q->whereIn('agent_id', $agentIds))
                ->whereBetween('created_at', [$from, $to]);
        })->sum('collected_amount');

        return (float) $cashRevenue + (float) $collectedCredit;
    }

    /**
     * Calculate realized revenue grouped by agent.
     *
     * @return Collection<int, object{agent_id: int, revenue: float}>
     */
    public static function revenueByAgent(array $agentIds, Carbon $from, Carbon $to): Collection
    {
        $cashByAgent = static::cashApproved()
            ->whereIn('agent_id', $agentIds)
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('agent_id, COALESCE(SUM(total_value), 0) as revenue')
            ->groupBy('agent_id')
            ->get()
            ->keyBy('agent_id');

        $collectedByAgent = CreditCollection::whereHas('salesRecord', function ($q) use ($agentIds, $from, $to) {
            $q->whereIn('agent_id', $agentIds)
                ->where('status', 'approved')
                ->whereBetween('created_at', [$from, $to]);
        })
            ->join('sales_records', 'credit_collections.sales_record_id', '=', 'sales_records.id')
            ->selectRaw('sales_records.agent_id, COALESCE(SUM(credit_collections.collected_amount), 0) as collected')
            ->groupBy('sales_records.agent_id')
            ->get()
            ->keyBy('agent_id');

        return collect($agentIds)->mapWithKeys(function (int $id) use ($cashByAgent, $collectedByAgent) {
            $cash = (float) ($cashByAgent->get($id)?->revenue ?? 0);
            $credit = (float) ($collectedByAgent->get($id)?->collected ?? 0);

            return [$id => (object) ['agent_id' => $id, 'revenue' => $cash + $credit]];
        });
    }

    /**
     * Calculate realized revenue grouped by state.
     *
     * @return Collection<string, object{state_name: ?string, revenue: float, total: int, pending: int, approved: int, rejected: int}>
     */
    public static function revenueByState(): Collection
    {
        $cashByState = static::cashApproved()
            ->leftJoin('users', 'sales_records.agent_id', '=', 'users.id')
            ->leftJoin('lgas', 'users.lga_id', '=', 'lgas.id')
            ->leftJoin('states as lga_state', 'lgas.state_id', '=', 'lga_state.id')
            ->selectRaw('lga_state.name as state_name, COALESCE(SUM(total_value), 0) as revenue')
            ->groupBy('lga_state.name')
            ->get()
            ->keyBy('state_name');

        $collectedByState = CreditCollection::whereHas('salesRecord', function ($q) {
            $q->where('status', 'approved');
        })
            ->join('sales_records', 'credit_collections.sales_record_id', '=', 'sales_records.id')
            ->leftJoin('users', 'sales_records.agent_id', '=', 'users.id')
            ->leftJoin('lgas', 'users.lga_id', '=', 'lgas.id')
            ->leftJoin('states as lga_state', 'lgas.state_id', '=', 'lga_state.id')
            ->selectRaw('lga_state.name as state_name, COALESCE(SUM(credit_collections.collected_amount), 0) as collected')
            ->groupBy('lga_state.name')
            ->get()
            ->keyBy('state_name');

        $allStates = $cashByState->keys()->merge($collectedByState->keys())->unique();

        return $allStates->mapWithKeys(function (?string $stateName) use ($cashByState, $collectedByState) {
            $cash = (float) ($cashByState->get($stateName)?->revenue ?? 0);
            $credit = (float) ($collectedByState->get($stateName)?->collected ?? 0);

            return [$stateName => (object) ['state_name' => $stateName, 'revenue' => $cash + $credit]];
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class, 'distributor_id');
    }

    public function stockTransfer(): HasOne
    {
        return $this->hasOne(StockTransfer::class, 'sales_record_id');
    }

    public function collections(): HasMany
    {
        return $this->hasMany(CreditCollection::class);
    }

    public function proofReviewRequester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proof_review_requested_by');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function salesRegion(): BelongsTo
    {
        return $this->belongsTo(SalesRegion::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function areaSalesManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'area_sales_manager_id');
    }

    public function accountantVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accountant_verified_by');
    }

    public function supervisorVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_verified_by');
    }

    public function fieldApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'field_approved_by');
    }

    public function fieldRejector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'field_rejected_by');
    }

    public function accountantFlagger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accountant_flagged_by');
    }

    public function accountantFlagResolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accountant_flag_resolved_by');
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function paymentProofUploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payment_proof_uploaded_by');
    }

    public function hasPaymentProof(): bool
    {
        return $this->payment_proof_path !== null;
    }

    public function hasCreditAuthorization(): bool
    {
        return $this->credit_authorization_path !== null;
    }
}
