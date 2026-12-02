<?php

namespace App\Repositories;

use App\Models\User;
use App\Support\Repository\BaseRepository;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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

    public function find(string $id): ?User
    {
        /** @var User|null */
        return parent::find($id);
    }

    /**
     * @return array<int, User>
     */
    public function all(): array
    {
        /** @var array<int, User> */
        return parent::all();
    }

    public function paginate(int $perPage = 20): CursorPaginator
    {
        return $this->query()
            ->orderBy('name')
            ->orderBy('id')
            ->cursorPaginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function filtered(array $filters, int $perPage = 20, int $page = 1): LengthAwarePaginator
    {
        $query = $this->query();

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }

        $status = $filters['status'] ?? null;
        if ($status !== null && $status !== '') {
            $query->where('is_active', filter_var($status, FILTER_VALIDATE_BOOLEAN));
        }

        return $query
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User
    {
        /** @var User */
        return parent::create($attributes);
    }

    public function findByEmail(string $email): ?User
    {
        return $this->query()->where('email', $email)->first();
    }
}
