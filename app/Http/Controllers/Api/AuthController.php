<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\TenantResource;
use App\Http\Resources\UserResource;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantRegistrar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, TenantRegistrar $registrar): JsonResponse
    {
        $result = $registrar->register(
            $request->validated('company_name'),
            $request->safe()->only(['name', 'email', 'password']),
        );

        return response()->json(['data' => [
            ...$this->session($result['owner'], $result['tenant']),
            // Shown once; only its hash is stored.
            'sensor_api_key' => $result['apiKey'],
        ]], Response::HTTP_CREATED);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $tenant = Tenant::query()->where('slug', $request->validated('company'))->first();

        $user = $tenant === null ? null : User::query()
            ->where('tenant_id', $tenant->id)
            ->where('email', $request->validated('email'))
            ->first();

        $password = $request->validated('password');

        // An unknown account costs one hash operation too, so timing reveals nothing.
        $valid = $user === null
            ? Hash::make($password) === ''
            : Hash::check($password, $user->password);

        if (! $valid) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        return response()->json(['data' => $this->session($user, $tenant)]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('tenant');

        return response()->json(['data' => [
            'user' => new UserResource($user),
            'tenant' => new TenantResource($user->tenant),
        ]]);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function session(User $user, Tenant $tenant): array
    {
        $expiresAt = now()->addMinutes(config('sanctum.expiration'));

        return [
            'token' => $user->createToken('dashboard', expiresAt: $expiresAt)->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601ZuluString(),
            'user' => new UserResource($user),
            'tenant' => new TenantResource($tenant),
        ];
    }
}
