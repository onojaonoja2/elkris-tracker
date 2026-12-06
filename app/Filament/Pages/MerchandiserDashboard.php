<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasDashboardDateFilter;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\SalesRecords\SalesRecordResource;
use App\Filament\Widgets\AgentCreditSalesWidget;
use App\Filament\Widgets\CsrSalesRecordsWidget;
use App\Filament\Widgets\CsrStocksWidget;
use App\Filament\Widgets\MerchandiserCustomersWidget;
use App\Filament\Widgets\MerchandiserDistributorInventoryWidget;
use App\Filament\Widgets\MerchandiserStatsWidget;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Rules\ProductGrammageVisibleToAgents;
use App\Support\ProductTypeOptions;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Utilities\Get;

class MerchandiserDashboard extends BaseDashboard
{
    use HasDashboardDateFilter;

    protected static string $routePath = '/merchandiser-dashboard';

    protected static ?string $slug = 'merchandiser-dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = -1;

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check() && auth()->user()->hasRole('merchandiser');
    }

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasRole('merchandiser');
    }

    public function getHeaderWidgets(): array
    {
        return [
            MerchandiserStatsWidget::class,
            CsrStocksWidget::class,
        ];
    }

    public function getWidgets(): array
    {
        return [
            MerchandiserDistributorInventoryWidget::class,
            CsrSalesRecordsWidget::class,
            AgentCreditSalesWidget::class,
            MerchandiserCustomersWidget::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newSale')
                ->label('New Sale')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->url(SalesRecordResource::getUrl('create')),
            Action::make('newCustomer')
                ->label('New Customer')
                ->icon('heroicon-o-user-plus')
                ->color('success')
                ->url(CustomerResource::getUrl('create')),
            $this->getRequestStockAction(),
            $this->getDateFilterAction(),
            $this->getClearDateFilterAction(),
        ];
    }

    private function getRequestStockAction(): Action
    {
        return Action::make('requestStock')
            ->label('Request Stock')
            ->icon('heroicon-o-shopping-cart')
            ->color('warning')
            ->visible(fn (): bool => Warehouse::miniForAgent(auth()->user()) !== null)
            ->form([
                Repeater::make('items')
                    ->label('Stock Items')
                    ->schema([
                        Select::make('product_type_id')
                            ->label('Product')
                            ->options(fn () => ProductTypeOptions::forAgents())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($set) => $set('grammage', null)),
                        Select::make('grammage')
                            ->label('Weight (g)')
                            ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_type_id')))
                            ->rules([fn (Get $get): ProductGrammageVisibleToAgents => new ProductGrammageVisibleToAgents($get('product_type_id'))])
                            ->required(),
                        TextInput::make('quantity')
                            ->label('Quantity')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required(),
                    ])
                    ->addActionLabel('Add Item')
                    ->defaultItems(1)
                    ->minItems(1)
                    ->required(),
                Textarea::make('notes')
                    ->label('Request Notes'),
            ])
            ->action(function (array $data): void {
                $warehouse = Warehouse::miniForAgent(auth()->user());

                if (! $warehouse) {
                    Notification::make()
                        ->danger()
                        ->title('No mini warehouse available')
                        ->send();

                    return;
                }

                $transfer = StockTransfer::create([
                    'from_warehouse_id' => $warehouse->id,
                    'to_agent_id' => auth()->id(),
                    'requested_by' => auth()->id(),
                    'status' => 'requested',
                    'notes' => $data['notes'] ?? null,
                ]);

                foreach ($data['items'] as $item) {
                    $transfer->items()->create([
                        'product_type_id' => $item['product_type_id'],
                        'grammage' => $item['grammage'],
                        'quantity' => $item['quantity'],
                    ]);
                }

                Notification::make()
                    ->title('Stock request submitted')
                    ->body('Your request has been sent to the mini warehouse manager.')
                    ->success()
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Request Stock')
            ->modalButton('Submit Request');
    }
}
