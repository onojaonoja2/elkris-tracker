<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\UserResource;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\CsrAsmAssignmentService;
use App\Services\SalesHierarchyService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\DB;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /**
     * Re-validate the submitted role against the options the current user is
     * permitted to assign. Mirrors the guard in CreateUser — the dropdown
     * options are not a security boundary on their own.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $allowedRoles = array_keys(UserForm::getRoleOptions());

        if (array_key_exists('role', $data) && ! in_array($data['role'], $allowedRoles, true)) {
            abort(403, 'You are not permitted to assign this role.');
        }

        if (($data['role'] ?? null) === 'auditor') {
            abort_unless(
                auth()->user()->hasAnyRole(['admin', 'general_manager']),
                403,
                'Only an Administrator or General Manager can assign the Auditor role.',
            );
        }

        if (in_array('auditor', $data['additional_roles'] ?? [], true)) {
            abort_unless(
                auth()->user()->hasAnyRole(['admin', 'general_manager']),
                403,
                'Only an Administrator or General Manager can assign the Auditor role.',
            );

            abort_unless(
                in_array($data['role'] ?? $this->getRecord()->role, ['accountant', 'general_accountant', 'auditor'], true),
                403,
                'The Auditor role can only be added to an Accountant or General Accountant.',
            );
        }

        if (! auth()->user()->hasRole('admin')) {
            unset($data['can_resubmit_receipts']);
        }

        $data['assignedStates'] = $this->data['assignedStates'] ?? $data['assignedStates'] ?? [];

        return SalesHierarchyService::prepare($data, auth()->user(), $this->getRecord());
    }

    protected function afterSave(): void
    {
        if ($this->getRecord()->isAreaSalesManager()) {
            CsrAsmAssignmentService::syncForAsm($this->getRecord()->fresh('assignedStates'));
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('promoteToAuditor')
                ->label('Promote to Auditor')
                ->icon('heroicon-o-shield-check')
                ->color('warning')
                ->visible(fn (): bool => auth()->user()->hasAnyRole(['admin', 'general_manager'])
                    && in_array($this->getRecord()->role, ['accountant', 'general_accountant'], true))
                ->requiresConfirmation()
                ->modalHeading('Promote to Auditor')
                ->modalDescription('This gives the user full Accountant and General Accountant finance access, plus read-only access to the Audit Trail. Continue?')
                ->modalSubmitActionLabel('Promote to Auditor')
                ->action(function (): void {
                    $user = $this->getRecord();
                    $additionalRoles = collect($user->additional_roles ?? [])
                        ->reject(fn (string $role): bool => in_array($role, ['accountant', 'general_accountant', 'auditor'], true))
                        ->values()
                        ->all();

                    $user->update([
                        'role' => 'auditor',
                        'additional_roles' => $additionalRoles,
                    ]);

                    Notification::make()
                        ->success()
                        ->title('Promoted to Auditor')
                        ->body($user->name.' now has Auditor access.')
                        ->send();

                    $this->redirect(route('filament.admin.resources.users.index'));
                }),
            Action::make('deleteUser')
                ->label('Delete User')
                ->color('danger')
                ->icon('heroicon-o-trash')
                ->visible(fn (): bool => auth()->user()->hasRole('admin'))
                ->requiresConfirmation()
                ->modalHeading('Delete User')
                ->modalDescription(fn (): string => 'You are about to delete '.$this->getRecord()->name.' ('.ucfirst($this->getRecord()->role).').')
                ->modalButton('Delete & Reassign')
                ->form($this->getDeleteUserFormSchema())
                ->action(function (array $data) {
                    $this->handleDeleteUser($data);
                }),
        ];
    }

    protected function getDeleteUserFormSchema(): array
    {
        $user = $this->getRecord();

        $schema = [
            TextInput::make('user_info')
                ->label('User')
                ->disabled()
                ->default($user->name.' - '.ucfirst($user->getPrimaryRole())),

            TextInput::make('customers_count')
                ->label('Assigned Customers')
                ->disabled()
                ->default(Customer::where('rep_id', $user->id)
                    ->orWhere('lead_id', $user->id)
                    ->orWhere('agent_id', $user->id)
                    ->count()),

            TextInput::make('orders_count')
                ->label('Orders Created')
                ->disabled()
                ->default(Order::where('user_id', $user->id)->count()),
        ];

        if (in_array($user->role, ['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])) {
            $schema[] = Select::make('delete_action')
                ->label('Action')
                ->options([
                    'freeze' => 'Freeze Account (Prevent Login)',
                    'delete' => 'Delete Completely',
                ])
                ->default('freeze')
                ->required();
        } else {
            $schema[] = Select::make('replacement_user_id')
                ->label('Reassign Portfolio To')
                ->options(fn () => $this->getReplacementOptions())
                ->helperText('Select a user to inherit this user\'s portfolio (leave empty to just delete)');
        }

        return $schema;
    }

    protected function getReplacementOptions(): array
    {
        $user = $this->getRecord();
        $role = $user->role;

        return match ($role) {
            'rep' => User::where('role', 'rep')->where('id', '!=', $user->id)->pluck('name', 'id')->toArray(),
            'lead' => User::where('role', 'lead')->where('id', '!=', $user->id)->pluck('name', 'id')->toArray(),
            'supervisor' => User::where('role', 'supervisor')->where('id', '!=', $user->id)->pluck('name', 'id')->toArray(),
            'sales' => User::where('role', 'sales')->where('id', '!=', $user->id)->pluck('name', 'id')->toArray(),
            default => [],
        };
    }

    protected function handleDeleteUser(array $data): void
    {
        $user = $this->getRecord();
        $replacementId = $data['replacement_user_id'] ?? null;

        if (in_array($user->role, ['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])) {
            $action = $data['delete_action'] ?? 'freeze';

            if ($action === 'freeze') {
                $user->suspend('Frozen by admin');

                Notification::make()
                    ->title('Field Agent Suspended')
                    ->body($user->name."'s account has been suspended and they can no longer log in.")
                    ->success()
                    ->send();
            } else {
                $user->delete();

                Notification::make()
                    ->title('Field Agent Deleted')
                    ->body($user->name.' has been deleted.')
                    ->success()
                    ->send();
            }
        } else {
            if ($replacementId) {
                $this->reassignPortfolio($user, $replacementId);
            }

            $user->delete();

            Notification::make()
                ->title('User Deleted')
                ->body($replacementId
                    ? $user->name.' has been deleted and portfolio reassigned.'
                    : $user->name.' has been deleted.')
                ->success()
                ->send();
        }

        $this->redirect(route('filament.admin.resources.users.index'));
    }

    protected function reassignPortfolio(User $leavingUser, int $replacementId): void
    {
        $role = $leavingUser->role;

        match ($role) {
            'rep' => $this->reassignRep($leavingUser, $replacementId),
            'lead' => $this->reassignLead($leavingUser, $replacementId),
            'supervisor' => $this->reassignSupervisor($leavingUser, $replacementId),
            'sales' => $this->reassignSales($leavingUser, $replacementId),
            default => null,
        };
    }

    protected function reassignRep(User $user, int $replacementId): void
    {
        Customer::where('rep_id', $user->id)->update(['rep_id' => $replacementId]);

        $customerIds = DB::table('customer_rep')->where('user_id', $user->id)->pluck('customer_id');
        $user->customersRepped()->detach($customerIds);
        if ($replacementUser = User::find($replacementId)) {
            $replacementUser->customersRepped()->syncWithoutDetaching($customerIds);
        }

        Order::where('user_id', $user->id)->update(['user_id' => $replacementId]);
    }

    protected function reassignLead(User $user, int $replacementId): void
    {
        Customer::where('lead_id', $user->id)->update(['lead_id' => $replacementId]);

        DB::table('customer_lead')
            ->where('user_id', $user->id)
            ->update(['user_id' => $replacementId]);

        User::where('lead_id', $user->id)->update(['lead_id' => $replacementId]);

        Order::where('user_id', $user->id)->update(['user_id' => $replacementId]);
    }

    protected function reassignSupervisor(User $user, int $replacementId): void
    {
        Customer::where('agent_id', $user->id)->update(['agent_id' => $replacementId]);
    }

    protected function reassignSales(User $user, int $replacementId): void
    {
        Order::where('user_id', $user->id)->update(['user_id' => $replacementId]);
    }
}
