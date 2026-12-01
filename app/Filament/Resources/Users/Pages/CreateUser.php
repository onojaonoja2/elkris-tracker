<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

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

        return $data;
    }
}
