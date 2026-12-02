<?php

namespace Modules\Procurement\Repositories;

use App\Support\Repository\BaseRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Procurement\Models\PurchaseRequest;

/**
 * @extends BaseRepository<PurchaseRequest>
 */
class PurchaseRequestRepository extends BaseRepository implements PurchaseRequestRepositoryInterface
{
    public function __construct(PurchaseRequest $model)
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
                'pr_date',
                'vendor_type',
                'project_name',
                'delivery_date',
                'delivery_place',
                'department',
                'including_vat',
                'total_amount',
                'remark',
                'requested_by',
                'created_by',
                'updated_by',
                'created_at',
                'updated_at',
            ])
            ->with(['requester:id,name', 'creator:id,name']);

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

    public function findWithDetail(string $id): ?PurchaseRequest
    {
        /** @var PurchaseRequest|null */
        return $this->query()
            ->with([
                'lines' => fn ($q) => $q->orderBy('position'),
                'requester:id,name',
                'creator:id,name',
            ])
            ->find($id);
    }

    /**
     * @return Builder<PurchaseRequest>
     */
    protected function query(): Builder
    {
        return $this->model->newQuery();
    }
}
