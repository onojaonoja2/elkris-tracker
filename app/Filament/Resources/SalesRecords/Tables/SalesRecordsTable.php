<?php

namespace App\Filament\Resources\SalesRecords\Tables;

use App\Filament\Resources\SalesRecords\SalesRecordResource;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\User;
use App\Services\SalesRecordDeletionService;
use App\Services\SalesRecordService;
use App\Support\SalesScope;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class SalesRecordsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('agent.name')
                    ->label('Agent')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('agent_type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'open_market' => 'Open Market',
                        'retail_market' => 'Retail Market',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'open_market' => 'warning',
                        'retail_market' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('is_credit')
                    ->label('Sale Type')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Credit' : 'Paid')
                    ->color(fn (bool $state): string => $state ? 'warning' : 'success'),
                TextColumn::make('stock_source')
                    ->label('Stock Source')
                    ->badge()
                    ->placeholder('-')
                    ->formatStateUsing(fn (?string $state): ?string => match ($state) {
                        'held' => 'At Hand',
                        'warehouse' => 'Warehouse',
                        default => null,
                    })
                    ->color(fn (?string $state): string => $state === 'held' ? 'info' : 'warning'),
                TextColumn::make('customer_name')
                    ->label('Customer')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('customer.customer_name')
                    ->label('Linked Customer')
                    ->placeholder('-')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('vendor_name')
                    ->label('Market / Vendor')
                    ->placeholder('-'),
                TextColumn::make('warehouse.name')
                    ->label('Fulfilling Warehouse')
                    ->placeholder('-')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('business_name')
                    ->label('Business')
                    ->placeholder('-'),
                TextColumn::make('total_value')
                    ->label('Total (₦)')
                    ->money('NGN')
                    ->sortable(),
                TextColumn::make('products')
                    ->label('Products')
                    ->formatStateUsing(fn ($products) => collect($products)->map(fn ($p) => "{$p['quantity']}x {$p['product_name']}")->implode(', '))
                    ->limit(50)
                    ->toggleable(),
                TextColumn::make('expected_collection_date')
                    ->label('Expected Date')
                    ->date()
                    ->placeholder('-'),
                TextColumn::make('credit_status')
                    ->label('Credit Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => str_replace('_', ' ', ucfirst($state ?? '')))
                    ->color(fn (?string $state): string => match ($state) {
                        'pending_payment' => 'warning',
                        'partially_collected' => 'info',
                        'collected' => 'success',
                        'overdue' => 'danger',
                        default => 'gray',
                    })
                    ->placeholder('-'),
                TextColumn::make('payment_proof_status')
                    ->label('Payment Proof')
                    ->badge()
                    ->state(fn (SalesRecord $record): bool => $record->hasPaymentProof())
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Uploaded' : 'Missing')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                    ->visible(fn (): bool => auth()->user()->hasAnyRole(['accountant', 'general_accountant', 'auditor', 'supervisor', 'admin'])),
                TextColumn::make('proof_review_status')
                    ->label('Proof Review')
                    ->badge()
                    ->state(fn (SalesRecord $record): string => $record->hasPendingProofReview() ? 'Pending' : 'Not Requested')
                    ->color(fn (SalesRecord $record): string => $record->hasPendingProofReview() ? 'danger' : 'gray')
                    ->visible(fn (): bool => auth()->user()->hasAnyRole(['accountant', 'general_accountant', 'auditor', 'supervisor', 'admin'])),
                TextColumn::make('credit_authorization_status')
                    ->label('Credit Auth')
                    ->badge()
                    ->state(fn (SalesRecord $record): string => $record->is_credit
                        ? ($record->hasCreditAuthorization() ? 'Uploaded' : 'Missing')
                        : 'N/A')
                    ->color(fn (string $state): string => match ($state) {
                        'Uploaded' => 'success',
                        'Missing' => 'danger',
                        default => 'gray',
                    })
                    ->visible(fn (): bool => auth()->user()->hasAnyRole(['supervisor', 'manager', 'accountant', 'general_accountant', 'auditor', 'admin'])),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'receipt_uploaded' => 'info',
                        'verified_by_accountant' => 'primary',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => str_replace('_', ' ', ucfirst($state))),
                TextColumn::make('accountantVerifier.name')
                    ->label('Verified By (Acct)')
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Filter::make('created_at')
                    ->form([
                        DatePicker::make('created_from')
                            ->label('From Date')
                            ->closeOnDateSelection(),
                        DatePicker::make('created_until')
                            ->label('To Date')
                            ->closeOnDateSelection(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['created_from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date),
                            )
                            ->when(
                                $data['created_until'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date),
                            );
                    }),

                Filter::make('is_credit')
                    ->label('Sale Type')
                    ->form([
                        Select::make('sale_type')
                            ->label('Type')
                            ->options([
                                'paid' => 'Paid',
                                'credit' => 'Credit',
                            ])
                            ->placeholder('All'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                ($data['sale_type'] ?? null) === 'paid',
                                fn (Builder $query) => $query->where('is_credit', false),
                            )
                            ->when(
                                ($data['sale_type'] ?? null) === 'credit',
                                fn (Builder $query) => $query->where('is_credit', true),
                            );
                    }),

                Filter::make('credit_status')
                    ->label('Credit Status')
                    ->form([
                        Select::make('credit_status_filter')
                            ->label('Status')
                            ->options([
                                'pending_payment' => 'Pending Payment',
                                'partially_collected' => 'Partially Collected',
                                'collected' => 'Collected',
                                'overdue' => 'Overdue',
                            ])
                            ->placeholder('All'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                ($data['credit_status_filter'] ?? null) === 'overdue',
                                fn (Builder $query) => $query->whereIn('credit_status', ['pending_payment', 'partially_collected'])
                                    ->where('expected_collection_date', '<', now()->toDateString()),
                            )
                            ->when(
                                ($data['credit_status_filter'] ?? null) !== null
                                    && ($data['credit_status_filter'] ?? null) !== ''
                                    && ($data['credit_status_filter'] ?? null) !== 'overdue',
                                fn (Builder $query) => $query->where('credit_status', $data['credit_status_filter']),
                            );
                    }),

                SelectFilter::make('agent_role')
                    ->label('Agent Role')
                    ->options([
                        'area_sales_manager' => 'Area Sales Manager',
                        'community_sales_representative' => 'Community Sales Representative',
                        'merchandiser' => 'Merchandiser',
                        'open_market' => 'Open Market Agent',
                        'retail_market' => 'Retail Market Agent',
                        'warehouse_manager' => 'Warehouse Manager',
                        'regional_manager' => 'Regional Manager',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            $data['value'] ?? null,
                            fn (Builder $query, string $role): Builder => $query
                                ->whereHas('agent', fn (Builder $query) => $query->where('role', $role)),
                        )),

                SelectFilter::make('area_sales_manager_id')
                    ->label('Area Sales Manager')
                    ->searchable()
                    ->options(function (): array {
                        $user = auth()->user();
                        $isScoped = $user->isRegionalManager()
                            || $user->isAreaSalesManager()
                            || $user->hasRole('supervisor');

                        return User::query()
                            ->where('role', 'area_sales_manager')
                            ->when(
                                $isScoped,
                                fn (Builder $query) => $query->whereIn('id', SalesScope::for($user)->asmIds() ?: [-1]),
                            )
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            $data['value'] ?? null,
                            fn (Builder $query, int $asmId): Builder => $query->where('area_sales_manager_id', $asmId),
                        )),
            ])
            ->recordActions([

                SalesRecordResource::getViewActionForResource(SalesRecordResource::class),

                Action::make('adjustCartonPrice')
                    ->label('Adjust Carton Price')
                    ->icon('heroicon-o-banknotes')
                    ->color('warning')
                    ->visible(fn (SalesRecord $record): bool => (auth()->user()?->canSetTransactionCartonPrice() ?? false)
                        && ! $record->isLocked()
                        && ! empty($record->products))
                    ->form(function (SalesRecord $record): array {
                        return [
                            Repeater::make('prices')
                                ->label('Sale Items')
                                ->schema([
                                    Hidden::make('line_index'),
                                    TextInput::make('product')
                                        ->label('Product')
                                        ->disabled()
                                        ->dehydrated(false),
                                    TextInput::make('quantity')
                                        ->label('Total Pieces')
                                        ->disabled()
                                        ->dehydrated(false),
                                    TextInput::make('carton_price')
                                        ->label('Carton Price (₦)')
                                        ->numeric()
                                        ->prefix('₦')
                                        ->minValue(0)
                                        ->nullable()
                                        ->helperText('Leave blank to use the system default, if one exists.'),
                                ])
                                ->default(fn (): array => collect($record->products ?? [])->map(function (array $product, int $index): array {
                                    $productType = ProductType::where('name', $product['product_name'] ?? null)->first();

                                    return [
                                        'line_index' => $index,
                                        'product' => ($product['product_name'] ?? 'Unknown')
                                            .' ('.ProductType::formatGrammage($productType, (int) ($product['grammage'] ?? 0)).')',
                                        'quantity' => $product['quantity'] ?? 0,
                                        'carton_price' => $product['carton_price'] ?? null,
                                    ];
                                })->all())
                                ->addable(false)
                                ->deletable(false)
                                ->reorderable(false),
                        ];
                    })
                    ->action(function (SalesRecord $record, array $data): void {
                        $prices = collect($data['prices'] ?? [])
                            ->mapWithKeys(fn (array $line): array => [
                                (int) ($line['line_index'] ?? 0) => $line['carton_price'] ?? null,
                            ])
                            ->all();

                        try {
                            SalesRecordService::updateCartonPrices($record, $prices, auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Carton prices could not be updated')
                                ->body(collect($e->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Carton prices updated')
                            ->body('The sales record total has been recalculated.')
                            ->send();
                    })
                    ->modalHeading('Adjust Carton Prices')
                    ->modalDescription('Set a carton price for this transaction. This overrides the system-wide default for this sale only.')
                    ->modalSubmitActionLabel('Save Carton Prices'),

                Action::make('flagMerchandiserSale')
                    ->label('Flag Issue')
                    ->icon('heroicon-o-flag')
                    ->color('warning')
                    ->visible(fn (SalesRecord $record): bool => $record->isMerchandiserSale()
                        && ! $record->isFlaggedByAccountant()
                        && (auth()->user()?->isFinanceViewer() ?? false))
                    ->form([
                        Textarea::make('reason')
                            ->label('Issue / Clarification Needed')
                            ->required()
                            ->rows(3),
                    ])
                    ->requiresConfirmation()
                    ->modalHeading('Flag Merchandiser Sale')
                    ->action(function (SalesRecord $record, array $data) {
                        try {
                            SalesRecordService::flagMerchandiserSale($record, $data['reason'], auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Flag failed')->body($e->getMessage())->send();

                            return;
                        }

                        Notification::make()->warning()->title('Sale flagged for ASM clarification')->send();
                    }),

                // ACCOUNTANT: Approve (verify + confirm stock already deducted)
                Action::make('approveByAccountant')
                    ->label('Approve (Accountant)')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (SalesRecord $record) => ! $record->isMerchandiserSale()
                        && $record->status === 'pending'
                        && (! $record->requiresSupervisorApproval() || $record->supervisor_verified_at !== null)
                        && (auth()->user()?->isFinanceViewer() ?? false))
                    ->form(function () {
                        return [
                            Textarea::make('accountant_notes')
                                ->label('Approval Notes'),
                        ];
                    })
                    ->action(function (SalesRecord $record, array $data) {
                        try {
                            SalesRecordService::approve($record, $data, auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Approval failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()->title('Sales record approved')->success()->send();
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Approve Sales Record')
                    ->modalDescription('Confirm approval. Stock was already deducted when the sale was submitted.'),

                // ACCOUNTANT: Reject with reason
                Action::make('rejectByAccountant')
                    ->label('Reject (Accountant)')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (SalesRecord $record) => ! $record->isMerchandiserSale()
                        && $record->status === 'pending'
                        && (! $record->requiresSupervisorApproval() || $record->supervisor_verified_at !== null)
                        && (auth()->user()?->isFinanceViewer() ?? false))
                    ->form([
                        Textarea::make('rejection_reason')
                            ->label('Reason for Rejection')
                            ->required(),
                    ])
                    ->action(function (SalesRecord $record, array $data) {
                        try {
                            SalesRecordService::reject($record, $data['rejection_reason'], auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Rejection failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()->title('Sales record rejected and stock restored')->danger()->send();
                    })
                    ->requiresConfirmation(),

                // Upload Payment Proof (credit sales only)
                Action::make('uploadPaymentProof')
                    ->label('Upload Payment Proof')
                    ->icon('heroicon-o-document-arrow-up')
                    ->color('warning')
                    ->visible(fn (SalesRecord $record): bool => $record->is_credit
                        && $record->status === 'approved'
                        && $record->isOutstanding()
                        && self::canAttachPaymentProof($record))
                    ->form([
                        FileUpload::make('payment_proof_path')
                            ->label('Payment Proof')
                            ->image()
                            ->maxSize(2048)
                            ->disk('s3')
                            ->directory('receipts/payment-proofs')
                            ->visibility('private')
                            ->imageEditor()
                            ->required(),
                    ])
                    ->action(function (SalesRecord $record, array $data) {
                        try {
                            SalesRecordService::attachPaymentProof($record, $data, auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Upload failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()->title('Payment proof uploaded')->success()->send();
                    })
                    ->modalHeading('Upload Payment Proof')
                    ->modalDescription('Attach proof of payment for this outstanding credit sale.'),

                // View Payment Proof
                Action::make('viewPaymentProof')
                    ->label('View Payment Proof')
                    ->icon('heroicon-o-photo')
                    ->color('info')
                    ->visible(fn (SalesRecord $record): bool => (bool) $record->payment_proof_path
                        && (auth()->user()->hasAnyRole(['accountant', 'general_accountant', 'auditor', 'supervisor', 'admin', 'sales'])
                            || $record->agent_id === auth()->id()))
                    ->modalContent(fn (SalesRecord $record) => view('filament.payment-proof', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalFooterActions(fn (SalesRecord $record): array => [
                        ...(self::canReplacePaymentProof($record) ? [self::makeReplacePaymentProofAction('replaceProofFromPreview')->cancelParentActions()] : []),
                        Action::make('closePreview')
                            ->label('Close')
                            ->color('gray')
                            ->close(),
                    ]),

                self::makeReplacePaymentProofAction(),

                // AGENT: Request payment proof review from accountants
                Action::make('requestProofReview')
                    ->label('Request Proof Review')
                    ->icon('heroicon-o-magnifying-glass')
                    ->color('danger')
                    ->visible(fn (SalesRecord $record): bool => $record->is_credit
                        && $record->status === 'approved'
                        && $record->isOutstanding()
                        && ! $record->hasPaymentProof()
                        && ! $record->hasPendingProofReview()
                        && $record->agent_id === auth()->id())
                    ->action(function (SalesRecord $record) {
                        try {
                            SalesRecordService::requestProofReview($record, auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Request failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()->title('Proof review requested')->success()->send();
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Request Payment Proof Review')
                    ->modalDescription('Notify accountants that you need a payment proof review for this outstanding credit sale.'),

                // ACCOUNTANT: Mark Credit Sale as Collected
                Action::make('markCollected')
                    ->label('Mark as Collected')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(fn (SalesRecord $record) => $record->is_credit
                        && $record->status === 'approved'
                        && $record->isOutstanding()
                        && $record->hasPaymentProof()
                        && (auth()->user()?->isFinanceViewer() ?? false))
                    ->form([
                        Textarea::make('credit_notes')
                            ->label('Collection Notes'),
                    ])
                    ->action(function (SalesRecord $record, array $data) {
                        try {
                            SalesRecordService::markCollected($record, $data, auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Collection failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()->title('Credit sale marked as collected')->success()->send();
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Mark Credit as Collected')
                    ->modalDescription('Confirm payment has been received. The agent\'s stock balance will be credited.'),

                // View Receipt
                Action::make('viewReceipt')
                    ->label('View Receipt')
                    ->icon('heroicon-o-photo')
                    ->color('info')
                    ->visible(fn (SalesRecord $record) => (bool) $record->receipt_path
                        && (auth()->user()->hasAnyRole(['accountant', 'general_accountant', 'auditor', 'supervisor', 'manager', 'general_manager', 'admin'])
                            || $record->agent_id === auth()->id()))
                    ->modalContent(fn (SalesRecord $record) => view('filament.sales-record-receipt', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalFooterActions(fn (SalesRecord $record): array => [
                        ...(self::canReplaceReceipt($record) ? [self::makeReplaceReceiptAction('replaceReceiptFromPreview')->cancelParentActions()] : []),
                        Action::make('closePreview')
                            ->label('Close')
                            ->color('gray')
                            ->close(),
                    ]),

                self::makeReplaceReceiptAction(),

                Action::make('viewCreditAuthorization')
                    ->label('Credit Authorization')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->visible(fn (SalesRecord $record): bool => $record->hasCreditAuthorization()
                        && self::canViewCreditAuthorization($record))
                    ->modalContent(fn (SalesRecord $record) => view('filament.credit-authorization', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalFooterActions(fn (SalesRecord $record): array => [
                        ...(self::canReplaceCreditAuthorization($record) ? [self::makeReplaceCreditAuthorizationAction('replaceCreditAuthorizationFromPreview')->cancelParentActions()] : []),
                        Action::make('closePreview')
                            ->label('Close')
                            ->color('gray')
                            ->close(),
                    ]),

                self::makeReplaceCreditAuthorizationAction(),

                Action::make('deleteSalesRecord')
                    ->label('Delete')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (): bool => auth()->user()?->hasRole('admin') ?? false)
                    ->form([
                        Textarea::make('reason')
                            ->label('Reason for deletion')
                            ->helperText('This is recorded on the reversal entries and related financial documents.')
                            ->required()
                            ->rows(3),
                    ])
                    ->modalHeading('Permanently delete this sales record')
                    ->modalDescription('Stock, agent balances, invoices, vouchers, collections and uploaded files will be reversed or removed. This cannot be undone.')
                    ->modalSubmitActionLabel('Delete Sales Record')
                    ->action(function (SalesRecord $record, array $data): void {
                        try {
                            SalesRecordDeletionService::delete($record, auth()->id(), $data['reason']);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Sales record could not be deleted')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Sales record deleted')
                            ->body('Sales record #SR-'.str_pad((string) $record->id, 6, '0', STR_PAD_LEFT).' and its effects were reversed.')
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('deleteSalesRecords')
                    ->label('Delete Sales Records')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (): bool => auth()->user()?->hasRole('admin') ?? false)
                    ->form([
                        Textarea::make('reason')
                            ->label('Reason for deletion')
                            ->helperText('The same reason is recorded for every selected sales record.')
                            ->required()
                            ->rows(3),
                    ])
                    ->requiresConfirmation()
                    ->modalHeading('Permanently delete selected sales records')
                    ->modalDescription('Every selected sale, its stock movements, financial documents and files will be reversed or removed. This cannot be undone.')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records, array $data): void {
                        $deleted = 0;
                        $failures = [];

                        foreach ($records as $record) {
                            if (! $record instanceof SalesRecord) {
                                continue;
                            }

                            try {
                                SalesRecordDeletionService::delete($record, auth()->id(), $data['reason']);
                                $deleted++;
                            } catch (ValidationException $exception) {
                                $failures[] = 'SR-'.str_pad((string) $record->id, 6, '0', STR_PAD_LEFT).': '
                                    .collect($exception->errors())->flatten()->implode(' ');
                            }
                        }

                        if ($deleted > 0) {
                            Notification::make()
                                ->success()
                                ->title("{$deleted} sales record(s) deleted")
                                ->send();
                        }

                        if ($failures !== []) {
                            Notification::make()
                                ->danger()
                                ->title('Some sales records were not deleted')
                                ->body(implode(PHP_EOL, $failures))
                                ->send();
                        }
                    }),
            ]);
    }

    protected static function canAttachPaymentProof(SalesRecord $record): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['admin', 'supervisor', 'accountant', 'general_accountant', 'auditor', 'sales'])) {
            return true;
        }

        return $record->agent_id === $user->id;
    }

    private static function canReplacePaymentProof(SalesRecord $record): bool
    {
        return $record->is_credit
            && $record->status === 'approved'
            && $record->isOutstanding()
            && $record->hasPaymentProof()
            && self::canAttachPaymentProof($record);
    }

    private static function makeReplacePaymentProofAction(string $name = 'replacePaymentProof'): Action
    {
        return Action::make($name)
            ->label('Replace Proof')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(fn (SalesRecord $record): bool => self::canReplacePaymentProof($record))
            ->form([
                FileUpload::make('payment_proof_path')
                    ->label('Payment Proof')
                    ->image()
                    ->maxSize(2048)
                    ->disk('s3')
                    ->directory('receipts/payment-proofs')
                    ->visibility('private')
                    ->imageEditor()
                    ->required(),
            ])
            ->action(function (SalesRecord $record, array $data) {
                try {
                    SalesRecordService::replacePaymentProof($record, $data, auth()->id());
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title('Replacement failed')
                        ->body($e->getMessage())
                        ->send();

                    return;
                }

                Notification::make()->title('Payment proof replaced')->success()->send();
            })
            ->modalHeading('Replace Payment Proof')
            ->modalDescription('Upload a corrected proof. The previous file will be removed.');
    }

    private static function canReplaceReceipt(SalesRecord $record): bool
    {
        return SalesRecordService::actorCanReplaceReceipt($record);
    }

    private static function makeReplaceReceiptAction(string $name = 'replaceReceipt'): Action
    {
        return Action::make($name)
            ->label(fn (SalesRecord $record): string => $record->status === 'rejected'
                ? 'Re-upload Receipt'
                : 'Replace Receipt')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(fn (SalesRecord $record): bool => self::canReplaceReceipt($record))
            ->form([
                FileUpload::make('receipt_path')
                    ->label('Payment Receipt / Slip')
                    ->image()
                    ->maxSize(2048)
                    ->disk('s3')
                    ->directory('receipts/sales-records')
                    ->visibility('private')
                    ->imageEditor()
                    ->storeFileNamesIn('receipt_original_name')
                    ->required(),
            ])
            ->action(function (SalesRecord $record, array $data) {
                try {
                    SalesRecordService::replaceReceipt($record, $data, auth()->id());
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title('Replacement failed')
                        ->body(collect($e->errors())->flatten()->implode(' ') ?: $e->getMessage())
                        ->send();

                    return;
                }

                Notification::make()
                    ->title($record->fresh()->status === 'pending' ? 'Receipt resubmitted' : 'Receipt replaced')
                    ->success()
                    ->send();
            })
            ->modalHeading('Replace Receipt')
            ->modalDescription('Upload a corrected receipt. The previous file will be removed. Rejected sales return to the pending queue for review.');
    }

    private static function canViewCreditAuthorization(SalesRecord $record): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['supervisor', 'manager', 'accountant', 'general_accountant', 'auditor', 'admin'])) {
            return true;
        }

        return $record->agent_id === $user->id;
    }

    private static function canReplaceCreditAuthorization(SalesRecord $record): bool
    {
        return SalesRecordService::actorCanReplaceCreditAuthorization($record);
    }

    private static function makeReplaceCreditAuthorizationAction(string $name = 'replaceCreditAuthorization'): Action
    {
        return Action::make($name)
            ->label(fn (SalesRecord $record): string => $record->status === 'rejected'
                ? 'Re-upload Credit Authorization'
                : 'Replace Credit Authorization')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(fn (SalesRecord $record): bool => self::canReplaceCreditAuthorization($record))
            ->form([
                FileUpload::make('credit_authorization_path')
                    ->label('Credit Authorization Document')
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(5120)
                    ->disk('s3')
                    ->directory('receipts/credit-authorizations')
                    ->visibility('private')
                    ->storeFileNamesIn('credit_authorization_original_name')
                    ->required(),
            ])
            ->action(function (SalesRecord $record, array $data) {
                try {
                    SalesRecordService::replaceCreditAuthorization($record, $data, auth()->id());
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title('Replacement failed')
                        ->body(collect($e->errors())->flatten()->implode(' ') ?: $e->getMessage())
                        ->send();

                    return;
                }

                Notification::make()
                    ->title($record->fresh()->status === 'pending' ? 'Credit authorization resubmitted' : 'Credit authorization document replaced')
                    ->success()
                    ->send();
            })
            ->modalHeading('Replace Credit Authorization')
            ->modalDescription('Upload a corrected document. The previous file will be removed. Rejected sales return to the pending queue for review.');
    }
}
