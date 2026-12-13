<?php

namespace App\Filament\Pages\Concerns;

use Filament\Actions\Action;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;

trait HasDashboardBreakdownModals
{
    public ?string $breakdownCategory = null;

    public ?string $breakdownType = null;

    public ?string $breakdownApprovalType = null;

    public ?int $breakdownUserId = null;

    public ?string $breakdownEntityType = null;

    public ?int $breakdownEntityId = null;

    public ?string $breakdownProduct = null;

    public ?int $breakdownGrammage = null;

    #[On('open-credit-breakdown')]
    public function openCreditBreakdown(string $category): void
    {
        $this->breakdownCategory = $category;
        $this->breakdownType = 'credit';
        $this->mountAction('creditBreakdown');
    }

    #[On('open-order-breakdown')]
    public function openOrderBreakdown(string $category): void
    {
        $this->breakdownCategory = $category;
        $this->breakdownType = 'order';
        $this->mountAction('orderBreakdown');
    }

    #[On('open-office-sales-breakdown')]
    public function openOfficeSalesBreakdown(): void
    {
        $this->breakdownType = 'office_sales';
        $this->mountAction('officeSalesBreakdown');
    }

    #[On('open-csr-order-breakdown')]
    public function openCsrOrderBreakdown(): void
    {
        $this->breakdownType = 'csr_order';
        $this->mountAction('csrOrderBreakdown');
    }

    #[On('open-approval-breakdown')]
    public function openApprovalBreakdown(string $type): void
    {
        $this->breakdownApprovalType = $type;
        $this->mountAction('approvalBreakdown');
    }

    #[On('open-revenue-breakdown')]
    public function openRevenueBreakdown(): void
    {
        $this->breakdownType = 'revenue';
        $this->mountAction('revenueBreakdown');
    }

    #[On('open-rep-sales-breakdown')]
    public function openRepSalesBreakdown(int $userId): void
    {
        $this->breakdownUserId = $userId;
        $this->unmountAction(cancelParentActions: false);
        $this->mountAction('repSalesBreakdown');
    }

    #[On('back-to-rep-sales-listing')]
    public function backToRepSalesListing(): void
    {
        $this->breakdownUserId = null;
        $this->unmountAction(cancelParentActions: false);
        $this->mountAction('repSalesBreakdown');
    }

    #[On('open-stock-movement-breakdown')]
    public function openStockMovementBreakdown(?string $entityType = null, ?int $entityId = null, ?string $product = null, ?int $grammage = null): void
    {
        $this->breakdownEntityType = $entityType;
        $this->breakdownEntityId = $entityId;
        $this->breakdownProduct = $product;
        $this->breakdownGrammage = $grammage;
        $this->unmountAction(cancelParentActions: false);
        $this->mountAction('stockMovementBreakdown');
    }

    #[On('open-customer-breakdown')]
    public function openCustomerBreakdown(): void
    {
        $this->mountAction('customerBreakdown');
    }

    #[On('open-customers-added-today')]
    public function openCustomersAddedToday(): void
    {
        $this->mountAction('customersAddedToday');
    }

    #[On('open-prospect-breakdown')]
    public function openProspectBreakdown(): void
    {
        $this->mountAction('prospectBreakdown');
    }

    #[On('open-loyal-breakdown')]
    public function openLoyalBreakdown(): void
    {
        $this->mountAction('loyalBreakdown');
    }

