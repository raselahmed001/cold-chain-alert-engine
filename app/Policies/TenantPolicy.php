<?php

namespace App\Policies;

use App\Models\User;

/**
 * The tenant middleware already guarantees the user belongs to the tenant.
 */
class TenantPolicy
{
    public function rotateApiKey(User $user): bool
    {
        return $user->isOwner();
    }
}
