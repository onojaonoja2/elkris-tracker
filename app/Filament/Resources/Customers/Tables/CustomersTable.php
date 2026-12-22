<?php

namespace App\Filament\Resources\Customers\Tables;

use App\Models\CallLog;
use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerAccountExportActions;
use App\Support\InvoicePaymentActions;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class CustomersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('lead.name')
                    ->label('Lead Name')
                    ->sortable()
                    ->searchable()
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),

                TextColumn::make('rep.name')
                    ->label('Rep Name')
                    ->sortable()
                    ->searchable()
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),

                TextColumn::make('rep.my_id')
                    ->label('Rep Internal ID')
                    ->formatStateUsing(fn ($state): string => 'rep-'.$state)
                    ->sortable()
                    ->searchable(query: function ($query, $search) {
                        $search = preg_replace('/^rep-/', '', $search);

                        return $query->whereHas('rep', function ($q) use ($search) {
                            $q->where('my_id', 'like', "%{$search}%");
                        });
                    })
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),

                TextColumn::make('agent.name')
                    ->label('Agent Name')
                    ->sortable()
                    ->searchable()
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),

                TextColumn::make('customer_name')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('phone_number')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('address')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('age')
                    ->numeric()
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),
                TextColumn::make('gender')
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),
                TextColumn::make('city')
                    ->sortable()
                    ->searchable()
                    ->toggleable()
                    ->visible(fn () => auth()->user()->hasAnyRole(['admin', 'manager', 'supervisor', 'lead', 'rep'])),
                TextColumn::make('state')
                    ->sortable()
                    ->searchable()
                    ->toggleable()
                    ->visible(fn () => auth()->user()->hasAnyRole(['admin', 'manager', 'supervisor', 'lead', 'rep'])),
                TextColumn::make('region')
                    ->sortable()
                    ->searchable()
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),
                TextColumn::make('rep_acceptance_status')
                    ->label('Assignment Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state, Customer $record): string => $record->isCsrOwned()
                        ? 'No routing'
                        : ($state ? ucfirst($state) : 'Unassigned'))
                    ->color(fn (?string $state, Customer $record): string => $record->isCsrOwned()
                        ? 'info'
                        : match ($state) {
                            'pending' => 'warning',
                            'accepted' => 'success',
                            'rejected' => 'danger',
                            default => 'gray',
                        })
                    ->sortable()
                    ->searchable()
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),

                TextColumn::make('priority')
                    ->badge()
                    ->label('Priority')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('customer_status')
                    ->searchable()
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),
                TextColumn::make('diabetic_awareness')
                    ->searchable()
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),
                TextColumn::make('call_date')
                    ->date()
                    ->sortable()
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),
                TextColumn::make('preffered_call_time')
                    ->searchable()
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),
                TextColumn::make('follow_up_date')
                    ->searchable()
                    ->toggleable()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])),
            ])
            ->filters([
                SelectFilter::make('agent_id')
                    ->label('Filter by Agent')
                    ->options(fn () => User::whereIn('role', [
                        'field_agent', 'community_sales_representative',
                        'open_market', 'retail_market', 'sales',
                    ])->pluck('name', 'id'))
                    ->searchable(),
                SelectFilter::make('lead_id')
                    ->label('Filter by Team Lead')
                    ->options(fn () => User::where('role', 'lead')->pluck('name', 'id'))
                    ->searchable(),
                SelectFilter::make('rep_id')
                    ->label('Filter by Rep')
                    ->options(fn () => User::where('role', 'rep')->pluck('name', 'id'))
                    ->searchable(),
                Filter::make('call_date')
                    ->schema([
                        DatePicker::make('from'),
                        DatePicker::make('until'),
                    ])
                    ->query(
                        fn ($query, array $data) => $query
                            ->when($data['from'], fn ($q, $date) => $q->whereDate('call_date', '>=', $date))
                            ->when($data['until'], fn ($q, $date) => $q->whereDate('call_date', '<=', $date))
                    ),
            ])
            ->recordActions([
                Action::make('assignToLead')
                    ->label(fn ($record) => $record->lead_id ? 'Reassign Lead' : 'Assign to Lead')
                    ->color(fn ($record) => $record->lead_id ? 'success' : 'primary')
                    ->icon('heroicon-o-users')
                    ->visible(function (Customer $record) {
                        $user = auth()->user();

                        if ($record->isCsrOwned()) {
                            return false;
                        }

                        if ($user->hasAnyRole(['admin', 'manager'])) {
                            return true;
                        }
                        if ($user->hasRole('lead') && $record->agent_id !== null && $record->rep_acceptance_status !== 'accepted') {
                            return true;
                        }

                        return false;
                    })
                    ->form(function () {
                        if (auth()->user()->hasRole('lead')) {
                            return [
                                Hidden::make('lead_id')
                                    ->default(auth()->id()),
                            ];
                        }

                        return [
                            Select::make('lead_id')
                                ->label('Select Team Lead')
                                ->options(User::activeLeadOptions())
                                ->searchable()
                                ->required(),
                        ];
                    })
                    ->action(function ($record, array $data, $livewire) {
                        $leadId = $data['lead_id'] ?? auth()->id();

                        $record->update([
                            'lead_id' => $leadId,
                            'submission_target_type' => $record->rep_id ? $record->submission_target_type : 'lead',
                            'rep_acceptance_status' => $record->rep_id ? $record->rep_acceptance_status : 'pending',
                        ]);
                        $record->leads()->syncWithoutDetaching([$leadId]);
                        $livewire->dispatch('refresh-dashboard');
                    }),

                Action::make('assignToRep')
                    ->label(fn ($record) => $record->rep_id ? 'Reassign' : 'Assign to Rep')
                    ->color(fn ($record) => $record->rep_id ? 'success' : 'primary')
                    ->icon('heroicon-o-user-plus')
                    ->visible(function (Customer $record) {
                        $user = auth()->user();

                        if ($record->isCsrOwned()) {
                            return false;
                        }

                        if ($user->hasAnyRole(['admin', 'manager'])) {
                            return true;
                        }
                        if ($user->hasRole('lead') && $record->lead_id == $user->id && $record->agent_id !== null && $record->rep_acceptance_status !== 'accepted') {
                            return true;
                        }

                        return false;
                    })
                    ->form([
                        Select::make('rep_id')
                            ->label('Select Rep or Team Lead')
                            ->options(function () {
                                $user = auth()->user();
                                if ($user->hasRole('lead')) {
                                    return User::where('role', 'rep')
                                        ->where('lead_id', $user->id)
                                        ->pluck('name', 'id')
                                        ->toArray();
                                }

                                return User::portfolioAssigneeOptions();
                            })
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function ($record, array $data, $livewire) {
                        $assignee = User::findOrFail($data['rep_id']);

                        if ($assignee->hasRole('lead')) {
                            $record->assignToLeadPortfolio($assignee);
                            $livewire->dispatch('refresh-dashboard');

                            return;
                        }

                        $record->update([
                            'rep_id' => $assignee->id,
                            'rep_acceptance_status' => 'pending',
                            'lead_id' => auth()->id(),
                        ]);
                        $record->reps()->syncWithoutDetaching([$assignee->id]);
                        $livewire->dispatch('refresh-dashboard');
                    }),

                Action::make('acceptAssignment')
                    ->label('Accept')
                    ->color('success')
                    ->icon('heroicon-o-check')
                    ->visible(fn ($record) => auth()->user()->hasAnyRole(['rep', 'lead']) && $record->rep_acceptance_status === 'pending' && $record->rep_id === auth()->id())
                    ->action(function ($record, $livewire) {
                        $record->update([
                            'rep_acceptance_status' => 'accepted',
                            'rejection_note' => null,
                        ]);
                        $livewire->dispatch('refresh-dashboard');
                    }),

                Action::make('rejectAssignment')
                    ->label('Reject')
                    ->color('danger')
                    ->icon('heroicon-o-x-mark')
                    ->visible(fn ($record) => auth()->user()->hasAnyRole(['rep', 'lead']) && $record->rep_acceptance_status === 'pending' && $record->rep_id === auth()->id())
                    ->form([
                        Textarea::make('rejection_note')
                            ->label('Reason for Rejection')
                            ->required()
                            ->rows(3),
                    ])
                    ->action(function ($record, array $data, $livewire) {
                        $record->update([
                            'rep_id' => null,
                            'rep_acceptance_status' => 'rejected',
                            'rejected_at' => now(),
                            'rejected_by' => auth()->id(),
                            'rejection_note' => $data['rejection_note'],
                        ]);
                        $record->reps()->detach();
                        $livewire->dispatch('refresh-dashboard');
                    }),

                Action::make('rejectByTeamLead')
                    ->label('Reject Customer')
                    ->color('danger')
                    ->icon('heroicon-o-x-mark')
                    ->visible(fn ($record) => auth()->user()->hasRole('lead') && $record->lead_id === auth()->id() && $record->rep_acceptance_status !== 'rejected' && $record->rep_acceptance_status !== 'accepted')
                    ->form([
                        Textarea::make('rejection_note')
                            ->label('Reason for Rejection')
                            ->required()
                            ->rows(3),
                    ])
                    ->action(function ($record, array $data, $livewire) {
                        $record->update([
                            'rep_id' => null,
                            'rep_acceptance_status' => 'rejected',
                            'rejected_at' => now(),
                            'rejected_by' => auth()->id(),
                            'rejection_note' => $data['rejection_note'],
                        ]);
                        $record->reps()->detach();
                        $livewire->dispatch('refresh-dashboard');
                    }),

                Action::make('requestReplacement')
                    ->label('Request Replacement')
                    ->color('warning')
                    ->icon('heroicon-o-arrow-path')
                    ->visible(fn ($record) => auth()->user()->hasRole('lead') && $record->lead_id === auth()->id() && $record->rep_acceptance_status === 'rejected' && ! $record->needs_replacement && $record->rep_acceptance_status !== 'accepted')
                    ->action(function ($record, $livewire) {
                        $record->update([
                            'needs_replacement' => true,
                            'replacement_requested_by' => auth()->id(),
                            'replacement_requested_at' => now(),
                            'lead_id' => null,
                        ]);
                        $record->leads()->detach();
                        $livewire->dispatch('refresh-dashboard');
                    }),

                Action::make('logCall')
                    ->label('Log Call')
                    ->color('info')
                    ->icon('heroicon-o-phone')
                    ->visible(fn ($record) => auth()->user()->hasAnyRole(['rep', 'lead', 'admin', 'manager']))
                    ->form([
                        DatePicker::make('called_at')
                            ->native(false)
                            ->displayFormat('d/m/Y H:i')
                            ->default(now()),
                        DatePicker::make('next_call_date')
                            ->label('Proposed Next Call Date')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        Select::make('outcome')
                            ->options([
                                'connected' => 'Connected',
                                'voicemail' => 'Left Voicemail',
                                'not_reachable' => 'Not Reachable',
                                'wrong_number' => 'Wrong Number',
                                'callback' => 'Will Call Back',
                                'no_answer' => 'No Answer',
                            ])
                            ->required(),
                        Textarea::make('notes')
                            ->rows(3),
                        Textarea::make('other_comment')
                            ->label('Other Comment')
                            ->rows(3),
                    ])
                    ->action(function ($record, array $data, $livewire) {
                        CallLog::create([
                            'user_id' => auth()->id(),
                            'customer_id' => $record->id,
                            'called_at' => $data['called_at'] ?? now(),
                            'next_call_date' => $data['next_call_date'] ?? null,
                            'outcome' => $data['outcome'],
                            'notes' => $data['notes'],
                            'other_comment' => $data['other_comment'],
                        ]);
                        $livewire->dispatch('refresh-dashboard');
                    })
                    ->successNotificationTitle('Call logged successfully'),

                ViewAction::make(),
                Action::make('accountSummary')
                    ->label('Account')
                    ->icon('heroicon-o-banknotes')
                    ->color('info')
                    ->modalHeading(fn (Customer $record): string => 'Customer Account — '.$record->customer_name)
                    ->modalContent(fn (Customer $record) => view('filament.customer-account-modal', ['customer' => $record]))
                    ->modalFooterActions(fn (Customer $record): array => [
                        InvoicePaymentActions::forCustomer('redeemCustomerAccountPayment')->cancelParentActions(),
                        CustomerAccountExportActions::pdf('exportCustomerAccountPdf'),
                        CustomerAccountExportActions::xlsx('exportCustomerAccountXlsx'),
                        Action::make('closeCustomerAccountModal')
                            ->label('Close')
                            ->color('gray')
                            ->close(),
                    ])
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
                EditAction::make()
                    ->visible(fn () => ! auth()->user()->hasAnyRole(['sales', 'warehouse_manager'])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkAssignToLead')
                        ->label('Assign Selected to Lead')
                        ->icon('heroicon-o-users')
                        ->color('primary')
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn () => auth()->user()->hasAnyRole(['admin', 'manager']))
                        ->form([
                            Select::make('lead_id')
                                ->label('Select Team Lead')
                                ->options(User::activeLeadOptions())
                                ->searchable()
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $records = $records->reject(fn (Customer $record): bool => $record->isCsrOwned());
                            $leadId = $data['lead_id'];
                            $count = 0;
                            foreach ($records as $record) {
                                $record->update([
                                    'lead_id' => $leadId,
                                    'submission_target_type' => $record->rep_id ? $record->submission_target_type : 'lead',
                                    'rep_acceptance_status' => $record->rep_id ? $record->rep_acceptance_status : 'pending',
                                ]);
                                $record->leads()->syncWithoutDetaching([$leadId]);
                                $count++;
                            }
                            Notification::make()
                                ->title("{$count} customer(s) assigned to lead")
                                ->success()
                                ->send();
                        }),
                    BulkAction::make('bulkAssignToRep')
                        ->label('Assign Selected to Rep')
                        ->icon('heroicon-o-user-plus')
                        ->color('primary')
                        ->deselectRecordsAfterCompletion()
                        ->visible(fn () => auth()->user()->hasAnyRole(['admin', 'manager']))
                        ->form([
                            Select::make('rep_id')
                                ->label('Select Rep or Team Lead')
                                ->options(fn () => User::portfolioAssigneeOptions())
                                ->searchable()
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $records = $records->reject(fn (Customer $record): bool => $record->isCsrOwned());
                            $assignee = User::findOrFail($data['rep_id']);
                            $count = 0;
                            foreach ($records as $record) {
                                if ($assignee->hasRole('lead')) {
                                    $record->assignToLeadPortfolio($assignee);
                                } else {
                                    $record->update([
                                        'rep_id' => $assignee->id,
                                        'rep_acceptance_status' => 'pending',
                                        'lead_id' => $record->lead_id ?? auth()->id(),
                                    ]);
                                    $record->reps()->syncWithoutDetaching([$assignee->id]);
                                }
                                $count++;
                            }
                            Notification::make()
                                ->title("{$count} customer(s) assigned")
                                ->success()
                                ->send();
                        }),
                    DeleteBulkAction::make()
                        ->visible(fn () => ! auth()->user()->hasAnyRole(['sales', 'warehouse_manager'])),
                ]),
            ]);
    }
}
