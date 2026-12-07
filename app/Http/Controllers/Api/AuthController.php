<?php

namespace App\Http\Controllers\Api;

use App\Domain\Auth\Services\AuthService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function register(
        RegisterRequest $request,
        AuthService $authService
    ): JsonResponse {
        $result = $authService->register(
            $request->validated()
        );

        return $this->successResponse(
            'Registration successful.',
            [
                'user' => new UserResource($result['user']),
                'token' => $result['token'],
            ],
            201
        );
    }


    public function login(
        LoginRequest $request,
        AuthService $authService
    ): JsonResponse {
        $result = $authService->login(
            $request->validated('email'),
            $request->validated('password'),
            $request->validated('device_name'),
        );

        return $this->successResponse(
            'Login successful.',
            [
                'user' => new UserResource($result['user']),
                'token' => $result['token'],
            ]
        );
    }


    public function logout(
        Request $request,
        AuthService $authService
    ): JsonResponse {
        $user = $request->user();

        if ($user !== null) {
            $authService->logout($user);
        }

        return $this->successResponse(
            'Logout successful.'
        );
    }


    public function me(Request $request): JsonResponse
    {
        return $this->successResponse(
            'Authenticated user retrieved successfully.',
            new UserResource(
                $request->user()->loadMissing('roles')
            )
        );
    }


    private function successResponse(
        string $message,
        mixed $data = null,
        int $status = 200
    ): JsonResponse {
        return response()->json(
            [
                'success' => true,
                'message' => $message,
                'data' => $data,
            ],
            $status
        );
    }
}