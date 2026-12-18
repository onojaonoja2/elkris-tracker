<?php

namespace App\Models;

use App\Enums\CustomerPriority;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Concerns\HasSanitization;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class Customer extends Model implements Auditable
{
    use AuditableTrait, HasFactory, HasSanitization;

    protected $fillable = [
        'lead_id',
        'rep_id',
        'agent_id',
        'submission_target_type',
        'customer_name',
        'phone_number',
        'age',
        'gender',
        'city',
        'address',
        'customer_status',
        'priority',
        'diabetic_awareness',
        'call_date',
        'preffered_call_time',
        'feedback',
        'remarks',
        'follow_up_date',
        'order_quantity',
        'rejection_note',
        'rejected_at',
        'rejected_by',
        'needs_replacement',
        'replacement_requested_by',
        'replacement_requested_at',
        'rep_acceptance_status',
        'trial_order_purchase',
        'region',
        'state',
        'state_id',
        'lga_id',
        'city_id',
        'is_payment_verified',
        'preferred_payment_option',
        'total_price',
        'preferred_delivery_date',
        'lifetime_purchases',
        'sort',
        'manager_visible_at',
    ];

    public function setPhoneNumberAttribute(?string $value): void
    {
        if ($value === null) {
            $this->attributes['phone_number'] = null;

            return;
        }

        $digits = preg_replace('/[^0-9]/', '', $value);

        if (strlen($digits) === 10) {
            $digits = '0'.$digits;
        }

        $this->attributes['phone_number'] = $digits;
    }

    protected array $sanitizableFields = [
        'customer_name',
        'address',
        'feedback',
        'remarks',
        'rejection_note',
        'city',
    ];

    protected static function booted(): void
    {
        static::saving(function (Customer $customer) {
            $customer->sanitizeFields($customer->sanitizableFields);
        });

        static::creating(function (self $customer) {
            if ($customer->state_id && ! $customer->state) {
                $state = State::find($customer->state_id);
                $customer->state = $state?->name;
                $customer->region = $state?->region?->name;
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'priority' => CustomerPriority::class,
            'lifetime_purchases' => 'array',
            'rejected_at' => 'datetime',
            'replacement_requested_at' => 'datetime',
            'needs_replacement' => 'boolean',
            'manager_visible_at' => 'datetime',
        ];
    }

    /**
     * Get the lead assigned to this customer.
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    /**
     * Get the rep assigned to this customer.
     */
    public function rep(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rep_id');
    }

    /**
     * Get the leads assigned to this customer (many-to-many).
     */
    public function leads(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'customer_lead', 'customer_id', 'user_id')->withTimestamps();
    }

    /**
     * Get the reps assigned to this customer (many-to-many).
     */
    public function reps(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'customer_rep', 'customer_id', 'user_id')->withTimestamps();
    }

    /**
     * Get the products for this customer.
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Get the field agent who submitted this customer.
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /**
     * Get the orders for this customer.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<SalesRecord, $this>
     */
    public function salesRecords(): HasMany
    {
        return $this->hasMany(SalesRecord::class);
    }

    /**
     * @return HasMany<SalesRecord, $this>
     */
    public function creditSales(): HasMany
    {
        return $this->hasMany(SalesRecord::class)
            ->where('is_credit', true);
    }

    /**
     * Get the call logs for this customer.
     */
    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class);
    }

    /**
     * Get the user who rejected this customer.
     */
    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /**
     * Get the user who requested replacement for this customer.
     */
    public function replacementRequestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replacement_requested_by');
    }

    public function stateRelation(): BelongsTo
    {
        return $this->belongsTo(State::class, 'state_id');
    }

    public function lgaRelation(): BelongsTo
    {
        return $this->belongsTo(Lga::class, 'lga_id');
    }

    public function cityRelation(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    /**
     * Get the 3-day follow-up date (from when customer was added to portfolio).
     */
    public function getFollowUp3DaysAttribute(): ?Carbon
    {
        if ($this->rep_acceptance_status !== 'accepted') {
            return null;
        }

        $pivot = \DB::table('customer_rep')
            ->where('customer_id', $this->id)
            ->where('user_id', $this->rep_id)
            ->first();

        if (! $pivot) {
            return null;
        }

        return Carbon::parse($pivot->created_at)->addDays(3);
    }

    /**
     * Get the 7-day follow-up date (from when customer was added to portfolio).
     */
    public function getFollowUp7DaysAttribute(): ?Carbon
    {
        if ($this->rep_acceptance_status !== 'accepted') {
            return null;
        }

        $pivot = \DB::table('customer_rep')
            ->where('customer_id', $this->id)
            ->where('user_id', $this->rep_id)
            ->first();

        if (! $pivot) {
            return null;
        }

        return Carbon::parse($pivot->created_at)->addDays(7);
    }

    /**
     * Get all follow-up dates (manual + auto-generated).
     */
    public function getAllFollowUpDatesAttribute(): array
    {
        $dates = [];

        if ($this->follow_up_date) {
            $dates[] = [
                'date' => $this->follow_up_date,
                'type' => 'manual',
                'label' => 'Manual Follow-up',
            ];
        }

        if ($this->follow_up_3_days) {
            $dates[] = [
                'date' => $this->follow_up_3_days,
                'type' => 'day_3',
                'label' => 'Day 3 Follow-up',
            ];
        }

        if ($this->follow_up_7_days) {
            $dates[] = [
                'date' => $this->follow_up_7_days,
                'type' => 'day_7',
                'label' => 'Day 7 Follow-up',
            ];
        }

        return $dates;
    }

    /**
     * Get customers who have placed at least one non-cancelled order.
     */
    public function scopeHasPlacedOrder(Builder $query): Builder
    {
        return $query->whereHas('orders', fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled));
    }

    /**
     * Get customers who have not placed a non-cancelled order.
     */
    public function scopeHasNotPlacedOrder(Builder $query): Builder
    {
        return $query->whereDoesntHave('orders', fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled));
    }

    /**
     * Get customers that have at least one assignment (agent, rep, or lead).
     */
    public function scopeAssigned(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->whereNotNull('agent_id')
                ->orWhereNotNull('rep_id')
                ->orWhereNotNull('lead_id');
        });
    }

    /**
     * Get customers that have no assignment at all.
     */
    public function scopeUnassigned(Builder $query): Builder
    {
        return $query->whereNull('agent_id')
            ->whereNull('rep_id')
            ->whereNull('lead_id');
    }

    public function isUnassigned(): bool
    {
        return is_null($this->agent_id) && is_null($this->rep_id) && is_null($this->lead_id);
    }

    /**
     * Whether this customer was added directly by a CSR without routing.
     */
    public function isCsrOwned(): bool
    {
        return $this->agent_id !== null
            && $this->lead_id === null
            && $this->rep_id === null
            && $this->submission_target_type === null
            && (bool) $this->agent?->isCommunitySalesRep();
    }

    /**
     * Limit customers to those visible to the given user.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Manager->value,
            UserRole::GeneralManager->value,
        ])) {
            return $query;
        }

        if ($user->hasRole(UserRole::Supervisor->value)) {
            return $query->whereNotNull('agent_id');
        }

        if ($user->hasRole(UserRole::Lead->value)) {
            $teamRepIds = $user->teamRepIds();

            return $query->where(function (Builder $query) use ($teamRepIds, $user): void {
                $query->where('lead_id', $user->id)
                    ->orWhereHas('leads', fn (Builder $query) => $query->where('users.id', $user->id))
                    ->orWhereHas('agent', fn (Builder $query) => $query
                        ->where('role', UserRole::CommunitySalesRepresentative->value)
                        ->where(function (Builder $query) use ($user): void {
                            $query->where('lead_id', $user->id)
                                ->orWhere('portfolio_agent_id', $user->id);
                        }));

                if ($teamRepIds->isNotEmpty()) {
                    $query->orWhereHas('agent', fn (Builder $query) => $query
                        ->where('role', UserRole::CommunitySalesRepresentative->value)
                        ->whereIn('portfolio_agent_id', $teamRepIds));
                }
            });
        }

        if ($user->hasRole(UserRole::Rep->value)) {
            return $query->where(function (Builder $query) use ($user): void {
                $query->where('rep_id', $user->id)
                    ->orWhereHas('reps', fn (Builder $query) => $query->where('users.id', $user->id))
                    ->orWhereHas('agent', fn (Builder $query) => $query
                        ->where('role', UserRole::CommunitySalesRepresentative->value)
                        ->where('portfolio_agent_id', $user->id));
            });
        }

        if ($user->hasRole(UserRole::AreaSalesManager->value)) {
            return $query->where(function (Builder $query) use ($user): void {
                $query->where('agent_id', $user->id)
                    ->orWhereHas('agent', fn (Builder $query) => $query
                        ->where('role', UserRole::CommunitySalesRepresentative->value)
                        ->where('area_sales_manager_id', $user->id));
            });
        }

        if ($user->hasRole(UserRole::RegionalManager->value)) {
            $regionId = $user->currentSalesRegionId();

            if (! $regionId) {
                return $query->where('agent_id', $user->id);
            }

            return $query->where(function (Builder $query) use ($user, $regionId): void {
                $query->where('agent_id', $user->id)
                    ->orWhereHas('agent', fn (Builder $query) => $query
                        ->where('sales_region_id', $regionId))
                    ->orWhereHas('stateRelation', fn (Builder $query) => $query
                        ->where('sales_region_id', $regionId));
            });
        }

        if ($user->hasAnyRole([
            UserRole::FieldAgent->value,
            UserRole::CommunitySalesRepresentative->value,
            UserRole::Merchandiser->value,
            UserRole::OpenMarket->value,
            UserRole::RetailMarket->value,
        ])) {
            return $query->where('agent_id', $user->id);
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Get customers personally owned by a team lead: the lead is the rep of
     * record (rep_id = lead) or the customer is assigned to the lead with no
     * rep yet.
     */
    public function scopeOwnedByLead(Builder $query, int $leadId): Builder
    {
        return $query->where('lead_id', $leadId)
            ->where(function (Builder $query) use ($leadId) {
                $query->where('rep_id', $leadId)
                    ->orWhereNull('rep_id');
            });
    }

    /**
     * Assign this customer directly into a team lead's portfolio, with the
     * lead acting as the rep of record. Both rep and lead information update
     * immediately to the lead and no acceptance step is required.
     */
    public function assignToLeadPortfolio(User $lead): void
    {
        $this->update([
            'rep_id' => $lead->id,
            'lead_id' => $lead->id,
            'rep_acceptance_status' => 'accepted',
            'submission_target_type' => 'lead',
            'rejection_note' => null,
            'manager_visible_at' => null,
        ]);

        $this->leads()->syncWithoutDetaching([$lead->id]);
        $this->reps()->detach();
    }

    /**
     * Get customers submitted to a manager (retail/open_market agents).
     */
    public function scopeSubmittedToManager($query, int $managerId)
    {
        return $query->where('submission_target_type', 'manager')
            ->where('lead_id', $managerId)
            ->whereNull('rep_id');
    }

    /**
     * Get customers submitted by CSR to this lead (via portfolio_agent_id).
     */
    public function scopeSubmittedToLead($query, int $leadId)
    {
        return $query->where('submission_target_type', 'lead')
            ->where('lead_id', $leadId)
            ->where('rep_acceptance_status', 'pending')
            ->whereNull('rep_id');
    }

    /**
     * Get customers submitted by CSR to this rep (via portfolio_agent_id).
     */
    public function scopeSubmittedToRep($query, int $repId)
    {
        return $query->where('submission_target_type', 'rep')
            ->where('rep_id', $repId)
            ->where('rep_acceptance_status', 'pending');
    }
}
