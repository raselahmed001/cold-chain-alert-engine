<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Users\UserManager;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class UserController extends Controller
{
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        return UserResource::collection(
            User::query()->forCurrentTenant()->orderBy('id')->paginate($request->perPage())
        );
    }

    public function store(StoreUserRequest $request, TenantContext $tenant): JsonResponse
    {
        $user = new User($request->validated());
        $user->tenant_id = $tenant->id();
        $user->save();

        return (new UserResource($user))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user);
    }

    public function update(UpdateUserRequest $request, User $user, UserManager $users): UserResource
    {
        return new UserResource($users->update($user, $request->validated()));
    }

    public function destroy(User $user, UserManager $users): Response
    {
        $users->delete($user);

        return response()->noContent();
    }
}
