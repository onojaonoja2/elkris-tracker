<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'role_label' => $this->roleEnum()?->getLabel(),
            'state' => $this->whenLoaded('state', fn (): ?string => $this->state?->name),
            'lga' => $this->whenLoaded('lga', fn (): ?string => $this->lga?->name),
            'is_active' => (bool) $this->is_active,
            'permissions' => [
                'finance_viewer' => $this->isFinanceViewer(),
                'unit_price_editor' => $this->canSetUnitPrice(),
                'system_carton_price_editor' => $this->canSetSystemCartonPrice(),
                'transaction_carton_price_editor' => $this->canSetTransactionCartonPrice(),
                'logistics_manager' => $this->isLogisticsManager(),
            ],
        ];
    }

    private function roleEnum(): ?UserRole
    {
        return UserRole::tryFrom((string) $this->role);
    }
}
