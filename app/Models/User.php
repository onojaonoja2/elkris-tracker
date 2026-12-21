<?php

namespace App\Models;

use App\Enums\SupervisorScope;
use App\Enums\UserRole;
use EslamRedaDiv\FilamentCopilot\Concerns\HasCopilotChat;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\HasApiTokens;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class User extends Authenticatable implements Auditable, FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use AuditableTrait, HasApiTokens, HasCopilotChat, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'password', 'role', 'additional_roles', 'my_id', 'lead_id', 'portfolio_agent_id', 'state_id', 'lga_id', 'assigned_cities', 'is_active', 'can_resubmit_receipts', 'sms_notifications', 'suspended_at', 'suspension_reason', 'supervisor_scope', 'sales_region_id', 'regional_manager_id', 'area_sales_manager_id', 'distributor_id', 'merchandiser_team_lead_id'];

    protected $hidden = ['password', 'remember_token'];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active ?? true;
    }

    public function getRoleAttribute(?string $value): ?string
    {
        return $value;
    }

    public function setAdditionalRolesAttribute(?array $value): void
    {
        $this->attributes['additional_roles'] = $value !== null ? json_encode(array_values(array_unique($value))) : null;
    }

    public function getRoles(): array
    {
        return array_merge([$this->role], $this->additional_roles ?? []);
    }

    public function getPrimaryRole(): string
    {
        return $this->role;
    }

    public function hasRole(string $role): bool
    {
        if ($this->role === $role) {
            return true;
        }

        return in_array($role, $this->additional_roles ?? []);
    }

    public function hasAnyRole(array $roles): bool
    {
        if (in_array($this->role, $roles)) {
            return true;
        }

        foreach ($this->additional_roles ?? [] as $additionalRole) {
            if (in_array($additionalRole, $roles)) {
                return true;
            }
        }

        return false;
    }

    public function isFieldAgent(): bool
    {
        return $this->hasAnyRole([
            UserRole::FieldAgent->value,
            UserRole::CommunitySalesRepresentative->value,
            UserRole::Merchandiser->value,
            UserRole::OpenMarket->value,
            UserRole::RetailMarket->value,
        ]);
    }

    public function isMerchandiser(): bool
    {
        return $this->hasRole(UserRole::Merchandiser->value);
    }

    public function isManagement(): bool
    {
        return $this->hasAnyRole([
            UserRole::Admin->value,
            UserRole::Manager->value,
            UserRole::GeneralManager->value,
        ]);
    }

    public function isWarehouseManager(): bool
    {
        return $this->hasRole(UserRole::WarehouseManager->value);
    }

    public function isCommunitySalesRep(): bool
    {
        return $this->hasRole(UserRole::CommunitySalesRepresentative->value);
    }

    public function isGeneralAccountant(): bool
    {
        return $this->hasRole(UserRole::GeneralAccountant->value);
    }

    public function isGeneralManager(): bool
    {
        return $this->hasRole(UserRole::GeneralManager->value);
    }

    public function canRaiseStaffOrders(): bool
    {
        return $this->hasAnyRole([
            UserRole::Accountant->value,
            UserRole::GeneralAccountant->value,
            UserRole::WarehouseManager->value,
        ]) || $this->managesWarehouses();
    }

    public function canManageStaffOrderFulfilment(): bool
    {
        return $this->canRaiseStaffOrders()
            || $this->hasAnyRole([
                UserRole::Admin->value,
                UserRole::Manager->value,
                UserRole::GeneralManager->value,
            ]);
    }

    public function isAuditor(): bool
    {
        return $this->hasRole(UserRole::Auditor->value);
    }

    public function isProcurementOfficer(): bool
    {
        return $this->hasRole(UserRole::ProcurementOfficer->value);
    }

    public function canManageFinanceSetup(): bool
    {
        return $this->hasAnyRole([
            UserRole::Admin->value,
            UserRole::GeneralManager->value,
            UserRole::Manager->value,
            UserRole::GeneralAccountant->value,
            UserRole::Auditor->value,
        ]);
    }

    public function isSeniorFinanceApprover(): bool
    {
        return $this->hasAnyRole([
            UserRole::Admin->value,
            UserRole::GeneralManager->value,
            UserRole::Manager->value,
            UserRole::GeneralAccountant->value,
            UserRole::Auditor->value,
        ]);
    }

    public function isFinanceViewer(): bool
    {
        return $this->hasAnyRole(UserRole::financeViewers());
    }

    /**
     * Finance module access for existing finance viewers and supervisors.
     *
     * Supervisors deliberately remain outside financeViewers() so payroll,
     * finance-document and other approval groups keep their existing members.
     */
    public function canAccessFinance(): bool
    {
        return $this->isFinanceViewer()
            || $this->hasRole(UserRole::Supervisor->value);
    }

    /**
     * Create/edit access for finance master data (accounts and periods).
     *
     * This adds supervisors without granting them period close/reopen rights.
     */
    public function canManageFinanceMasterData(): bool
    {
        return $this->canManageFinanceSetup()
            || $this->hasAnyRole([
                UserRole::Accountant->value,
                UserRole::Supervisor->value,
            ]);
    }

    public function canApproveFinanceDocuments(): bool
    {
        return $this->hasAnyRole(UserRole::financeDocumentApprovers());
    }

    public function requiresFinanceDocumentApproval(): bool
    {
        return $this->isFinanceViewer() && ! $this->canApproveFinanceDocuments();
    }

    public function isHr(): bool
    {
        return $this->hasRole(UserRole::Hr->value);
    }

    public function isPayrollViewer(): bool
    {
        return $this->hasAnyRole(UserRole::payrollViewers());
    }

    public function isPayrollApprover(): bool
    {
        return $this->hasAnyRole(UserRole::payrollApprovers());
    }

    public function canSetUnitPrice(): bool
    {
        return $this->hasAnyRole(UserRole::unitPriceEditors());
    }

    public function canSetSystemCartonPrice(): bool
    {
        return $this->hasAnyRole(UserRole::systemCartonPriceEditors());
    }

    public function canSetTransactionCartonPrice(): bool
    {
        return true;
    }

    public function isLogisticsManager(): bool
    {
        return $this->hasAnyRole(UserRole::logisticsManagers());
    }

    public function isProcurementViewer(): bool
    {
        return $this->hasAnyRole(UserRole::procurementViewers());
    }

    public function isProcurementCreator(): bool
    {
        return $this->hasAnyRole(UserRole::procurementCreators());
    }

    public function isProcurementApprover(): bool
    {
        return $this->hasAnyRole(UserRole::procurementApprovers());
    }

    public function isProcurementManager(): bool
    {
        return $this->hasAnyRole(UserRole::procurementManagers());
    }

    public function isProcurementReceiver(): bool
    {
        return $this->hasAnyRole(UserRole::procurementReceivers());
    }

    public function canCreateGoodsReceipts(): bool
    {
        return $this->isProcurementReceiver() || $this->isAuditor();
    }

    public function canRequestStockAdjustment(): bool
    {
        return $this->hasAnyRole(UserRole::stockAdjustmentRequesters());
    }

    public function canApproveStockAdjustment(): bool
    {
        return $this->hasAnyRole(UserRole::stockAdjustmentApprovers());
    }

    public function canViewCsrReconciliation(): bool
    {
        return $this->isFinanceViewer()
            || $this->hasRole(UserRole::Supervisor->value);
    }

    public function canResubmitReceipts(): bool
    {
        return $this->hasRole(UserRole::Admin->value)
            || (bool) $this->can_resubmit_receipts;
    }

    public function isSuspended(): bool
    {
        return ! $this->is_active;
    }

    public function suspend(?string $reason = null): void
    {
        $this->update([
            'is_active' => false,
            'suspended_at' => now(),
            'suspension_reason' => $reason,
        ]);
    }

    public function reactivate(): void
    {
        $this->update([
            'is_active' => true,
            'suspended_at' => null,
            'suspension_reason' => null,
        ]);
    }

    public function canBeManagedBy(User $manager): bool
    {
        if ($manager->hasAnyRole([UserRole::Admin->value, UserRole::GeneralManager->value])) {
            return true;
        }

        if ($manager->hasRole(UserRole::Manager->value) && $this->isFieldAgent()) {
            return true;
        }

        if ($manager->isRegionalManager() && $this->isMerchandiser()) {
            return $this->state?->sales_region_id !== null
                && (int) $this->state->sales_region_id === (int) $manager->sales_region_id;
        }

        if ($manager->isAreaSalesManager() && $this->isMerchandiser()) {
            return $this->state_id !== null
                && $manager->assignedStates()->whereKey($this->state_id)->exists();
        }

        if ($manager->hasRole(UserRole::Supervisor->value) && $this->isMerchandiser()) {
            return $manager->isNationalSupervisor()
                || ($manager->isStateSupervisor() && (int) $this->state_id === (int) $manager->state_id)
                || (int) $this->merchandiser_team_lead_id === (int) $manager->id;
        }

        if ($manager->hasRole(UserRole::Supervisor->value) && $this->hasAnyRole([UserRole::CommunitySalesRepresentative->value, UserRole::OpenMarket->value, UserRole::RetailMarket->value])) {
            return $this->lead_id === $manager->id || $this->portfolio_agent_id === $manager->id;
        }

        return false;
    }

    /**
     * Boot up the model to hook into lifecycle events natively.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (empty($user->my_id)) {
                $user->my_id = (string) self::generateUniqueId();
            }

            if (! isset($user->is_active) && Schema::hasColumn('users', 'is_active')) {
                $user->is_active = true;
            }
        });
    }

    protected static function generateUniqueId(): int
    {
        return DB::transaction(function () {
            $seq = DB::table('id_sequences')
                ->where('name', 'user_my_id')
                ->lockForUpdate()
                ->first();

            $id = $seq->next_id;

            DB::table('id_sequences')
                ->where('name', 'user_my_id')
                ->update(['next_id' => $id + 1]);

            return $id;
        }, 3);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'assigned_cities' => 'array',
            'additional_roles' => 'array',
            'is_active' => 'boolean',
            'can_resubmit_receipts' => 'boolean',
            'sms_notifications' => 'boolean',
            'suspended_at' => 'datetime',
            'supervisor_scope' => SupervisorScope::class,
        ];
    }

    /**
     * Get the Team Lead that this user reports to.
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    /**
     * Get the reps that report to this user (lead).
     */
    public function reps(): HasMany
    {
        return $this->hasMany(User::class, 'lead_id');
    }

    /**
     * Get the Rep IDs that report to this Team Lead.
     *
     * @return Collection<int, int>
     */
    public function teamRepIds(): Collection
    {
        return static::where('lead_id', $this->id)
            ->where('role', UserRole::Rep->value)
            ->pluck('id');
    }

    /**
     * Get the CSR IDs attached to this user as Team Lead or Rep.
     *
     * @return Collection<int, int>
     */
    public function attachedCsrIds(): Collection
    {
        if ($this->hasRole(UserRole::Lead->value)) {
            $teamRepIds = $this->teamRepIds();

            return static::where('role', UserRole::CommunitySalesRepresentative->value)
                ->where(function ($query) use ($teamRepIds): void {
                    $query->where('lead_id', $this->id)
                        ->orWhere('portfolio_agent_id', $this->id);

                    if ($teamRepIds->isNotEmpty()) {
                        $query->orWhereIn('portfolio_agent_id', $teamRepIds);
                    }
                })
                ->pluck('id');
        }

        if ($this->hasRole(UserRole::Rep->value)) {
            return static::where('role', UserRole::CommunitySalesRepresentative->value)
                ->where('portfolio_agent_id', $this->id)
                ->pluck('id');
        }

        return collect();
    }

    /**
     * Get the Elkris Portfolio Agent paired to this CSR.
     */
    public function portfolioAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'portfolio_agent_id');
    }

    /**
     * Get the CSRs paired to this Portfolio Agent.
     */
    public function pairedCsrs(): HasMany
    {
        return $this->hasMany(User::class, 'portfolio_agent_id');
    }

    /**
     * Get the agents (retail/open_market) managed by this user via lead_id.
     */
    public function managedAgents(): HasMany
    {
        return $this->hasMany(User::class, 'lead_id');
    }

    /**
     * Get the manager who manages this agent.
     */
    public function managedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class, 'state_id');
    }

    public function lga(): BelongsTo
    {
        return $this->belongsTo(Lga::class, 'lga_id');
    }

    public function salesRegion(): BelongsTo
    {
        return $this->belongsTo(SalesRegion::class, 'sales_region_id');
    }

    public function regionalManager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'regional_manager_id');
    }

    public function areaSalesManager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'area_sales_manager_id');
    }

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class, 'distributor_id');
    }

    public function merchandiserTeamLead(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merchandiser_team_lead_id');
    }

    public function distributorMerchandisers(): HasMany
    {
        return $this->hasMany(self::class, 'distributor_id');
    }

    public function teamMerchandisers(): HasMany
    {
        return $this->hasMany(self::class, 'merchandiser_team_lead_id');
    }

    public function merchandiserAssignmentType(): ?string
    {
        if ($this->distributor_id !== null) {
            return 'Distributor';
        }

        if ($this->merchandiser_team_lead_id !== null) {
            return 'Team Lead';
        }

        return null;
    }

    public function merchandiserAssignmentName(): ?string
    {
        return $this->distributor?->name ?? $this->merchandiserTeamLead?->name;
    }

    public function asms(): HasMany
    {
        return $this->hasMany(self::class, 'regional_manager_id');
    }

    public function csrs(): HasMany
    {
        return $this->hasMany(self::class, 'area_sales_manager_id');
    }

    public function assignedStates(): BelongsToMany
    {
        return $this->belongsToMany(State::class, 'area_sales_manager_states', 'area_sales_manager_id', 'state_id')
            ->withTimestamps();
    }

    public function isRegionalManager(): bool
    {
        return $this->hasRole(UserRole::RegionalManager->value);
    }

    public function isAreaSalesManager(): bool
    {
        return $this->hasRole(UserRole::AreaSalesManager->value);
    }

    public function isStateSupervisor(): bool
    {
        return $this->hasRole(UserRole::Supervisor->value)
            && $this->supervisor_scope === SupervisorScope::State;
    }

    public function isNationalSupervisor(): bool
    {
        return $this->hasRole(UserRole::Supervisor->value)
            && $this->supervisor_scope === SupervisorScope::National;
    }

    public function isSalesMaster(): bool
    {
        return $this->hasAnyRole(UserRole::salesMasters()) || $this->isNationalSupervisor();
    }

    public function canViewNationalSales(): bool
    {
        return $this->isSalesMaster()
            || $this->hasRole(UserRole::Auditor->value)
            || $this->isHr();
    }

    public function canManageSalesHierarchy(): bool
    {
        return $this->isSalesMaster();
    }

    public function canManageSalesTargets(): bool
    {
        return $this->isSalesMaster();
    }

    public function canSetSalesTargets(): bool
    {
        return $this->canManageSalesTargets()
            || $this->isRegionalManager()
            || $this->isAreaSalesManager()
            || $this->isHr()
            || $this->hasRole(UserRole::Supervisor->value);
    }

    public function canSetPeopleSalesTargets(): bool
    {
        return $this->canManageSalesTargets() || $this->isHr();
    }

    public function canApproveSalesTargets(): bool
    {
        return $this->isSalesMaster();
    }

    public function currentSalesRegionId(): ?int
    {
        if ($this->sales_region_id !== null) {
            return (int) $this->sales_region_id;
        }

        return $this->state?->sales_region_id !== null
            ? (int) $this->state->sales_region_id
            : null;
    }

    public function canAccessSalesRegion(int $salesRegionId): bool
    {
        return $this->isSalesMaster()
            || ($this->isRegionalManager() && (int) $this->sales_region_id === $salesRegionId);
    }

    public function managedWarehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class, 'manager_id');
    }

    /**
     * Warehouses where the user is either the operational manager or the
     * regional manager in charge.
     */
    public function warehousesInCharge(): Builder
    {
        return Warehouse::query()->inChargeOf($this);
    }

    /**
     * @return Collection<int, int>
     */
    public function warehouseIdsInCharge(): Collection
    {
        return $this->warehousesInCharge()
            ->pluck('id')
            ->map(fn ($id): int => (int) $id);
    }

    /**
     * Whether the user manages at least one warehouse, regardless of role.
     * Used to grant warehouse-dashboard access to e.g. production managers
     * assigned as warehouse managers.
     */
    public function managesWarehouses(): bool
    {
        return $this->warehousesInCharge()->exists();
    }

    /**
     * Whether the user is in charge of at least one central warehouse.
     */
    public function managesCentralWarehouse(): bool
    {
        return $this->warehousesInCharge()->where('type', 'central')->exists();
    }

    /**
     * Central warehouse managers can view every order in the system.
     */
    public function canViewAllOrders(): bool
    {
        return $this->hasRole(UserRole::WarehouseManager->value) && $this->managesCentralWarehouse();
    }

    /**
     * Whether the user may access warehouse operations: warehouse managers
     * by role, or any user assigned as a warehouse manager or regional
     * manager in charge.
     */
    public function canManageWarehouses(): bool
    {
        return $this->hasRole('warehouse_manager') || $this->managesWarehouses();
    }

    public function canAccessWarehouseManagerDashboard(): bool
    {
        if ($this->isAreaSalesManager()) {
            return false;
        }

        if ($this->isRegionalManager()) {
            return $this->warehouseIdsInCharge()->isNotEmpty();
        }

        return $this->canManageWarehouses();
    }

    public function salesWarehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class, 'sales_person_id');
    }

    public function agentStocks(): HasMany
    {
        return $this->hasMany(AgentStock::class, 'user_id');
    }

    /**
     * Get the customers assigned to this user as lead.
     */
    public function leadCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'lead_id');
    }

    /**
     * Get the customers assigned to this user as rep.
     */
    public function repCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'rep_id');
    }

    /**
     * Customers where this user is one of the leads (many-to-many).
     */
    public function customersLed(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'customer_lead', 'user_id', 'customer_id')->withTimestamps();
    }

    /**
     * Customers where this user is one of the reps (many-to-many).
     */
    public function customersRepped(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'customer_rep', 'user_id', 'customer_id')->withTimestamps();
    }

    /**
     * Scope a query to only include active users.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * @return array<int, string>
     */
    public static function activeLeadOptions(): array
    {
        return static::where('role', UserRole::Lead->value)
            ->active()
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function activeRepOptions(): array
    {
        return static::where('role', UserRole::Rep->value)
            ->active()
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Options for portfolio assignment pickers: active reps (EPAs) and team
     * leads, labeled with their role so they are distinguishable.
     *
     * @return array<int, string>
     */
    public static function portfolioAssigneeOptions(): array
    {
        return static::whereIn('role', [UserRole::Rep->value, UserRole::Lead->value])
            ->active()
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (User $user): array => [
                $user->id => $user->name.' — '.($user->role === UserRole::Lead->value ? UserRole::Lead->getLabel() : UserRole::Rep->getLabel()),
            ])
            ->all();
    }
}
