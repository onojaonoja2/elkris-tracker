<?php

namespace App\Filament\Resources\LandedCosts;

use App\Enums\LandedCostAllocationMethod;
use App\Enums\LandedCostStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\LandedCosts\Pages\CreateLandedCost;
use App\Filament\Resources\LandedCosts\Pages\ListLandedCosts;
use App\Filament\Resources\LandedCosts\Pages\ViewLandedCost;
use App\Models\LandedCost;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Services\LandedCostService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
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

class LandedCostResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = LandedCost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static ?string $navigationLabel = 'Landed Costs';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 115;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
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
                ->searchable()
                ->live(),
            Select::make('shipment_id')
                ->label('Shipment')
                ->options(fn (): array => Shipment::query()->orderByDesc('shipment_date')->pluck('number', 'id')->all())
                ->searchable(),
            Select::make('supplier_id')
                ->label('Supplier')
                ->options(fn (): array => Supplier::query()->orderBy('name')->pluck('name', 'id')->all())
                ->searchable(),
            DatePicker::make('cost_date')->default(now())->native(false)->displayFormat('d/m/Y')->required(),
            Select::make('cost_type')
                ->options([
                    'freight' => 'Freight',
                    'clearing' => 'Clearing',
                    'duty' => 'Import Duty',
                    'insurance' => 'Insurance',
                    'transport' => 'Local Transport',
                    'other' => 'Other',
                ])
                ->default('freight')
                ->required(),
            TextInput::make('amount')->numeric()->prefix('₦')->minValue(0.01)->required(),
            Select::make('allocation_method')
                ->options(LandedCostAllocationMethod::class)
                ->default(LandedCostAllocationMethod::Value->value)
                ->required(),
            TextInput::make('description')->required()->maxLength(255)->columnSpanFull(),
            Textarea::make('notes')->rows(2)->columnSpanFull(),
        ])->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Landed Cost')
                ->schema([
                    TextEntry::make('number'),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('purchaseOrder.number')->label('Purchase Order')->placeholder('—'),
                    TextEntry::make('shipment.number')->label('Shipment')->placeholder('—'),
                    TextEntry::make('supplier.name')->label('Supplier')->placeholder('—'),
                    TextEntry::make('cost_date')->date('d/m/Y'),
                    TextEntry::make('cost_type')->label('Cost Type'),
                    TextEntry::make('amount')->money('NGN'),
                    TextEntry::make('allocation_method')->label('Allocation Method')->badge(),
                    TextEntry::make('journalEntry.reference')->label('Journal Entry')->placeholder('—'),
                    TextEntry::make('description')->columnSpanFull(),
                ])
                ->columns(3),
            RepeatableEntry::make('allocations')
                ->schema([
                    TextEntry::make('purchaseOrderItem.description')->label('PO Item')->placeholder('—'),
                    TextEntry::make('goodsReceiptItem.description')->label('GRN Item')->placeholder('—'),
                    TextEntry::make('basis_amount')->label('Basis')->money('NGN'),
                    TextEntry::make('allocated_amount')->label('Allocated')->money('NGN'),
                ])
                ->columns(4)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->searchable()->sortable(),
                TextColumn::make('purchaseOrder.number')->label('PO')->placeholder('—')->searchable(),
                TextColumn::make('shipment.number')->label('Shipment')->placeholder('—')->toggleable(),
                TextColumn::make('cost_date')->date('d/m/Y')->sortable(),
                TextColumn::make('cost_type')->label('Type')->badge(),
                TextColumn::make('amount')->money('NGN')->sortable(),
                TextColumn::make('allocation_method')->label('Basis')->badge(),
                TextColumn::make('status')->badge()->sortable(),
            ])
            ->defaultSort('cost_date', 'desc')
            ->recordActions([
                ViewAction::make(),
                Action::make('post')
                    ->label('Post')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (LandedCost $record): bool => $record->status === LandedCostStatus::Draft)
                    ->requiresConfirmation()
                    ->modalDescription('Posting capitalises this cost into inventory and creates the payable.')
                    ->action(function (LandedCost $record): void {
                        try {
                            LandedCostService::post($record, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Landed cost could not be posted')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                            return;
                        }

                        Notification::make()->success()->title('Landed cost posted')->send();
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
        return $record->isDraft() && (auth()->user()?->isProcurementCreator() ?? false);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLandedCosts::route('/'),
            'create' => CreateLandedCost::route('/create'),
            'view' => ViewLandedCost::route('/{record}'),
        ];
    }
}
