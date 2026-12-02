<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

interface UserRepositoryInterface
{
    public function find(string $id): ?User;

    /**
     * @return array<int, User>
     */
    public function all(): array;

    public function paginate(int $perPage = 20): CursorPaginator;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function filtered(array $filters, int $perPage = 20, int $page = 1): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Model $user, array $attributes): Model;

    public function delete(Model $user): bool;

    public function findByEmail(string $email): ?User;
}
