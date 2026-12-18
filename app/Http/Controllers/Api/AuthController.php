<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;

class AuthController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->users->register($request->safe()->only(['name', 'email', 'password']));

        return UserResource::make($user)->response()->setStatusCode(201);
    }
}
