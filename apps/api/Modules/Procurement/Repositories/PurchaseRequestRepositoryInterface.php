<?php

namespace Modules\Procurement\Repositories;

use App\Support\Repository\RepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Procurement\Models\PurchaseRequest;

interface PurchaseRequestRepositoryInterface extends RepositoryInterface
{
    /**
     * Lean, offset-paginated listing: header + requester only (no lines) so
     * the index stays O(page) at scale.
     *
     * @param  array{search?: string, status?: string}  $filters
     */
    public function filtered(array $filters, int $perPage = 20, int $page = 1): LengthAwarePaginator;

    /**
     * Single row with lines + requester for detail responses.
     */
    public function findWithDetail(string $id): ?PurchaseRequest;
}
