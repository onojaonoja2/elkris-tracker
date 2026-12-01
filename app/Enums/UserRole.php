<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum UserRole: string implements HasLabel
{
    case Admin = 'admin';
    case Manager = 'manager';
    case Supervisor = 'supervisor';
    case Lead = 'lead';
    case Rep = 'rep';
    case FieldAgent = 'field_agent';
    case CommunitySalesRepresentative = 'community_sales_representative';
    case OpenMarket = 'open_market';
    case RetailMarket = 'retail_market';
    case Sales = 'sales';
    case WarehouseManager = 'warehouse_manager';
    case Accountant = 'accountant';
    case GeneralAccountant = 'general_accountant';
    case Auditor = 'auditor';
    case ProcurementOfficer = 'procurement_officer';
    case GeneralManager = 'general_manager';
    case ProductionManagement = 'production_management';
    case Hr = 'hr';

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Manager => 'Manager',
            self::Supervisor => 'Supervisor',
            self::Lead => 'Team Lead',
            self::Rep => 'Elkris Portfolio Agent',
            self::FieldAgent => 'Field Agent',
            self::CommunitySalesRepresentative => 'Community Sales Rep',
            self::OpenMarket => 'Open Market',
            self::RetailMarket => 'Retail Market',
            self::Sales => 'Sales',
            self::WarehouseManager => 'Warehouse Manager',
            self::Accountant => 'Accountant',
            self::GeneralAccountant => 'General Accountant',
            self::Auditor => 'Auditor',
            self::ProcurementOfficer => 'Procurement Officer',
            self::GeneralManager => 'General Manager',
            self::ProductionManagement => 'Production Management',
            self::Hr => 'HR',
        };
    }

    public function color(): ?string
    {
        return match ($this) {
            self::Admin => 'danger',
            self::Manager => 'primary',
            self::Supervisor => 'info',
            self::Lead => 'warning',
            self::Rep => 'success',
            self::FieldAgent => 'info',
            self::CommunitySalesRepresentative => 'success',
            self::OpenMarket => 'gray',
            self::RetailMarket => 'gray',
            self::Sales => 'warning',
            self::WarehouseManager => 'info',
            self::Accountant => 'primary',
            self::GeneralAccountant => 'primary',
            self::Auditor => 'warning',
            self::ProcurementOfficer => 'info',
            self::GeneralManager => 'danger',
            self::ProductionManagement => 'warning',
            self::Hr => 'info',
        };
    }

    public function isFieldAgent(): bool
    {
        return in_array($this, [
            self::FieldAgent,
            self::CommunitySalesRepresentative,
            self::OpenMarket,
            self::RetailMarket,
        ]);
    }

    public function isManagement(): bool
    {
        return in_array($this, [
            self::Admin,
            self::Manager,
            self::GeneralManager,
        ]);
    }

    public function isCommunitySalesRep(): bool
    {
        return $this === self::CommunitySalesRepresentative;
    }

    public function isGeneralAccountant(): bool
    {
        return $this === self::GeneralAccountant;
    }

    public function isGeneralManager(): bool
    {
        return $this === self::GeneralManager;
    }

    public function isAuditor(): bool
    {
        return $this === self::Auditor;
    }

    public function isProcurementOfficer(): bool
    {
        return $this === self::ProcurementOfficer;
    }

    /**
     * @return array<int, string>
     */
    public static function financeViewers(): array
    {
        return [
            self::Accountant->value,
            self::GeneralAccountant->value,
            self::Auditor->value,
            self::Manager->value,
            self::GeneralManager->value,
            self::Admin->value,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function payrollViewers(): array
    {
        return [
            self::Hr->value,
            ...self::financeViewers(),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function payrollApprovers(): array
    {
        return self::financeViewers();
    }

    /**
     * @return array<int, string>
     */
    public static function unitPriceEditors(): array
    {
        return [
            self::Accountant->value,
            self::GeneralAccountant->value,
            self::Auditor->value,
            self::Manager->value,
            self::GeneralManager->value,
            self::Admin->value,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function systemCartonPriceEditors(): array
    {
        return [
            self::Manager->value,
            self::GeneralManager->value,
            self::Admin->value,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function transactionCartonPriceEditors(): array
    {
        return [
            self::Accountant->value,
            self::GeneralAccountant->value,
            self::Auditor->value,
            self::Manager->value,
            self::GeneralManager->value,
            self::Admin->value,
        ];
    }

    /**
     * @return array<int, string>
     */
    /**
     * @return array<int, string>
     */
    public static function procurementViewers(): array
    {
        return [
            self::Admin->value,
            self::GeneralManager->value,
            self::Manager->value,
            self::ProcurementOfficer->value,
            self::Accountant->value,
            self::GeneralAccountant->value,
            self::Auditor->value,
            self::WarehouseManager->value,
            self::Supervisor->value,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function procurementCreators(): array
    {
        return [
            self::Admin->value,
            self::GeneralManager->value,
            self::Manager->value,
            self::ProcurementOfficer->value,
            self::Auditor->value,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function procurementApprovers(): array
    {
        return [
            self::Admin->value,
            self::GeneralManager->value,
            self::Manager->value,
            self::Accountant->value,
            self::GeneralAccountant->value,
            self::Auditor->value,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function procurementManagers(): array
    {
        return [
            self::Admin->value,
            self::GeneralManager->value,
            self::Manager->value,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function procurementReceivers(): array
    {
        return [
            self::Admin->value,
            self::GeneralManager->value,
            self::Manager->value,
            self::WarehouseManager->value,
            self::Supervisor->value,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function stockAdjustmentRequesters(): array
    {
        return [
            self::Admin->value,
            self::GeneralManager->value,
            self::Manager->value,
            self::WarehouseManager->value,
            self::Supervisor->value,
            self::Auditor->value,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function stockAdjustmentApprovers(): array
    {
        return [
            self::Admin->value,
            self::GeneralManager->value,
            self::Manager->value,
            self::Accountant->value,
            self::GeneralAccountant->value,
            self::Auditor->value,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function logisticsManagers(): array
    {
        return [
            self::Admin->value,
            self::GeneralManager->value,
            self::Manager->value,
            self::WarehouseManager->value,
            self::Supervisor->value,
        ];
    }

    public function isLogisticsManager(): bool
    {
        return in_array($this->value, self::logisticsManagers(), true);
    }

    public function isFinanceViewer(): bool
    {
        return in_array($this->value, self::financeViewers(), true);
    }
}
