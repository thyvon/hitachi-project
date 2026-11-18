<?php

namespace App\Repositories;

use App\Models\User;
use App\Support\Repository\BaseRepository;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends BaseRepository<User>
 */
class UserRepository extends BaseRepository implements UserRepositoryInterface
{
    public function __construct(User $model)
    {
        parent::__construct($model);
    }

    /**
     * @return Builder<User>
     */
    protected function query(): Builder
    {
        return parent::query()->with(['roles']);
    }

    public function paginate(int $perPage = 20): CursorPaginator
    {
        return $this->query()
            ->orderBy('name')
            ->orderBy('id')
            ->cursorPaginate($perPage);
    }

    public function findByEmail(string $email): ?User
    {
        return $this->query()->where('email', $email)->first();
    }
}
