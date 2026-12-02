<?php

namespace Modules\Hrm\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Hrm\Http\Requests\IndexEmployeeProfilesRequest;
use Modules\Hrm\Http\Requests\StoreEmployeeProfileRequest;
use Modules\Hrm\Http\Resources\EmployeeProfileResource;
use Modules\Hrm\Models\EmployeeProfile;
use Modules\Hrm\Repositories\EmployeeProfileRepositoryInterface;
use Modules\Hrm\Services\EmployeeProfileService;

class EmployeeProfileController extends Controller
{
    public function __construct(
        private readonly EmployeeProfileRepositoryInterface $repo,
        private readonly EmployeeProfileService $service,
    ) {}

    public function index(IndexEmployeeProfilesRequest $request): JsonResponse
    {
        $this->authorize('viewAny', EmployeeProfile::class);

        $target = User::query()
            ->findOrFail((int) $request->integer('user_id'));

        $paginator = $this->repo->historyFor(
            $target,
            (int) $request->integer('per_page', 50),
            (int) $request->integer('page', 1),
        );

        return ApiResponse::success(
            EmployeeProfileResource::collection($paginator->getCollection())->resolve($request),
            200,
            [
                'page' => $paginator->currentPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        );
    }

    public function store(StoreEmployeeProfileRequest $request): JsonResponse
    {
        $this->authorize('create', EmployeeProfile::class);

        /** @var User $actor */
        $actor = $request->user();

        $target = User::query()
            ->findOrFail((int) $request->integer('user_id'));

        $profile = $this->service->record($target, $request->profileData(), $actor);

        return ApiResponse::success(new EmployeeProfileResource($profile), 201);
    }

    public function show(EmployeeProfile $employeeProfile): EmployeeProfileResource
    {
        $this->authorize('view', $employeeProfile);

        return new EmployeeProfileResource($employeeProfile->load('user:id,name,email'));
    }
}
