<?php

namespace Modules\Procurement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Procurement\Http\Requests\IndexSupplierEvaluationsRequest;
use Modules\Procurement\Http\Requests\StoreSupplierEvaluationRequest;
use Modules\Procurement\Http\Requests\UpdateSupplierEvaluationRequest;
use Modules\Procurement\Http\Resources\SupplierEvaluationResource;
use Modules\Procurement\Models\SupplierEvaluation;
use Modules\Procurement\Repositories\SupplierEvaluationRepositoryInterface;
use Modules\Procurement\Services\SupplierEvaluationPrintService;
use Modules\Procurement\Services\SupplierEvaluationService;
use Spatie\LaravelPdf\PdfBuilder;

class SupplierEvaluationController extends Controller
{
    public function __construct(
        private readonly SupplierEvaluationRepositoryInterface $repo,
        private readonly SupplierEvaluationService $service,
        private readonly SupplierEvaluationPrintService $print,
    ) {}

    public function index(IndexSupplierEvaluationsRequest $request): JsonResponse
    {
        $this->authorize('viewAny', SupplierEvaluation::class);

        $paginator = $this->repo->filtered(
            $request->validated(),
            (int) $request->integer('per_page', 20),
            (int) $request->integer('page', 1),
        );

        return ApiResponse::success(
            SupplierEvaluationResource::collection($paginator->getCollection())->resolve($request),
            200,
            [
                'page' => $paginator->currentPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        );
    }

    public function store(StoreSupplierEvaluationRequest $request): JsonResponse
    {
        $this->authorize('create', SupplierEvaluation::class);

        /** @var User $user */
        $user = $request->user();

        $supplierEvaluation = $this->service->create($request->supplierEvaluationData(), $user);

        return ApiResponse::success(
            new SupplierEvaluationResource($this->detail($supplierEvaluation)),
            201,
        );
    }

    public function show(SupplierEvaluation $supplierEvaluation): SupplierEvaluationResource
    {
        $this->authorize('view', $supplierEvaluation);

        return new SupplierEvaluationResource($this->detail($supplierEvaluation));
    }

    public function update(UpdateSupplierEvaluationRequest $request, SupplierEvaluation $supplierEvaluation): SupplierEvaluationResource
    {
        $this->authorize('update', $supplierEvaluation);

        /** @var User $user */
        $user = $request->user();

        $supplierEvaluation = $this->service->update($supplierEvaluation, $request->supplierEvaluationData(), $user);

        return new SupplierEvaluationResource($this->detail($supplierEvaluation));
    }

    public function print(SupplierEvaluation $supplierEvaluation): PdfBuilder
    {
        $this->authorize('view', $supplierEvaluation);

        return $this->print->forSupplierEvaluation($supplierEvaluation);
    }

    public function destroy(SupplierEvaluation $supplierEvaluation): JsonResponse
    {
        $this->authorize('delete', $supplierEvaluation);

        $this->service->ensureDeletable($supplierEvaluation);

        $this->repo->delete($supplierEvaluation);

        return ApiResponse::success(['deleted' => true]);
    }

    /**
     * Detail shape: ordered lines plus each supplier block with its cells.
     */
    private function detail(SupplierEvaluation $supplierEvaluation): SupplierEvaluation
    {
        return $this->repo->findWithDetail($supplierEvaluation->getKey())
            ?? $supplierEvaluation->load([
                'lines' => fn ($q) => $q->orderBy('position'),
                'quotations' => fn ($q) => $q->orderBy('position')->with([
                    'prices' => fn ($prices) => $prices->orderBy('supplier_evaluation_line_id'),
                ]),
                'creator:id,name',
            ]);
    }
}
