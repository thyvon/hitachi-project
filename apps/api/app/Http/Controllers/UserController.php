<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexUsersRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateAvatarRequest;
use App\Http\Requests\UpdateSignatureRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Repositories\UserRepositoryInterface;
use App\Services\AvatarService;
use App\Services\SignatureService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly AvatarService $avatars,
        private readonly SignatureService $signatures,
    ) {}

    public function index(IndexUsersRequest $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $paginator = $this->users->filtered([
            'search' => $request->string('search')->toString(),
            'status' => $request->filled('status') ? $request->string('status')->toString() : null,
        ], (int) $request->integer('per_page', 20), (int) $request->integer('page', 1));

        return ApiResponse::success(
            UserResource::collection($paginator->getCollection())->resolve($request),
            200,
            [
                'page' => $paginator->currentPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ]
        );
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $this->authorize('create', User::class);

        $data = $request->validated();
        $roles = collect(Arr::pull($data, 'roles') ?? []);

        // Status default is stamped here, not read back from the DB default:
        // the fresh model instance has no column values until it is re-queried.
        $data['is_active'] ??= true;

        $user = DB::transaction(function () use ($data, $roles) {
            $user = $this->users->create($data);

            if ($roles->isNotEmpty()) {
                $user->syncRoles($roles->all());
            }

            return $user;
        });

        return ApiResponse::success(new UserResource($user->load(['roles'])), 201);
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

    public function updateAvatar(UpdateAvatarRequest $request, User $user): UserResource
    {
        $this->authorize('update', $user);

        $this->avatars->replaceWithUpload($user, $request->file('image'));

        return new UserResource($user->refresh()->load(['roles']));
    }

    public function updateSignature(UpdateSignatureRequest $request, User $user): UserResource
    {
        $this->authorize('update', $user);

        $this->signatures->replaceWithUpload($user, $request->file('image'));

        return new UserResource($user->refresh()->load(['roles']));
    }

    public function destroy(User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        $user->update(['is_active' => false]);

        return ApiResponse::success(['deactivated' => true]);
    }
}
