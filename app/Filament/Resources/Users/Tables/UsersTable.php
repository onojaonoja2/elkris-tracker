<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Notifications\AccountStatusNotification;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('email')
                    ->label('Email address')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('email_verified_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('role')
                    ->label('Primary Role')
                    ->searchable()
                    ->formatStateUsing(fn (string $state): string => UserRole::tryFrom($state)?->getLabel() ?? $state)
                    ->color(fn (string $state): ?string => UserRole::tryFrom($state)?->color())
                    ->toggleable(),
                TextColumn::make('supervisor_scope')
                    ->label('Supervisor Scope')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('salesRegion.name')
                    ->label('Sales Region')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('regionalManager.name')
                    ->label('Regional Manager')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('areaSalesManager.name')
                    ->label('Area Sales Manager')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('assignedStates')
                    ->label('Assigned States')
                    ->getStateUsing(fn (User $record): string => $record->assignedStates->pluck('name')->implode(', ') ?: '-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('additional_roles')
                    ->label('Additional Roles')
                    ->badge()
                    ->color(fn (string $state): ?string => 'gray')
                    ->formatStateUsing(fn (?array $state): ?string => $state ? implode(', ', array_map(fn ($r) => UserRole::tryFrom($r)?->getLabel() ?? $r, $state)) : null)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('lead.name')
                    ->label('Team Lead')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('portfolioAgent.name')
                    ->label('Assigned Rep')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('distributor.name')
                    ->label('Distributor')
                    ->searchable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('merchandiserTeamLead.name')
                    ->label('Merchandiser Team Lead')
                    ->searchable()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('assigned_cities')
                    ->label('Assigned Cities')
                    ->getStateUsing(fn (User $record): string => implode(', ', $record->assigned_cities ?? []) ?: '-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('my_id')
                    ->label('ID')
                    ->sortable()
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Active' : 'Suspended')
                    ->toggleable(),
                IconColumn::make('can_resubmit_receipts')
                    ->label('Receipt re-upload')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Role')
                    ->options(fn (): array => collect(UserRole::cases())
                        ->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->getLabel()])
                        ->all()),
                SelectFilter::make('is_active')
                    ->label('Status')
                    ->options([
                        '1' => 'Active',
                        '0' => 'Suspended',
                    ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                UserResource::getViewActionForResource(UserResource::class),

                EditAction::make(),

                Action::make('allowReceiptResubmission')
                    ->label('Allow receipt re-upload')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->visible(fn (User $record): bool => (auth()->user()?->hasRole('admin') ?? false)
                        && ! $record->can_resubmit_receipts)
                    ->requiresConfirmation()
                    ->modalHeading('Allow receipt re-upload')
                    ->modalDescription(fn (User $record): string => "Allow {$record->name} to re-upload rejected receipts and re-use receipt files while their records are pending or rejected?")
                    ->action(function (User $record): void {
                        abort_unless(auth()->user()?->hasRole('admin') ?? false, 403);

                        $record->update(['can_resubmit_receipts' => true]);

                        Notification::make()
                            ->success()
                            ->title('Receipt re-upload allowed')
                            ->body("{$record->name} can now re-upload rejected receipts.")
                            ->send();
                    }),

                Action::make('revokeReceiptResubmission')
                    ->label('Revoke receipt re-upload')
                    ->icon('heroicon-o-x-circle')
                    ->color('gray')
                    ->visible(fn (User $record): bool => (auth()->user()?->hasRole('admin') ?? false)
                        && $record->can_resubmit_receipts)
                    ->requiresConfirmation()
                    ->modalHeading('Revoke receipt re-upload')
                    ->modalDescription(fn (User $record): string => "Revoke {$record->name}'s ability to re-upload rejected receipts?")
                    ->action(function (User $record): void {
                        abort_unless(auth()->user()?->hasRole('admin') ?? false, 403);

                        $record->update(['can_resubmit_receipts' => false]);

                        Notification::make()
                            ->warning()
                            ->title('Receipt re-upload revoked')
                            ->send();
                    }),

                Action::make('suspend')
                    ->label('Suspend')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->visible(fn (User $record): bool => $record->is_active
                        && $record->hasAnyRole(['community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])
                        && self::canManageUser(auth()->user(), $record))
                    ->form([
                        Textarea::make('reason')
                            ->label('Reason for Suspension')
                            ->required(),
                    ])
                    ->requiresConfirmation()
                    ->modalHeading('Suspend Agent')
                    ->modalDescription(fn (User $record): string => "Are you sure you want to suspend {$record->name}? They will no longer be able to log in.")
                    ->modalButton('Suspend')
                    ->action(function (User $record, array $data) {
                        $manager = auth()->user();
                        $record->suspend($data['reason']);

                        $record->notify(new AccountStatusNotification(
                            action: 'suspended',
                            managerName: $manager->name,
                            reason: $data['reason'],
                        ));

                        Notification::make()
                            ->title('Agent Suspended')
                            ->body("{$record->name}'s account has been suspended.")
                            ->success()
                            ->send();
                    }),

                Action::make('reactivate')
                    ->label('Reactivate')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (User $record): bool => ! $record->is_active
                        && $record->hasAnyRole(['community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])
                        && self::canManageUser(auth()->user(), $record))
                    ->requiresConfirmation()
                    ->modalHeading('Reactivate Agent')
                    ->modalDescription(fn (User $record): string => "Are you sure you want to reactivate {$record->name}? They will be able to log in again.")
                    ->modalButton('Reactivate')
                    ->action(function (User $record) {
                        $manager = auth()->user();
                        $record->reactivate();

                        $record->notify(new AccountStatusNotification(
                            action: 'reactivated',
                            managerName: $manager->name,
                        ));

                        Notification::make()
                            ->title('Agent Reactivated')
                            ->body("{$record->name}'s account has been reactivated.")
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->visible(fn (): bool => auth()->user()->hasAnyRole(['admin', 'general_manager'])),
                ]),
            ]);
    }

    protected static function canManageUser(User $manager, User $target): bool
    {
        return $target->canBeManagedBy($manager);
    }
}
