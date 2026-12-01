<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

trait AllowsStaffToView
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $model): Response
    {
        return $this->ownTenant($user, $model, true);
    }
}
