<?php

namespace Modules\Procurement\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Supplier evaluation abilities follow the repo-wide permission vocabulary:
 * holders of `supplier-evaluations.view` read. Edit/delete require BOTH
 * `supplier-evaluations.manage` AND ownership (`created_by` = the actor).
 * Model parameters are nullable so class-string abilities work; without a
 * model there is no owner, so edit/delete deny.
 */
class SupplierEvaluationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('supplier-evaluations.view', 'sanctum');
    }

    public function view(User $user, ?Model $model = null): bool
    {
        return $user->can('supplier-evaluations.view', 'sanctum');
    }

    public function create(User $user): bool
    {
        return $user->can('supplier-evaluations.manage', 'sanctum');
    }

    public function update(User $user, ?Model $model = null): bool
    {
        return $this->canWrite($user, $model);
    }

    public function delete(User $user, ?Model $model = null): bool
    {
        return $this->canWrite($user, $model);
    }

    private function canWrite(User $user, ?Model $model): bool
    {
        return $user->can('supplier-evaluations.manage', 'sanctum')
            && $model !== null
            && $model->getAttribute('created_by') !== null
            && (int) $model->getAttribute('created_by') === (int) $user->getKey();
    }
}