    protected function getCreditBreakdownAction(): Action
    {
        return Action::make('creditBreakdown')
            ->label('Credit Breakdown')
            ->icon('heroicon-o-banknotes')
            ->modalHeading('Credit Outstanding Breakdown')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.credit-breakdown-modal', [
                    'type' => 'credit',
                    'category' => $this->breakdownCategory,
                ]);
            })
            ->visible(fn (): bool => auth()->user()->hasAnyRole([
                'community_sales_representative',
                'open_market',
                'retail_market',
                'supervisor',
                'accountant',
                'general_accountant',
                'auditor',
                'manager',
                'general_manager',
                'admin',
            ]));
    }

    protected function getOrderBreakdownAction(): Action
    {
        return Action::make('orderBreakdown')
            ->label('Order Breakdown')
            ->icon('heroicon-o-shopping-cart')
            ->modalHeading('Order Value Breakdown')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.order-breakdown-modal', [
                    'type' => 'order',
                    'category' => $this->breakdownCategory,
                ]);
            })
            ->visible(fn (): bool => auth()->user()->hasAnyRole([
                'rep',
                'lead',
                'sales',
                'community_sales_representative',
                'open_market',
                'retail_market',
                'supervisor',
                'accountant',
                'general_accountant',
                'auditor',
                'manager',
                'general_manager',
                'admin',
            ]));
    }

    protected function getAllOrderBreakdownAction(): Action
    {
        return Action::make('allOrderBreakdown')
            ->label('Order Breakdown')
            ->icon('heroicon-o-shopping-cart')
            ->modalHeading('All Orders Breakdown')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.order-breakdown-modal', [
                    'type' => 'order',
                    'category' => null,
                ]);
            })
            ->visible(fn (): bool => auth()->user()?->hasAnyRole([
                'rep',
                'lead',
                'sales',
                'community_sales_representative',
                'open_market',
                'retail_market',
                'supervisor',
                'accountant',
                'general_accountant',
                'auditor',
                'manager',
                'general_manager',
                'admin',
            ]) ?? false);
    }

    protected function getOfficeSalesBreakdownAction(): Action
    {
        return Action::make('officeSalesBreakdown')
            ->label('Office Sales Breakdown')
            ->icon('heroicon-o-building-office')
            ->modalHeading('Office Sales Breakdown')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.office-sales-breakdown-modal');
            })
            ->visible(fn (): bool => auth()->user()->hasAnyRole([
                'sales',
                'manager',
                'admin',
                'general_manager',
                'accountant',
                'general_accountant',
                'auditor',
            ]));
    }

    protected function getCsrOrderBreakdownAction(): Action
    {
        return Action::make('csrOrderBreakdown')
            ->label('CSR Completed Orders')
            ->icon('heroicon-o-check-badge')
            ->modalHeading('CSR Completed Orders Breakdown')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.csr-order-breakdown-modal');
            })
            ->visible(fn (): bool => auth()->user()->hasAnyRole([
                'supervisor',
                'manager',
                'admin',
                'general_manager',
                'accountant',
                'general_accountant',
                'auditor',
            ]));
    }

    protected function getApprovalBreakdownAction(): Action
    {
        return Action::make('approvalBreakdown')
            ->label('Pending Approvals')
            ->icon('heroicon-o-clock')
            ->modalHeading(fn (): string => $this->getApprovalBreakdownHeading())
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.approval-breakdown-modal', [
                    'type' => $this->breakdownApprovalType,
                ]);
            })
            ->visible(fn (): bool => auth()->user()?->hasAnyRole(['supervisor', 'manager', 'admin']));
    }

    protected function getRevenueBreakdownAction(): Action
    {
        return Action::make('revenueBreakdown')
            ->label('Revenue Breakdown')
            ->icon('heroicon-o-banknotes')
            ->modalHeading('Revenue Breakdown by Agent')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.revenue-breakdown-modal');
            })
            ->visible(fn (): bool => auth()->user()?->hasAnyRole([
                'supervisor',
                'manager',
                'general_manager',
                'admin',
                'accountant',
                'general_accountant',
                'auditor',
            ]) ?? false);
    }

    protected function getRepSalesBreakdownAction(): Action
    {
        return Action::make('repSalesBreakdown')
            ->label('Rep & Lead Sales Breakdown')
            ->icon('heroicon-o-chart-bar')
            ->modalHeading('Rep & Lead Sales Breakdown')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.rep-sales-breakdown-modal', [
                    'userId' => $this->breakdownUserId,
                ]);
            })
            ->visible(fn (): bool => auth()->user()?->hasAnyRole(['accountant', 'general_accountant', 'auditor']) ?? false);
    }

    protected function getStockMovementBreakdownAction(): Action
    {
        return Action::make('stockMovementBreakdown')
            ->label('Stock Movement Drill-down')
            ->icon('heroicon-o-arrow-path')
            ->modalHeading('Stock Movement Drill-down')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.stock-movement-breakdown-modal', [
                    'entityType' => $this->breakdownEntityType,
                    'entityId' => $this->breakdownEntityId,
                    'product' => $this->breakdownProduct,
                    'grammage' => $this->breakdownGrammage,
                ]);
            })
            ->visible(fn (): bool => auth()->user()?->hasAnyRole(['accountant', 'general_accountant', 'auditor', 'warehouse_manager', 'manager', 'admin', 'general_manager']) ?? false);
    }

    protected function getCustomerBreakdownAction(): Action
    {
        return Action::make('customerBreakdown')
            ->label('Customer Breakdown')
            ->icon('heroicon-o-users')
            ->modalHeading('Customer Breakdown')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.customer-breakdown-modal', [
                    'mode' => 'all',
                ]);
            })
            ->visible(fn (): bool => auth()->user()?->hasAnyRole([
                'admin',
                'manager',
                'general_manager',
                'accountant',
                'general_accountant',
                'auditor',
            ]) ?? false);
    }

    protected function getProspectBreakdownAction(): Action
    {
        return Action::make('prospectBreakdown')
            ->label('Prospect Breakdown')
            ->icon('heroicon-o-user')
            ->modalHeading('Prospects Breakdown')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.customer-breakdown-modal', [
                    'mode' => 'prospect',
                ]);
            })
            ->visible(fn (): bool => auth()->user()?->hasAnyRole([
                'admin',
                'manager',
                'general_manager',
                'accountant',
                'general_accountant',
                'auditor',
            ]) ?? false);
    }

    protected function getLoyalBreakdownAction(): Action
    {
        return Action::make('loyalBreakdown')
            ->label('Loyal Customer Breakdown')
            ->icon('heroicon-o-heart')
            ->modalHeading('Loyal Customers Breakdown')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.customer-breakdown-modal', [
                    'mode' => 'loyal',
                ]);
            })
            ->visible(fn (): bool => auth()->user()?->hasAnyRole([
                'admin',
                'manager',
                'general_manager',
                'accountant',
                'general_accountant',
                'auditor',
            ]) ?? false);
    }

    protected function getCustomersAddedTodayAction(): Action
    {
        return Action::make('customersAddedToday')
            ->label('Customers Added Today')
            ->icon('heroicon-o-user-plus')
            ->modalHeading('Customers Added Today')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(function (): View {
                return view('filament.customers-added-today-modal');
            })
            ->visible(fn (): bool => auth()->user()?->hasAnyRole([
                'admin',
                'manager',
                'general_manager',
                'accountant',
                'general_accountant',
                'auditor',
            ]) ?? false);
    }

    protected function getApprovalBreakdownHeading(): string
    {
        $isManager = auth()->user()?->hasAnyRole(['manager', 'admin']) ?? false;

        if ($isManager) {
            return match ($this->breakdownApprovalType) {
                'stock_count' => 'Open Market Stock Count Approvals',
                'sales_records' => 'Open Market Sales Record Approvals',
                'damaged_return' => 'Open Market Damaged Stock Returns',
                default => 'Pending Stock Transfers',
            };
        }

        return match ($this->breakdownApprovalType) {
            'stock_count' => 'Pending Stock Count Approvals',
            'sales_records' => 'Pending Sales Record Approvals',
            'damaged_return' => 'Damaged Stock Returns Awaiting Supervisor',
            default => 'Pending Stock Transfer Approvals',
        };
    }
}
