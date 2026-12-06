<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Customer;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\On;

class MerchandiserCustomersWidget extends TableWidget
{
    protected static ?int $sort = 4;

    protected static ?string $heading = 'My Customers';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->check() && auth()->user()->hasRole('merchandiser');
    }

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Customer::query()
                ->where('agent_id', auth()->id())
                ->with(['state', 'lga'])
                ->orderByDesc('created_at'))
            ->columns([
                TextColumn::make('customer_name')
                    ->label('Customer')
                    ->searchable(),
                TextColumn::make('phone_number')
                    ->label('Phone')
                    ->searchable(),
                TextColumn::make('city')
                    ->label('City')
                    ->placeholder('-'),
                TextColumn::make('state.name')
                    ->label('State')
                    ->placeholder('-'),
                TextColumn::make('customer_status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('created_at')
                    ->label('Added')
                    ->dateTime(),
            ])
            ->recordActions([
                Action::make('editCustomer')
                    ->label('Edit')
                    ->icon('heroicon-o-pencil')
                    ->color('gray')
                    ->url(fn (Customer $record): string => CustomerResource::getUrl('edit', ['record' => $record])),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50]);
    }
}
