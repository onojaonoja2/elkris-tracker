<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\Request;

class ProfileController
{
    public function show(Request $request): UserResource
    {
        return UserResource::make($request->user()->load(['state', 'lga']));
    }
}
