<?php

namespace Modules\Hrm\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Employee profile abilities follow the repo-wide permission vocabulary:
 * holders of `employee-profiles.view` read, `employee-profiles.manage` writes.
 * History is append-only — no update/delete abilities.
 */
class EmployeeProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('employee-profiles.view', 'sanctum');
    }

    public function view(User $user, ?Model $model = null): bool
    {
        return $user->can('employee-profiles.view', 'sanctum');
    }

    public function create(User $user): bool
    {
        return $user->can('employee-profiles.manage', 'sanctum');
    }
}
