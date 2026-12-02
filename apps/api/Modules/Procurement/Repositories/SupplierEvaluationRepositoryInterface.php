<?php

namespace Modules\Procurement\Repositories;

use App\Support\Repository\RepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Procurement\Models\SupplierEvaluation;

interface SupplierEvaluationRepositoryInterface extends RepositoryInterface
{
    /**
     * Lean, offset-paginated listing: header + creator only (no children) so
     * the index stays O(page) at scale.
     *
     * @param  array{search?: string, status?: string}  $filters
     */
    public function filtered(array $filters, int $perPage = 20, int $page = 1): LengthAwarePaginator;

    /**
     * Single row with ordered lines, quotations and their cells for detail
     * and print responses.
     */
    public function findWithDetail(string $id): ?SupplierEvaluation;

    /**
     * Same relation shape applied to a model that is already in hand (the
     * detail response's fallback when the by-id lookup comes back empty).
     */
    public function withDetail(SupplierEvaluation $supplierEvaluation): SupplierEvaluation;
}
