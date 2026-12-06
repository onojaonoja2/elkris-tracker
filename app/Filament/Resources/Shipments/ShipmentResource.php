<?php

namespace App\Filament\Resources\Shipments;

use App\Enums\ShipmentStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\Shipments\Pages\CreateShipment;
use App\Filament\Resources\Shipments\Pages\EditShipment;
use App\Filament\Resources\Shipments\Pages\ListShipments;
use App\Filament\Resources\Shipments\Pages\ViewShipment;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Services\ShipmentService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ShipmentResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = Shipment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $navigationLabel = 'Import Shipments';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 114;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'procurement_officer',
        'warehouse_manager',
        'supervisor',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('purchase_order_id')
                ->label('Purchase Order')
                ->options(fn (): array => PurchaseOrder::query()->with('supplier')->orderByDesc('order_date')->get()->mapWithKeys(fn (PurchaseOrder $order): array => [
                    $order->id => "{$order->number} · {$order->supplier?->name}",
                ])->all())
                ->searchable(),
            Select::make('supplier_id')
                ->label('Supplier')
                ->options(fn (): array => Supplier::query()->orderBy('name')->pluck('name', 'id')->all())
                ->searchable(),
            Select::make('status')
                ->options(ShipmentStatus::class)
                ->default(ShipmentStatus::Planned->value)
                ->required(),
            DatePicker::make('shipment_date')->native(false)->displayFormat('d/m/Y')->required(),
            DatePicker::make('etd')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('eta')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('arrival_date')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('clearance_date')->native(false)->displayFormat('d/m/Y'),
            TextInput::make('bl_number')->label('BL Number')->maxLength(100),
            TextInput::make('container_number')->maxLength(100),
            TextInput::make('vessel_name')->maxLength(255),
            TextInput::make('port_of_loading')->maxLength(255),
            TextInput::make('port_of_discharge')->maxLength(255),
            TextInput::make('freight_cost')->numeric()->prefix('₦')->minValue(0)->default(0),
            TextInput::make('clearing_cost')->numeric()->prefix('₦')->minValue(0)->default(0),
            TextInput::make('other_cost')->numeric()->prefix('₦')->minValue(0)->default(0),
            Select::make('currency')->options(['NGN' => 'NGN', 'USD' => 'USD', 'EUR' => 'EUR'])->default('NGN'),
            Textarea::make('notes')->rows(2)->columnSpanFull(),
        ])->columns(3);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Shipment')
                ->schema([
                    TextEntry::make('number'),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('purchaseOrder.number')->label('Purchase Order')->placeholder('—'),
                    TextEntry::make('supplier.name')->label('Supplier')->placeholder('—'),
                    TextEntry::make('shipment_date')->date('d/m/Y'),
                    TextEntry::make('etd')->date('d/m/Y')->placeholder('—'),
                    TextEntry::make('eta')->date('d/m/Y')->placeholder('—'),
                    TextEntry::make('arrival_date')->date('d/m/Y')->placeholder('—'),
                    TextEntry::make('clearance_date')->date('d/m/Y')->placeholder('—'),
                    TextEntry::make('bl_number')->label('BL Number')->placeholder('—'),
                    TextEntry::make('container_number')->placeholder('—'),
                    TextEntry::make('vessel_name')->placeholder('—'),
                    TextEntry::make('port_of_loading')->placeholder('—'),
                    TextEntry::make('port_of_discharge')->placeholder('—'),
                    TextEntry::make('freight_cost')->money('NGN'),
                    TextEntry::make('clearing_cost')->money('NGN'),
                    TextEntry::make('other_cost')->money('NGN'),
                    TextEntry::make('notes')->columnSpanFull()->placeholder('—'),
                ])
                ->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->searchable()->sortable(),
                TextColumn::make('supplier.name')->label('Supplier')->placeholder('—')->searchable(),
                TextColumn::make('purchaseOrder.number')->label('PO')->placeholder('—')->toggleable(),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('etd')->date('d/m/Y')->placeholder('—')->sortable(),
                TextColumn::make('eta')->date('d/m/Y')->placeholder('—')->sortable(),
                TextColumn::make('arrival_date')->date('d/m/Y')->placeholder('—')->toggleable(),
                TextColumn::make('bl_number')->label('BL')->placeholder('—')->toggleable(),
            ])
            ->defaultSort('shipment_date', 'desc')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('statusUpdate')
                    ->label('Update Status')
                    ->icon('heroicon-o-arrow-path')
                    ->color('info')
                    ->visible(fn (Shipment $record): bool => ! in_array($record->status, [ShipmentStatus::Received, ShipmentStatus::Cancelled], true))
                    ->form([
                        Select::make('status')
                            ->options(ShipmentStatus::class)
                            ->required(),
                    ])
                    ->action(function (Shipment $record, array $data): void {
                        try {
                            $status = $data['status'] instanceof ShipmentStatus
                                ? $data['status']
                                : ShipmentStatus::from($data['status']);

                            ShipmentService::transition($record, $status, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Status update failed')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                            return;
                        }

                        Notification::make()->success()->title('Shipment status updated')->send();
                    }),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isProcurementViewer() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isProcurementCreator() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->isProcurementCreator() ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShipments::route('/'),
            'create' => CreateShipment::route('/create'),
            'edit' => EditShipment::route('/{record}/edit'),
            'view' => ViewShipment::route('/{record}'),
        ];
    }
}
