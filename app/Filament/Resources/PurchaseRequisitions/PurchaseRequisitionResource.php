<?php

namespace App\Filament\Resources\PurchaseRequisitions;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\PurchaseRequisitions\Pages\CreatePurchaseRequisition;
use App\Filament\Resources\PurchaseRequisitions\Pages\EditPurchaseRequisition;
use App\Filament\Resources\PurchaseRequisitions\Pages\ListPurchaseRequisitions;
use App\Filament\Resources\PurchaseRequisitions\Pages\ViewPurchaseRequisition;
use App\Models\ProductType;
use App\Models\PurchaseRequisition;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseRequisitionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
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

class PurchaseRequisitionResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = PurchaseRequisition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Purchase Requisitions';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 111;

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
            DatePicker::make('request_date')
                ->default(now())
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required(),
            DatePicker::make('required_date')
                ->native(false)
                ->displayFormat('d/m/Y'),
            TextInput::make('department')
                ->maxLength(255),
            Select::make('currency')
                ->options(['NGN' => 'NGN'])
                ->default('NGN'),
            Textarea::make('notes')
                ->rows(2)
                ->columnSpanFull(),
            Repeater::make('items')
                ->label('Requested Items')
                ->schema([
                    Select::make('product_type_id')
                        ->label('Product')
                        ->options(fn (): array => ProductType::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable(),
                    TextInput::make('description')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('grammage')
                        ->numeric()
                        ->integer()
                        ->minValue(0),
                    TextInput::make('quantity')
                        ->numeric()
                        ->default(1)
                        ->minValue(0.01)
                        ->required(),
                    TextInput::make('estimated_unit_price')
                        ->label('Estimated Unit Price')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0)
                        ->required(),
                    Textarea::make('notes')
                        ->rows(1),
                ])
                ->columns(3)
                ->defaultItems(1)
                ->minItems(1)
                ->required()
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Purchase Requisition')
                ->schema([
                    TextEntry::make('number'),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('request_date')->date('d/m/Y'),
                    TextEntry::make('required_date')->date('d/m/Y')->placeholder('—'),
                    TextEntry::make('department')->placeholder('—'),
                    TextEntry::make('requester.name')->label('Requested By')->placeholder('—'),
                    TextEntry::make('total_estimated')->money('NGN'),
                    TextEntry::make('notes')->columnSpanFull()->placeholder('—'),
                ])
                ->columns(3),
            RepeatableEntry::make('items')
                ->schema([
                    TextEntry::make('description'),
                    TextEntry::make('grammage')->placeholder('—'),
                    TextEntry::make('quantity'),
                    TextEntry::make('estimated_unit_price')->money('NGN'),
                    TextEntry::make('line_total')->money('NGN'),
                ])
                ->columns(5)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->searchable()->sortable(),
                TextColumn::make('request_date')->date('d/m/Y')->sortable(),
                TextColumn::make('department')->placeholder('—')->toggleable(),
                TextColumn::make('requester.name')->label('Requested By')->placeholder('—'),
                TextColumn::make('total_estimated')->money('NGN')->sortable(),
                TextColumn::make('status')->badge()->sortable(),
            ])
            ->defaultSort('request_date', 'desc')
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->visible(fn (PurchaseRequisition $record): bool => $record->isDraft()),
                Action::make('submit')
                    ->label('Submit')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('info')
                    ->visible(fn (PurchaseRequisition $record): bool => $record->isDraft())
                    ->requiresConfirmation()
                    ->action(fn (PurchaseRequisition $record) => self::runAction(
                        fn () => PurchaseRequisitionService::submit($record, auth()->user()),
                        'Requisition submitted',
                    )),
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (PurchaseRequisition $record): bool => $record->isSubmitted()
                        && (auth()->user()?->isProcurementApprover() ?? false))
                    ->requiresConfirmation()
                    ->action(fn (PurchaseRequisition $record) => self::runAction(
                        fn () => PurchaseRequisitionService::approve($record, auth()->user()),
                        'Requisition approved',
                    )),
                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (PurchaseRequisition $record): bool => $record->isSubmitted()
                        && (auth()->user()?->isProcurementApprover() ?? false))
                    ->form([Textarea::make('reason')->label('Rejection Reason')->required()])
                    ->action(fn (PurchaseRequisition $record, array $data) => self::runAction(
                        fn () => PurchaseRequisitionService::reject($record, auth()->user(), $data['reason']),
                        'Requisition rejected',
                    )),
                Action::make('convert')
                    ->label('Create PO')
                    ->icon('heroicon-o-shopping-cart')
                    ->color('primary')
                    ->visible(fn (PurchaseRequisition $record): bool => $record->isApproved()
                        && (auth()->user()?->isProcurementCreator() ?? false))
                    ->form([
                        Select::make('supplier_id')
                            ->label('Supplier')
                            ->options(fn (): array => Supplier::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->required(),
                        Select::make('warehouse_id')
                            ->label('Destination Warehouse')
                            ->options(fn (): array => Warehouse::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable(),
                        DatePicker::make('order_date')
                            ->default(now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required(),
                    ])
                    ->action(function (PurchaseRequisition $record, array $data): void {
                        try {
                            PurchaseOrderService::createFromRequisition($record, $data, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Purchase order could not be created')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Purchase order created')->send();
                    }),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isProcurementViewer() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isProcurementViewer() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return $record->isDraft() && (auth()->user()?->isProcurementViewer() ?? false);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseRequisitions::route('/'),
            'create' => CreatePurchaseRequisition::route('/create'),
            'edit' => EditPurchaseRequisition::route('/{record}/edit'),
            'view' => ViewPurchaseRequisition::route('/{record}'),
        ];
    }

    private static function runAction(callable $callback, string $title): void
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title('Action failed')
                ->body(collect($exception->errors())->flatten()->implode(' '))
                ->send();

            return;
        }

        Notification::make()->success()->title($title)->send();
    }
}
