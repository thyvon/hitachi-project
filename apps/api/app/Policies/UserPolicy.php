<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.view', 'sanctum');
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->can('users.view', 'sanctum');
    }

    public function create(User $user): bool
    {
        return $user->can('users.manage', 'sanctum');
    }

    public function update(User $actor, User $target): bool
    {
        if ($actor->getKey() === $target->getKey()) {
            return true;
        }

        return $actor->can('users.manage', 'sanctum');
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->can('users.manage', 'sanctum')
            && $actor->getKey() !== $target->getKey();
    }
}
