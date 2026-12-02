<?php

namespace Modules\Procurement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Procurement\Http\Requests\IndexPurchaseRequestsRequest;
use Modules\Procurement\Http\Requests\StorePurchaseRequestRequest;
use Modules\Procurement\Http\Requests\UpdatePurchaseRequestRequest;
use Modules\Procurement\Http\Requests\UpdatePurchaseRequestStatusRequest;
use Modules\Procurement\Http\Resources\PurchaseRequestResource;
use Modules\Procurement\Models\PurchaseRequest;
use Modules\Procurement\Repositories\PurchaseRequestRepositoryInterface;
use Modules\Procurement\Services\PurchaseRequestPrintService;
use Modules\Procurement\Services\PurchaseRequestService;
use Spatie\LaravelPdf\PdfBuilder;

class PurchaseRequestController extends Controller
{
    public function __construct(
        private readonly PurchaseRequestRepositoryInterface $repo,
        private readonly PurchaseRequestService $service,
        private readonly PurchaseRequestPrintService $print,
    ) {}

    public function index(IndexPurchaseRequestsRequest $request): JsonResponse
    {
        $this->authorize('viewAny', PurchaseRequest::class);

        $paginator = $this->repo->filtered(
            $request->validated(),
            (int) $request->integer('per_page', 20),
            (int) $request->integer('page', 1),
        );

        return ApiResponse::success(
            PurchaseRequestResource::collection($paginator->getCollection())->resolve($request),
            200,
            [
                'page' => $paginator->currentPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        );
    }

    public function store(StorePurchaseRequestRequest $request): JsonResponse
    {
        $this->authorize('create', PurchaseRequest::class);

        /** @var User $user */
        $user = $request->user();

        $purchaseRequest = $this->service->create($request->purchaseRequestData(), $user);

        return ApiResponse::success(
            new PurchaseRequestResource($purchaseRequest->load([
                'lines' => fn ($q) => $q->orderBy('position'),
                'requester:id,name',
                'creator:id,name',
            ])),
            201,
        );
    }

    public function show(PurchaseRequest $purchaseRequest): PurchaseRequestResource
    {
        $this->authorize('view', $purchaseRequest);

        $detail = $this->repo->findWithDetail($purchaseRequest->getKey())
            ?? $purchaseRequest->load([
                'lines' => fn ($q) => $q->orderBy('position'),
                'requester:id,name',
                'creator:id,name',
            ]);

        return new PurchaseRequestResource($detail);
    }

    public function update(UpdatePurchaseRequestRequest $request, PurchaseRequest $purchaseRequest): PurchaseRequestResource
    {
        $this->authorize('update', $purchaseRequest);

        /** @var User $user */
        $user = $request->user();

        $purchaseRequest = $this->service->update($purchaseRequest, $request->purchaseRequestData(), $user);

        return new PurchaseRequestResource($purchaseRequest->load([
            'lines' => fn ($q) => $q->orderBy('position'),
            'requester:id,name',
            'creator:id,name',
        ]));
    }

    public function status(UpdatePurchaseRequestStatusRequest $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $this->authorize('update', $purchaseRequest);

        /** @var User $user */
        $user = $request->user();

        $purchaseRequest = $this->service->changeStatus(
            $purchaseRequest,
            (string) $request->validated('status'),
            $user,
        );

        return ApiResponse::success(new PurchaseRequestResource($purchaseRequest->load([
            'lines' => fn ($q) => $q->orderBy('position'),
            'requester:id,name',
            'creator:id,name',
        ])));
    }

    public function print(PurchaseRequest $purchaseRequest): PdfBuilder
    {
        $this->authorize('view', $purchaseRequest);

        return $this->print->forPurchaseRequest($purchaseRequest);
    }

    public function destroy(PurchaseRequest $purchaseRequest): JsonResponse
    {
        $this->authorize('delete', $purchaseRequest);

        $this->service->ensureDeletable($purchaseRequest);

        $this->repo->delete($purchaseRequest);

        return ApiResponse::success(['deleted' => true]);
    }
}
