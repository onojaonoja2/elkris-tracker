<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\V1\CustomerResource;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) $request->query('per_page', 25);

        $customers = Customer::query()
            ->with('lgaRelation')
            ->when(
                filled($request->query('search')),
                fn ($query) => $query->where(function ($query) use ($request): void {
                    $term = '%'.$request->query('search').'%';
                    $query->where('customer_name', 'like', $term)
                        ->orWhere('phone_number', 'like', $term);
                }),
            )
            ->orderBy('customer_name')
            ->paginate($perPage);

        return CustomerResource::collection($customers);
    }

    public function show(Customer $customer): CustomerResource
    {
        return CustomerResource::make($customer->load('lgaRelation'));
    }
}
