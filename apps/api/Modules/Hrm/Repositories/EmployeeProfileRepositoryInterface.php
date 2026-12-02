<?php

namespace Modules\Hrm\Repositories;

use App\Models\User;
use App\Support\Repository\RepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Hrm\Models\EmployeeProfile;

interface EmployeeProfileRepositoryInterface extends RepositoryInterface
{
    /**
     * The user's current profile version, or null when none was ever recorded.
     */
    public function currentFor(User $user): ?EmployeeProfile;

    /**
     * Titles for many users in one query — the approval engine freezes
     * these onto signers at submit and lists them on preview candidates.
     * Users without a current profile are omitted from the result.
     *
     * @param  list<int>  $userIds
     * @return array<int, array{position: string|null, department: string|null}>
     */
    public function currentTitles(array $userIds): array;

    /**
     * Paginated history for one user, newest version first.
     */
    public function historyFor(User $user, int $perPage = 50, int $page = 1): LengthAwarePaginator;
}
