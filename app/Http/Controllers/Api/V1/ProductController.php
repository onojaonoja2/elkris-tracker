<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\V1\ProductTypeResource;
use App\Models\ProductType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);

        $products = ProductType::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->paginate($perPage);

        return ProductTypeResource::collection($products);
    }

    public function show(ProductType $productType): ProductTypeResource
    {
        return ProductTypeResource::make($productType);
    }
}
