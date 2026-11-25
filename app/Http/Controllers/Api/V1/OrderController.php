<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class OrderController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) $request->query('per_page', 25);

        $orders = self::visibleQuery($request->user())
            ->with(['customer', 'products', 'assignedTo', 'warehouse'])
            ->when($request->query('status'), fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($request->query('customer_id'), fn (Builder $query, string $customerId) => $query->where('customer_id', $customerId))
            ->latest('id')
            ->paginate($perPage);

        return OrderResource::collection($orders);
    }

    public function show(Request $request, Order $order): OrderResource
    {
        abort_unless(
            self::visibleQuery($request->user())->whereKey($order->getKey())->exists(),
            403,
            'You are not authorised to view this order.',
        );

        return OrderResource::make(
            $order->load(['customer', 'products', 'assignedTo', 'warehouse'])
        );
    }

    /**
     * @return Builder<Order>
     */
    private static function visibleQuery(User $user): Builder
    {
        $query = Order::query();

        if ($user->isFinanceViewer() || $user->hasAnyRole(['supervisor', 'warehouse_manager', 'production_management'])) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query->where('user_id', $user->id)
                ->orWhere('assigned_to', $user->id);
        });
    }
}
