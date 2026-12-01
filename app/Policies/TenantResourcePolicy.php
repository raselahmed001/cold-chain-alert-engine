<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Default rules: only owners may view or change a resource. Policies of
 * resources that staff may read use the AllowsStaffToView trait.
 *
 * A record of another tenant is always reported as "not found".
 */
abstract class TenantResourcePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner();
    }

    public function view(User $user, Model $model): Response
    {
        return $this->ownTenant($user, $model, $user->isOwner());
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function update(User $user, Model $model): Response
    {
        return $this->ownTenant($user, $model, $user->isOwner());
    }

    public function delete(User $user, Model $model): Response
    {
        return $this->ownTenant($user, $model, $user->isOwner());
    }

    protected function ownTenant(User $user, Model $model, bool $allowed): Response
    {
        if ((int) $model->getAttribute('tenant_id') !== $user->tenant_id) {
            return Response::denyAsNotFound();
        }

        return $allowed ? Response::allow() : Response::deny();
    }
}
