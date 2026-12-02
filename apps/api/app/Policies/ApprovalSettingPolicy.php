<?php

namespace App\Policies;

use App\Models\ApprovalSetting;
use App\Models\User;

/**
 * Approval settings are read-only configuration (seeded per subject type);
 * only the flows beneath them are managed, so this policy exposes read
 * abilities only.
 */
class ApprovalSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('approvals.view', 'sanctum');
    }

    public function view(User $user, ?ApprovalSetting $setting = null): bool
    {
        return $user->can('approvals.view', 'sanctum');
    }
}
