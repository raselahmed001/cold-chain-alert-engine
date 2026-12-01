<?php

namespace App\Services\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class UserManager
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User
    {
        return DB::transaction(function () use ($user, $attributes): User {
            if (($attributes['role'] ?? null) === UserRole::Staff->value) {
                $this->ensureAnotherOwnerExists($user);
            }

            $user->update($attributes);

            // A changed password or role invalidates existing sessions.
            if (isset($attributes['password']) || $user->wasChanged('role')) {
                $user->tokens()->delete();
            }

            return $user;
        });
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->ensureAnotherOwnerExists($user);

            $user->tokens()->delete();
            $user->delete();
        });
    }

    /**
     * A company must never be left without an owner.
     */
    private function ensureAnotherOwnerExists(User $user): void
    {
        if (! $user->isOwner()) {
            return;
        }

        $owners = User::query()->forCurrentTenant()->where('role', UserRole::Owner)->lockForUpdate()->pluck('id');

        if ($owners->reject(fn (int $id) => $id === $user->id)->isEmpty()) {
            throw new ConflictHttpException('The company must keep at least one owner.');
        }
    }
}
