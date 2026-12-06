<?php

namespace App\Filament\Resources\DeliveryRuns\RelationManagers;

use App\Enums\DeliveryStopStatus;
use App\Models\DeliveryStop;
use App\Models\Order;
use App\Models\StockTransfer;
use App\Services\DeliveryRunService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class StopsRelationManager extends RelationManager
{
    protected static string $relationship = 'stops';

    protected static ?string $title = 'Delivery Stops';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->isLogisticsManager() ?? false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('sequence')
            ->query(fn () => $this->getOwnerRecord()->stops()->with(['deliverable', 'proofOfDelivery']))
            ->columns([
                TextColumn::make('sequence')
                    ->label('#')
                    ->sortable(),

                TextColumn::make('deliverable_label')
                    ->label('Delivery')
                    ->state(fn (DeliveryStop $record): string => self::deliverableLabel($record))
                    ->wrap(),

                TextColumn::make('status')
                    ->badge()
                    ->color(fn (DeliveryStopStatus $state): string => $state->color()),

                TextColumn::make('recipient_name')
                    ->label('Received By')
                    ->placeholder('N/A'),

                TextColumn::make('delivered_at')
                    ->label('Delivered At')
                    ->dateTime()
                    ->placeholder('Pending'),

                IconColumn::make('proof_of_delivery')
                    ->label('POD')
                    ->boolean()
                    ->state(fn (DeliveryStop $record): bool => $record->proofOfDelivery()->exists()),

                TextColumn::make('notes')
                    ->limit(40)
                    ->placeholder('N/A')
                    ->toggleable(),
            ])
            ->defaultSort('sequence')
            ->headerActions([
                Action::make('addOrderStop')
                    ->label('Add Order Stop')
                    ->icon('heroicon-o-shopping-cart')
                    ->color('primary')
                    ->visible(fn (): bool => $this->getOwnerRecord()->isPlanned())
                    ->form([
                        Select::make('order_id')
                            ->label('Order')
                            ->options(fn (): array => DeliveryRunService::eligibleOrders())
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        try {
                            DeliveryRunService::addOrderStop($this->getOwnerRecord(), (int) $data['order_id']);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Could not add order')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Order stop added')->send();
                    }),

                Action::make('addTransferStop')
                    ->label('Add Transfer Stop')
                    ->icon('heroicon-o-arrows-right-left')
                    ->color('warning')
                    ->visible(fn (): bool => $this->getOwnerRecord()->isPlanned())
                    ->form([
                        Select::make('stock_transfer_id')
                            ->label('Stock Transfer')
                            ->options(fn (): array => DeliveryRunService::eligibleStockTransfers())
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        try {
                            DeliveryRunService::addStockTransferStop($this->getOwnerRecord(), (int) $data['stock_transfer_id']);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Could not add stock transfer')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Stock transfer stop added')->send();
                    }),
            ])
            ->recordActions([
                Action::make('capturePod')
                    ->label('Complete Delivery')
                    ->icon('heroicon-o-camera')
                    ->color('success')
                    ->visible(fn (DeliveryStop $record): bool => $record->isPending()
                        && $record->deliveryRun->isDispatched())
                    ->form([
                        FileUpload::make('file_path')
                            ->label('Proof of Delivery')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])
                            ->maxSize(5120)
                            ->disk('s3')
                            ->directory('delivery-proofs')
                            ->visibility('private')
                            ->storeFileNamesIn('original_name')
                            ->required(),
                        TextInput::make('received_by_name')
                            ->label('Received By')
                            ->maxLength(150)
                            ->required(),
                        Textarea::make('notes')
                            ->rows(2),
                    ])
                    ->action(function (DeliveryStop $record, array $data): void {
                        DeliveryRunService::markStopDelivered($record, $data, auth()->id());

                        Notification::make()->success()->title('Delivery completed')->send();
                    }),

                Action::make('markFailed')
                    ->label('Mark Failed')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (DeliveryStop $record): bool => $record->isPending()
                        && $record->deliveryRun->isDispatched())
                    ->form([
                        Textarea::make('reason')
                            ->label('Failure Reason')
                            ->required(),
                    ])
                    ->action(function (DeliveryStop $record, array $data): void {
                        DeliveryRunService::markStopFailed($record, $data['reason']);

                        Notification::make()->warning()->title('Delivery marked as failed')->send();
                    }),

                Action::make('markReturned')
                    ->label('Mark Returned')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('info')
                    ->visible(fn (DeliveryStop $record): bool => $record->isPending()
                        && $record->deliveryRun->isDispatched())
                    ->form([
                        Textarea::make('reason')
                            ->label('Return Reason')
                            ->required(),
                    ])
                    ->action(function (DeliveryStop $record, array $data): void {
                        DeliveryRunService::markStopReturned($record, $data['reason']);

                        Notification::make()->info()->title('Delivery marked as returned')->send();
                    }),

                Action::make('downloadPod')
                    ->label('POD')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('info')
                    ->visible(fn (DeliveryStop $record): bool => $record->proofOfDelivery()->exists())
                    ->action(function (DeliveryStop $record) {
                        $proof = $record->proofOfDelivery;

                        return Storage::disk('s3')->download(
                            $proof->file_path,
                            $proof->original_name ?: 'proof-of-delivery',
                        );
                    }),

                DeleteAction::make()
                    ->visible(fn (DeliveryStop $record): bool => $record->deliveryRun->isPlanned()),
            ])
            ->paginated(false)
            ->emptyStateHeading('No delivery stops')
            ->emptyStateDescription('Add orders or stock transfers to this run.');
    }

    private static function deliverableLabel(DeliveryStop $stop): string
    {
        $deliverable = $stop->deliverable;

        if ($deliverable instanceof Order) {
            return "Order #{$deliverable->id} - ".($deliverable->customer?->customer_name ?? 'Customer');
        }

        if ($deliverable instanceof StockTransfer) {
            $destination = $deliverable->toWarehouse?->name
                ?? $deliverable->toAgent?->name
                ?? 'Destination';

            return "Transfer #{$deliverable->id} - ".($deliverable->fromWarehouse?->name ?? 'Warehouse')." to {$destination}";
        }

        return 'Unknown delivery';
    }
}
