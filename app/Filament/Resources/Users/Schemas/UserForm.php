<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\SupervisorScope;
use App\Models\Lga;
use App\Models\State;
use App\Models\User;
use App\Rules\ElevenDigitPhoneNumber;
use App\Services\CsrAsmAssignmentService;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\MultiSelect;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required(),
                TextInput::make('phone')
                    ->label('Phone Number')
                    ->tel()
                    ->maxLength(11)
                    ->rule(new ElevenDigitPhoneNumber)
                    ->placeholder('e.g. 08012345678'),
                Checkbox::make('sms_notifications')
                    ->label('Receive SMS notifications'),
                DateTimePicker::make('email_verified_at'),
                TextInput::make('password')
                    ->password()
                    ->required(),
                TextInput::make('my_id')
                    ->label('Internal ID')
                    ->numeric()
                    ->disabled()
                    ->dehydrated(false)
                    ->visible(fn (string $operation): bool => $operation === 'edit'),
                Select::make('role')
                    ->label('Primary Role')
                    ->options(fn (string $operation): array => $operation === 'create'
                        ? self::getCreateRoleOptions()
                        : self::getRoleOptions())
                    ->required()
                    ->default(fn (): string => self::requestedAgentRole() ?? 'community_sales_representative')
                    ->disabled(fn (string $operation): bool => $operation === 'create' && self::requestedAgentRole() !== null)
                    ->dehydrated()
                    ->selectablePlaceholder(false)
                    ->live(),

                Select::make('additional_roles')
                    ->label('Additional Roles')
                    ->options(array_diff_key(self::getRoleOptions(), ['auditor' => true]))
                    ->multiple()
                    ->visible(fn (): bool => auth()->user()->hasAnyRole(['admin', 'general_manager']))
                    ->live(),

                Select::make('supervisor_scope')
                    ->label('Supervisor Scope')
                    ->options(SupervisorScope::class)
                    ->default(SupervisorScope::National->value)
                    ->visible(fn (callable $get): bool => self::hasRoleValue($get, 'supervisor'))
                    ->required(fn (callable $get): bool => self::hasRoleValue($get, 'supervisor'))
                    ->live(),

                Select::make('sales_region_id')
                    ->label(fn (callable $get): string => self::hasRoleValue($get, 'accountant')
                        ? 'Finance Zone (North/South)'
                        : 'Sales Region')
                    ->helperText(fn (callable $get): ?string => self::hasRoleValue($get, 'accountant')
                        ? 'Leave blank for national visibility, or assign North/South to scope this accountant.'
                        : null)
                    ->relationship('salesRegion', 'name')
                    ->searchable()
                    ->preload()
                    ->visible(fn (callable $get): bool => self::hasRoleValue($get, 'regional_manager')
                        || self::hasRoleValue($get, 'accountant'))
                    ->required(fn (callable $get): bool => self::hasRoleValue($get, 'regional_manager')),

                Select::make('regional_manager_id')
                    ->label('Regional Manager')
                    ->relationship('regionalManager', 'name', function ($query, callable $get) {
                        $user = auth()->user();

                        if ($user?->isRegionalManager()) {
                            return $query->whereKey($user->id);
                        }

                        return $query->where('role', 'regional_manager')
                            ->where(function ($query) use ($get): void {
                                $query->where('is_active', true)
                                    ->when($get('regional_manager_id'), fn ($query, $id) => $query->orWhere('id', $id));
                            });
                    })
                    ->default(fn (): ?int => auth()->user()?->isRegionalManager() ? auth()->id() : null)
                    ->searchable()
                    ->preload()
                    ->disabled(fn (): bool => auth()->user()?->isRegionalManager() ?? false)
                    ->visible(fn (callable $get): bool => self::hasRoleValue($get, 'area_sales_manager'))
                    ->required(fn (callable $get): bool => self::hasRoleValue($get, 'area_sales_manager')
                        && ! (auth()->user()?->isRegionalManager() ?? false)),

                MultiSelect::make('assignedStates')
                    ->label('Assigned States')
                    ->relationship('assignedStates', 'name', function ($query, callable $get) {
                        $user = auth()->user();

                        if ($user?->isRegionalManager()) {
                            $regionId = $user->currentSalesRegionId();

                            return $regionId
                                ? $query->where('sales_region_id', $regionId)
                                : $query;
                        }

                        return $query;
                    })
                    ->searchable()
                    ->preload()
                    ->visible(fn (callable $get): bool => self::hasRoleValue($get, 'area_sales_manager'))
                    ->required(fn (callable $get): bool => self::hasRoleValue($get, 'area_sales_manager')),

                Select::make('area_sales_manager_id')
                    ->label('Area Sales Manager')
                    ->relationship('areaSalesManager', 'name', function ($query, callable $get) {
                        $user = auth()->user();

                        return $query->where('role', 'area_sales_manager')
                            ->when($user?->isRegionalManager(), fn ($query) => $query->where('regional_manager_id', $user->id))
                            ->when($user?->isAreaSalesManager(), fn ($query) => $query->whereKey($user->id))
                            ->when($user?->isStateSupervisor(), fn ($query) => $query->whereHas('assignedStates', fn ($query) => $query->where('state_id', $user->state_id)))
                            ->when($get('state_id'), fn ($query, $stateId) => $query->whereHas('assignedStates', fn ($query) => $query->where('state_id', $stateId)))
                            ->where(function ($query) use ($get): void {
                                $query->where('is_active', true)
                                    ->when($get('area_sales_manager_id'), fn ($query, $id) => $query->orWhere('id', $id));
                            });
                    })
                    ->default(fn (): ?int => auth()->user()?->isAreaSalesManager() ? auth()->id() : null)
                    ->searchable()
                    ->preload()
                    ->helperText('Auto-filled when exactly one ASM covers the selected state. Select manually when multiple ASMs cover the state.')
                    ->disabled(fn (): bool => auth()->user()?->isAreaSalesManager() ?? false)
                    ->visible(fn (callable $get): bool => self::hasRoleValue($get, 'community_sales_representative'))
                    ->required(fn (callable $get): bool => self::hasRoleValue($get, 'community_sales_representative')
                        && ! (auth()->user()?->isAreaSalesManager() ?? false)),

                Select::make('state_id')
                    ->label('State')
                    ->options(fn (?User $record): array => self::stateOptions($record))
                    ->searchable()
                    ->live(debounce: 300)
                    ->required(fn (callable $get): bool => self::hasRoleValue($get, 'community_sales_representative')
                        || self::hasRoleValue($get, 'merchandiser')
                        || (self::hasRoleValue($get, 'supervisor') && $get('supervisor_scope') === 'state'))
                    ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                        $set('lga_id', null);

                        if (! self::hasRoleValue($get, 'community_sales_representative')) {
                            return;
                        }

                        $actor = auth()->user();

                        if (! $actor || $actor->isAreaSalesManager()) {
                            return;
                        }

                        $effectiveStateId = $actor->isStateSupervisor()
                            ? (int) $actor->state_id
                            : ($state ? (int) $state : null);

                        $asm = CsrAsmAssignmentService::uniqueAsmForState(
                            $effectiveStateId,
                            $actor->isRegionalManager() ? (int) $actor->id : null,
                        );

                        $set('area_sales_manager_id', $asm?->id);
                    }),

                Select::make('lga_id')
                    ->label('Local Government Area')
                    ->options(fn (Get $get) => $get('state_id')
                        ? Lga::where('state_id', $get('state_id'))->pluck('name', 'id')
                        : [])
                    ->searchable()
                    ->live(),

                TagsInput::make('assigned_cities')
                    ->label('Assigned Cities')
                    ->placeholder('Type a city and press Enter')
                    ->helperText('Optional. Enter any city the agent covers; cities do not need to be selected from a list.')
                    ->visible(fn (callable $get) => self::hasFieldAgentRole($get)),

                Select::make('lead_id')
                    ->label(fn (callable $get) => self::hasRoleValue($get, 'community_sales_representative')
                        ? 'Team Lead'
                        : (self::isOpenOrRetailMarket($get) ? 'Managing Manager' : 'Reports To'))
                    ->relationship('lead', 'name', function ($query, callable $get) {
                        if (self::hasRoleValue($get, 'community_sales_representative')) {
                            return $query->where('role', 'lead')
                                ->where(function ($query) use ($get): void {
                                    $query->where('is_active', true)
                                        ->when($get('lead_id'), fn ($query, $leadId) => $query->orWhere('id', $leadId));
                                });
                        }

                        if (self::isOpenOrRetailMarket($get)) {
                            return $query->whereIn('role', ['manager', 'admin', 'general_manager']);
                        }

                        return $query->where('role', 'lead');
                    })
                    ->visible(fn (callable $get) => self::needsLead($get))
                    ->required(fn (callable $get) => self::isOpenOrRetailMarket($get))
                    ->searchable()
                    ->live(),

                Select::make('portfolio_agent_id')
                    ->label('Assigned Rep')
                    ->relationship('portfolioAgent', 'name', fn ($query, callable $get) => $query->where('role', 'rep')
                        ->where(function ($query) use ($get): void {
                            $query->where('is_active', true)
                                ->when($get('portfolio_agent_id'), fn ($query, $repId) => $query->orWhere('id', $repId));
                        }))
                    ->searchable()
                    ->visible(fn (callable $get) => self::hasRoleValue($get, 'community_sales_representative'))
                    ->live(),

                Toggle::make('can_resubmit_receipts')
                    ->label('Allow receipt re-upload after rejection')
                    ->helperText('Lets this user re-upload rejected receipts and re-use the same receipt file while a previous record is still pending or rejected.')
                    ->visible(fn (): bool => auth()->user()?->hasRole('admin') ?? false)
                    ->dehydrated(fn (): bool => auth()->user()?->hasRole('admin') ?? false),
            ]);
    }

    /**
     * @return array<int|string, string>
     */
    protected static function stateOptions(?User $record = null): array
    {
        $actor = auth()->user();
        $query = State::query()->orderBy('name');

        if ($actor instanceof User) {
            if ($actor->isRegionalManager()) {
                $regionId = $actor->currentSalesRegionId();

                if ($regionId) {
                    $query->where('sales_region_id', $regionId);
                }
            } elseif ($actor->isAreaSalesManager()) {
                $query->whereIn('id', $actor->assignedStates()->pluck('states.id')->all());
            } elseif ($actor->isStateSupervisor()) {
                $query->whereKey($actor->state_id);
            }
        }

        $options = $query->pluck('name', 'id')->all();

        if ($record?->state_id && ! array_key_exists($record->state_id, $options)) {
            $currentState = State::find($record->state_id);

            if ($currentState) {
                $options[$currentState->id] = $currentState->name;
            }
        }

        return $options;
    }

    protected static function hasRoleValue(callable $get, string $role): bool
    {
        $primary = $get('role');
        $additional = $get('additional_roles') ?? [];

        if ($primary === $role) {
            return true;
        }

        return in_array($role, $additional);
    }

    protected static function hasFieldAgentRole(callable $get): bool
    {
        return self::hasRoleValue($get, 'community_sales_representative')
            || self::hasRoleValue($get, 'merchandiser')
            || self::hasRoleValue($get, 'open_market')
            || self::hasRoleValue($get, 'retail_market');
    }

    protected static function isOpenOrRetailMarket(callable $get): bool
    {
        return self::hasRoleValue($get, 'open_market')
            || self::hasRoleValue($get, 'retail_market');
    }

    protected static function needsLead(callable $get): bool
    {
        return self::hasRoleValue($get, 'rep')
            || self::hasRoleValue($get, 'community_sales_representative')
            || self::hasRoleValue($get, 'open_market')
            || self::hasRoleValue($get, 'retail_market');
    }

    /**
     * The locked agent category passed from the Add Agent page.
     */
    public static function requestedAgentRole(): ?string
    {
        $role = request()->query('role');

        return in_array($role, [
            'area_sales_manager',
            'community_sales_representative',
            'merchandiser',
        ], true) ? $role : null;
    }

    public static function getCreateRoleOptions(): array
    {
        $options = self::getRoleOptions();

        if (! auth()->user()->hasAnyRole(['admin', 'general_manager'])) {
            unset($options['auditor']);
        }

        return $options;
    }

    public static function getRoleOptions(): array
    {
        $user = auth()->user();

        $salesHierarchyOptions = [
            'regional_manager' => 'Regional Manager',
            'area_sales_manager' => 'Area Sales Manager',
            'community_sales_representative' => 'Community Sales Representative',
            'merchandiser' => 'Merchandiser',
            'open_market' => 'Open Market Agent',
            'retail_market' => 'Retail Market Agent',
        ];

        if ($user->hasAnyRole(['admin', 'general_manager'])) {
            return [
                'admin' => 'Administrator',
                'manager' => 'Manager',
                'general_manager' => 'General Manager',
                'general_accountant' => 'General Accountant',
                'auditor' => 'Auditor',
                'procurement_officer' => 'Procurement Officer',
                'supervisor' => 'Supervisor',
                'regional_manager' => 'Regional Manager',
                'area_sales_manager' => 'Area Sales Manager',
                'lead' => 'Team Lead',
                'rep' => 'Elkris Portfolio Agent',
                'community_sales_representative' => 'Community Sales Representative',
                'merchandiser' => 'Merchandiser',
                'open_market' => 'Open Market Agent',
                'retail_market' => 'Retail Market Agent',
                'sales' => 'Sales',
                'warehouse_manager' => 'Warehouse Manager',
                'accountant' => 'Accountant',
                'production_management' => 'Production Management',
                'hr' => 'HR',
            ];
        }

        if ($user->isRegionalManager()) {
            return [
                'area_sales_manager' => 'Area Sales Manager',
                'community_sales_representative' => 'Community Sales Representative',
                'merchandiser' => 'Merchandiser',
            ];
        }

        if ($user->isAreaSalesManager()) {
            return [
                'community_sales_representative' => 'Community Sales Representative',
                'merchandiser' => 'Merchandiser',
            ];
        }

        if ($user->hasRole('general_accountant')) {
            return array_merge($salesHierarchyOptions, [
                'accountant' => 'Accountant',
                'warehouse_manager' => 'Warehouse Manager',
            ]);
        }

        if ($user->isSalesMaster()) {
            return $salesHierarchyOptions;
        }

        if ($user->hasRole('supervisor')) {
            return [
                'community_sales_representative' => 'Community Sales Representative',
                'merchandiser' => 'Merchandiser',
                'open_market' => 'Open Market Agent',
                'retail_market' => 'Retail Market Agent',
            ];
        }

        if ($user->hasRole('general_accountant') || $user->hasRole('auditor')) {
            return [
                'accountant' => 'Accountant',
                'warehouse_manager' => 'Warehouse Manager',
            ];
        }

        return $salesHierarchyOptions;
    }
}
