<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Repositories\UserRepositoryInterface;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        return UserResource::collection($this->users->paginate(50));
    }

    public function show(User $user): UserResource
    {
        $this->authorize('view', $user);

        return new UserResource($user->load(['roles']));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $this->authorize('update', $user);

        /** @var User $actor */
        $actor = $request->user();

        $data = collect($request->validated())->except(['roles', 'current_password'])->all();

        $user = DB::transaction(function () use ($actor, $data, $request, $user) {
            if ($data !== []) {
                $this->users->update($user, $data);
            }

            if ($request->has('roles') && $actor->can('users.manage', 'sanctum')) {
                $user->syncRoles($request->input('roles', []));
            }

            return $user->refresh();
        });

        return new UserResource($user->load(['roles']));
    }

    public function destroy(User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        $user->update(['is_active' => false]);

        return ApiResponse::success(['deactivated' => true]);
    }
}
