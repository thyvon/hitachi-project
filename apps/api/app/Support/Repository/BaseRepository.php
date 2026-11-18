<?php

namespace App\Support\Repository;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @template TModel of Model
 *
 * @implements RepositoryInterface
 */
abstract class BaseRepository implements RepositoryInterface
{
    /**
     * @param  TModel  $model
     */
    public function __construct(protected readonly Model $model) {}

    /**
     * @return Builder<TModel>
     */
    protected function query(): Builder
    {
        return $this->model->newQuery();
    }

    /**
     * @return TModel|null
     */
    public function find(string $id): ?Model
    {
        return $this->query()->find($id);
    }

    /**
     * @return array<int, TModel>
     */
    public function all(): array
    {
        return $this->query()->get()->all();
    }

    public function paginate(int $perPage = 20): CursorPaginator
    {
        return $this->query()->cursorPaginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    public function create(array $attributes): Model
    {
        $instance = $this->model->newInstance($attributes);
        $instance->save();

        return $instance;
    }

    /**
     * @param  TModel  $model
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    public function update(Model $model, array $attributes): Model
    {
        $model->fill($attributes)->save();

        return $model;
    }

    /**
     * @param  TModel  $model
     */
    public function delete(Model $model): bool
    {
        return (bool) $model->delete();
    }
}
