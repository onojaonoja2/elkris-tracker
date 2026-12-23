<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Models\Customer;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;

class UpcomingFollowUps extends TableWidget
{
    public bool $personalOnly = false;

    public static function canView(): bool
    {
        return auth()->check() && ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'open_market', 'retail_market', 'supervisor']);
    }

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    protected static ?string $heading = 'Upcoming Follow Ups 7 Days';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $user = auth()->user();
        $isLead = $user->hasRole(UserRole::Lead->value);
        $today = now()->startOfDay();
        $nextWeek = now()->addDays(7)->endOfDay();
        $day3Window = [$today->copy()->subDays(3), $nextWeek->copy()->subDays(3)];
        $day7Window = [$today->copy()->subDays(7), $nextWeek->copy()->subDays(7)];

        return $table
            ->query(
                fn (): Builder => Customer::query()
                    ->where('rep_acceptance_status', 'accepted')
                    ->where(function ($q) use ($today, $nextWeek, $day3Window, $day7Window) {
                        $q->whereBetween('follow_up_date', [$today, $nextWeek])
                            ->orWhereExists(function ($sub) use ($day3Window) {
                                $sub->select(DB::raw(1))
                                    ->from('customer_rep')
                                    ->whereColumn('customer_rep.customer_id', 'customers.id')
                                    ->whereColumn('customer_rep.user_id', 'customers.rep_id')
                                    ->whereBetween('customer_rep.created_at', $day3Window);
                            })
                            ->orWhereExists(function ($sub) use ($day7Window) {
                                $sub->select(DB::raw(1))
                                    ->from('customer_rep')
                                    ->whereColumn('customer_rep.customer_id', 'customers.id')
                                    ->whereColumn('customer_rep.user_id', 'customers.rep_id')
                                    ->whereBetween('customer_rep.created_at', $day7Window);
                            });
                    })
                    ->visibleTo($user)
                    ->when(
                        $isLead && $this->personalOnly,
                        fn (Builder $query): Builder => $query->ownedByLead($user->id)
                    )
                    ->orderBy('follow_up_date', 'asc')
                    ->limit(20)
            )
            ->heading(fn (): string => $this->personalOnly && $isLead
                ? 'My Personal Follow Ups 7 Days'
                : (static::$heading ?? 'Upcoming Follow Ups 7 Days'))
            ->columns([
                TextColumn::make('customer_name')->searchable()->toggleable(),
                TextColumn::make('call_date')->date()->sortable()->toggleable(),
                TextColumn::make('follow_up_date')
                    ->date()
                    ->label('Manual Follow-up')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('phone_number')->toggleable(),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                Action::make('togglePersonalFollowUps')
                    ->label(fn (): string => $this->personalOnly ? 'Team Follow Ups' : 'Personal Follow Ups')
                    ->icon(fn (): string => $this->personalOnly ? 'heroicon-o-users' : 'heroicon-o-user')
                    ->color(fn (): string => $this->personalOnly ? 'gray' : 'primary')
                    ->button()
                    ->visible(fn (): bool => auth()->user()?->hasRole(UserRole::Lead->value) ?? false)
                    ->action(function (): void {
                        $this->personalOnly = ! $this->personalOnly;
                    }),
                Action::make('view_all')
                    ->label('View All Follow-ups')
                    ->url(fn (): string => route('filament.admin.resources.customers.index'))
                    ->button(),
            ])
            ->recordActions([
                //
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    //
                ]),
            ]);
    }
}
