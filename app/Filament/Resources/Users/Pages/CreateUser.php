<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\UserRole;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\UserResource;
use App\Services\CsrAsmAssignmentService;
use App\Services\SalesHierarchyService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    public function create(bool $another = false): void
    {
        try {
            parent::create($another);
        } catch (ValidationException $exception) {
            $this->sendFailureNotification(
                collect($exception->errors())->flatten()->implode(' '),
            );

            throw $exception;
        } catch (Throwable $exception) {
            $this->sendFailureNotification(
                filled($exception->getMessage())
                    ? $exception->getMessage()
                    : 'An unexpected error occurred while creating the user.',
            );

            throw $exception;
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        $name = $this->record?->name ?? 'The user';
        $role = $this->record?->role
            ? (UserRole::tryFrom($this->record->role)?->getLabel() ?? ucfirst(str_replace('_', ' ', $this->record->role)))
            : 'user';

        return Notification::make()
            ->success()
            ->title('User successfully created')
            ->body("{$name} was created as {$role}.");
    }

    private function sendFailureNotification(string $message): void
    {
        Notification::make()
            ->danger()
            ->title('User could not be created')
            ->body($message)
            ->send();
    }

    /**
     * Re-validate the submitted role against the options the current user is
     * permitted to assign. The form's `Select` only narrows dropdown options,
     * so a crafted Livewire payload could otherwise set any role (e.g. admin).
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $allowedRoles = array_keys(UserForm::getCreateRoleOptions());

        if (! isset($data['role']) || ! in_array($data['role'], $allowedRoles, true)) {
            abort(403, 'You are not permitted to assign this role.');
        }

        if ($data['role'] === 'auditor') {
            abort_unless(
                auth()->user()->hasAnyRole(['admin', 'general_manager']),
                403,
                'Only an Administrator or General Manager can create an Auditor user.',
            );
        }

        if (in_array('auditor', $data['additional_roles'] ?? [], true)) {
            abort(403, 'The Auditor role must be the primary role.');
        }

        if (! auth()->user()->hasRole('admin')) {
            unset($data['can_resubmit_receipts']);
        }

        $data['assignedStates'] = $this->data['assignedStates'] ?? $data['assignedStates'] ?? [];

        return SalesHierarchyService::prepare($data, auth()->user());
    }

    protected function afterCreate(): void
    {
        if ($this->record?->isAreaSalesManager()) {
            CsrAsmAssignmentService::syncForAsm($this->record->fresh('assignedStates'));
        }
    }
}
