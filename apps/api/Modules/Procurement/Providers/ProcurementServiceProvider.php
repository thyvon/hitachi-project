<?php

namespace Modules\Procurement\Providers;

use App\Events\ApprovalStatusChanged;
use App\Models\User;
use App\Services\ApprovalSubjectRegistry;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Modules\Procurement\Listeners\SyncPurchaseRequestApprovalStatus;
use Modules\Procurement\Models\PurchaseRequest;
use Modules\Procurement\Models\PurchaseRequestLine;
use Modules\Procurement\Policies\PurchaseRequestPolicy;
use Modules\Procurement\Repositories\PurchaseRequestRepository;
use Modules\Procurement\Repositories\PurchaseRequestRepositoryInterface;
use Nwidart\Modules\Support\ModuleServiceProvider;

class ProcurementServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Procurement';

    protected string $nameLower = 'procurement';

    /**
     * @var array<int, class-string>
     */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        $this->registerBindings();
        $this->registerPolicies();
        $this->registerApprovalSubject();
        $this->registerApprovalListener();
    }

    private function registerBindings(): void
    {
        $this->app->bind(
            PurchaseRequestRepositoryInterface::class,
            fn () => new PurchaseRequestRepository(new PurchaseRequest),
        );
    }

    private function registerPolicies(): void
    {
        Gate::policy(PurchaseRequest::class, PurchaseRequestPolicy::class);
    }

    /**
     * Registration inversion: core never imports a module (deptrac `App: []`),
     * so this module registers its own subject definition with the engine.
     * Adding a document type to approvals = one registration like this.
     */
    private function registerApprovalSubject(): void
    {
        ApprovalSubjectRegistry::register('purchase_request', [
            'model' => PurchaseRequest::class,
            'amount_column' => 'total_amount',
            'code_column' => 'code',
            'permission' => 'purchase-requests.manage',
            'submittable_statuses' => [PurchaseRequest::STATUS_DRAFT, PurchaseRequest::STATUS_RETURNED],
            'label' => 'Purchase Request',
            'snapshot' => fn (PurchaseRequest $purchaseRequest): array => [
                'code' => $purchaseRequest->code,
                'status' => $purchaseRequest->status,
                'prDate' => $purchaseRequest->pr_date?->format('Y-m-d'),
                'department' => $purchaseRequest->department,
                'vendorType' => $purchaseRequest->vendor_type,
                'projectName' => $purchaseRequest->project_name,
                'deliveryDate' => $purchaseRequest->delivery_date?->format('Y-m-d'),
                'deliveryPlace' => $purchaseRequest->delivery_place,
                'includingVat' => (bool) $purchaseRequest->including_vat,
                'totalAmount' => number_format((float) $purchaseRequest->total_amount, 2, '.', ''),
                'remark' => $purchaseRequest->remark,
                'requestedBy' => User::query()->find($purchaseRequest->requested_by)?->name
                    ?? User::query()->find($purchaseRequest->created_by)?->name,
                'lines' => $purchaseRequest->lines()
                    ->orderBy('position')
                    ->get()
                    ->map(fn (PurchaseRequestLine $line): array => [
                        'code' => $line->code,
                        'description' => $line->description,
                        'currency' => $line->currency,
                        'qty' => (float) $line->qty,
                        'priceUnit' => number_format((float) $line->price_unit, 2, '.', ''),
                        'amount' => number_format((float) $line->amount, 2, '.', ''),
                    ])
                    ->values()
                    ->all(),
            ],
        ]);
    }

    private function registerApprovalListener(): void
    {
        Event::listen(ApprovalStatusChanged::class, SyncPurchaseRequestApprovalStatus::class);
    }
}
