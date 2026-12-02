<?php

namespace Modules\Hrm\Repositories;

use App\Models\User;
use App\Support\Repository\BaseRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Hrm\Models\EmployeeProfile;

class EmployeeProfileRepository extends BaseRepository implements EmployeeProfileRepositoryInterface
{
    public function __construct(EmployeeProfile $model)
    {
        parent::__construct($model);
    }

    public function currentFor(User $user): ?EmployeeProfile
    {
        /** @var EmployeeProfile|null $profile */
        $profile = $this->query()
            ->with('user:id,name,email')
            ->where('user_id', $user->getKey())
            ->where('is_current', true)
            ->orderByDesc('effective_from')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        return $profile;
    }

    public function currentTitles(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return $this->query()
            ->whereIn('user_id', $userIds)
            ->where('is_current', true)
            ->get(['user_id', 'position', 'department'])
            ->keyBy('user_id')
            ->map(fn (EmployeeProfile $profile): array => [
                'position' => $profile->position,
                'department' => $profile->department,
            ])
            ->all();
    }

    public function historyFor(User $user, int $perPage = 50, int $page = 1): LengthAwarePaginator
    {
        return $this->query()
            ->with('user:id,name,email')
            ->where('user_id', $user->getKey())
            ->orderByDesc('effective_from')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }
}
