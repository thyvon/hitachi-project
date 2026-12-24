<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Http\Resources\PermissionResource;
use App\Http\Resources\RoleResource;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /**
     * Seeded baseline role: deleting it would lock every administrator out of
     * the system, so the API refuses regardless of how few users hold it.
     */
    public const SYSTEM_ROLE = 'admin';

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Role::class);

        $roles = Role::query()
            ->where('guard_name', 'sanctum')
            ->with(['permissions:id,name'])
            ->withCount('users')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(RoleResource::collection($roles));
    }

    /**
     * The permission vocabulary the role matrix renders from — read from the
     * database, never hardcoded in the client.
     */
    public function permissions(): JsonResponse
    {
        $this->authorize('viewAny', Role::class);

        $permissions = Permission::query()
            ->where('guard_name', 'sanctum')
            ->orderBy('name')
            ->get(['id', 'name']);

        return ApiResponse::success(PermissionResource::collection($permissions));
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $this->authorize('create', Role::class);

        $data = $request->validated();
        $permissions = collect(Arr::pull($data, 'permissions') ?? []);

        $role = DB::transaction(function () use ($data, $permissions) {
            $role = Role::create([...$data, 'guard_name' => 'sanctum']);
            $role->syncPermissions($permissions->all());

            return $role;
        });

        return ApiResponse::success(
            new RoleResource($role->load(['permissions:id,name'])->loadCount('users')),
            201,
        );
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        $this->authorize('update', $role);

        $data = $request->validated();

        DB::transaction(function () use ($data, $role): void {
            if (Arr::has($data, 'permissions')) {
                $role->syncPermissions(Arr::pull($data, 'permissions'));
            }

            if ($data !== []) {
                $role->update($data);
            }
        });

        return ApiResponse::success(
            new RoleResource($role->load(['permissions:id,name'])->loadCount('users')),
        );
    }

    public function destroy(Role $role): JsonResponse
    {
        $this->authorize('delete', $role);

        if ($role->name === self::SYSTEM_ROLE) {
            throw ValidationException::withMessages([
                'role' => 'The "'.self::SYSTEM_ROLE.'" role is built in and cannot be deleted.',
            ]);
        }

        $userCount = $role->users()->count();

        if ($userCount > 0) {
            throw ValidationException::withMessages([
                'role' => "This role is still assigned to {$userCount} user(s). Reassign them first.",
            ]);
        }

        $role->delete();

        return ApiResponse::success(['deleted' => true]);
    }
}
