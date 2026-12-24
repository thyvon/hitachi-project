<?php

namespace App\Http\Resources;

use App\Http\Controllers\RoleController;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Role;

/**
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * `userCount` and `permissions` are eager-loaded by the controller —
     * strict mode forbids reading them off an unloaded relation.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'guardName' => $this->guard_name,
            'isSystem' => $this->name === RoleController::SYSTEM_ROLE,
            'permissions' => $this->permissionNames(),
            'userCount' => (int) $this->users_count,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * Scramble cannot see through `Collection::pluck()`, which types the
     * property as `unknown[]`; the tag pins the real contract instead.
     *
     * @return array<int, string>
     *
     * @scramble-return array<int, string>
     */
    private function permissionNames(): array
    {
        return $this->permissions->pluck('name')->values()->all();
    }
}
