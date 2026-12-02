<?php

namespace Modules\Procurement\Repositories;

use App\Support\Repository\BaseRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Procurement\Models\SupplierEvaluation;

/**
 * @extends BaseRepository<SupplierEvaluation>
 */
class SupplierEvaluationRepository extends BaseRepository implements SupplierEvaluationRepositoryInterface
{
    public function __construct(SupplierEvaluation $model)
    {
        parent::__construct($model);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function filtered(array $filters, int $perPage = 20, int $page = 1): LengthAwarePaginator
    {
        $query = $this->query()
            ->select([
                'id',
                'code',
                'status',
                'subject',
                'evaluation_date',
                'note',
                'recommended_quotation_id',
                'awarded_total',
                'created_by',
                'updated_by',
                'created_at',
                'updated_at',
            ])
            ->with(['creator:id,name']);

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->search($search);
        }

        $status = $filters['status'] ?? null;
        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        return $query
            ->orderByDesc('code')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function findWithDetail(string $id): ?SupplierEvaluation
    {
        /** @var SupplierEvaluation|null */
        return $this->query()
            ->with([
                'lines' => fn ($q) => $q->orderBy('position'),
                'quotations' => fn ($q) => $q->orderBy('position')->with([
                    'prices' => fn ($prices) => $prices->orderBy('supplier_evaluation_line_id'),
                ]),
                'creator:id,name',
            ])
            ->find($id);
    }

    /**
     * @return Builder<SupplierEvaluation>
     */
    protected function query(): Builder
    {
        return $this->model->newQuery();
    }
}
