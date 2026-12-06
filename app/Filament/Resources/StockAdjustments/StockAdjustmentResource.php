<?php

namespace App\Filament\Resources\StockAdjustments;

use App\Enums\StockAdjustmentType;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\StockAdjustments\Pages\CreateStockAdjustment;
use App\Filament\Resources\StockAdjustments\Pages\ListStockAdjustments;
use App\Filament\Resources\StockAdjustments\Pages\ViewStockAdjustment;
use App\Models\ProductType;
use App\Models\StockAdjustment;
use App\Models\Warehouse;
use App\Services\StockAdjustmentService;
use BackedEnum;
use Filament\Actions\Action;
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

class StockAdjustmentResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = StockAdjustment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $navigationLabel = 'Stock Adjustments';

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?int $navigationSort = 121;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'warehouse_manager',
        'supervisor',
        'accountant',
        'general_accountant',
        'auditor',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('reference')
                ->helperText('Leave blank to generate automatically.')
                ->maxLength(50)
                ->unique(ignoreRecord: true),
            DatePicker::make('adjustment_date')
                ->default(now())
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required(),
            Select::make('warehouse_id')
                ->label('Warehouse')
                ->options(fn (): array => Warehouse::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->required(),
            Select::make('type')
                ->options(StockAdjustmentType::class)
                ->default(StockAdjustmentType::Decrease->value)
                ->required(),
            Textarea::make('reason')
                ->required()
                ->rows(2)
                ->columnSpanFull(),
            Textarea::make('notes')
                ->rows(2)
                ->columnSpanFull(),
            Repeater::make('items')
                ->label('Adjustment Lines')
                ->schema([
                    Select::make('product_type_id')
                        ->label('Product')
                        ->options(fn (): array => ProductType::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->required(),
                    TextInput::make('grammage')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->required(),
                    TextInput::make('quantity')
                        ->numeric()
                        ->default(1)
                        ->minValue(0.0001)
                        ->required(),
                    TextInput::make('unit_cost')
                        ->label('Unit Cost')
                        ->numeric()
                        ->prefix('₦')
                        ->default(0)
                        ->minValue(0),
                    TextInput::make('batch_number')
                        ->label('Batch Number')
                        ->maxLength(100),
                    DatePicker::make('expiry_date')
                        ->native(false)
                        ->displayFormat('d/m/Y'),
                    Textarea::make('notes')
                        ->rows(1),
                ])
                ->columns(4)
                ->defaultItems(1)
                ->minItems(1)
                ->required()
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Stock Adjustment')
                ->schema([
                    TextEntry::make('reference'),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('type')->badge(),
                    TextEntry::make('warehouse.name')->label('Warehouse'),
                    TextEntry::make('adjustment_date')->date('d/m/Y'),
                    TextEntry::make('requester.name')->label('Requested By')->placeholder('—'),
                    TextEntry::make('approver.name')->label('Approved By')->placeholder('—'),
                    TextEntry::make('reason')->columnSpanFull(),
                    TextEntry::make('journalEntry.reference')->label('Journal Entry')->placeholder('—'),
                ])
                ->columns(3),
            RepeatableEntry::make('items')
                ->schema([
                    TextEntry::make('productType.name')->label('Product'),
                    TextEntry::make('grammage')->suffix('g'),
                    TextEntry::make('quantity')->numeric(decimalPlaces: 4),
                    TextEntry::make('unit_cost')->money('NGN'),
                    TextEntry::make('batch_number')->placeholder('—'),
                    TextEntry::make('expiry_date')->date('d/m/Y')->placeholder('—'),
                ])
                ->columns(6)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')->searchable()->sortable(),
                TextColumn::make('adjustment_date')->date('d/m/Y')->sortable(),
                TextColumn::make('warehouse.name')->label('Warehouse')->searchable(),
                TextColumn::make('type')->badge()->sortable(),
                TextColumn::make('items_count')->counts('items')->label('Lines'),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('requester.name')->label('Requested By')->placeholder('—')->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                ViewAction::make(),
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (StockAdjustment $record): bool => $record->isPending()
                        && (auth()->user()?->canApproveStockAdjustment() ?? false)
                        && ((auth()->user()?->isSeniorFinanceApprover() ?? false)
                            || (float) config('finance.stock_adjustment_approval_threshold', 0) <= 0
                            || $record->totalCost() <= (float) config('finance.stock_adjustment_approval_threshold', 0)))
                    ->requiresConfirmation()
                    ->modalDescription('Approving applies the stock movement, valued batches and ledger posting.')
                    ->action(function (StockAdjustment $record): void {
                        try {
                            StockAdjustmentService::approve($record, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Adjustment could not be approved')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                            return;
                        }

                        Notification::make()->success()->title('Stock adjustment approved')->send();
                    }),
                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (StockAdjustment $record): bool => $record->isPending()
                        && (auth()->user()?->canApproveStockAdjustment() ?? false))
                    ->form([Textarea::make('reason')->required()])
                    ->action(function (StockAdjustment $record, array $data): void {
                        try {
                            StockAdjustmentService::reject($record, auth()->user(), $data['reason']);
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Adjustment could not be rejected')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                            return;
                        }

                        Notification::make()->success()->title('Stock adjustment rejected')->send();
                    }),
            ]);
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user && ($user->canRequestStockAdjustment() || $user->canApproveStockAdjustment());
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->canRequestStockAdjustment() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockAdjustments::route('/'),
            'create' => CreateStockAdjustment::route('/create'),
            'view' => ViewStockAdjustment::route('/{record}'),
        ];
    }
}
