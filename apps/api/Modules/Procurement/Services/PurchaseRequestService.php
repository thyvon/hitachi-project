<?php

namespace Modules\Procurement\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Procurement\Models\PurchaseRequest;
use Modules\Procurement\Models\PurchaseRequestLine;

/**
 * Owns every write on a purchase request: the server-generated `PR-HEC###`
 * code, the line list with derived amounts, the header total, and the
 * draft → cancelled lifecycle. Client-supplied code/status/totals are never
 * trusted; totals are recomputed here so the stored document is consistent.
 */
class PurchaseRequestService
{
    /**
     * Allowed status moves for the manual status endpoint: only a draft may
     * be withdrawn. Every other transition belongs to the approval engine
     * (`ApprovalStatusChanged` → `SyncPurchaseRequestApprovalStatus`).
     *
     * @var array<string, array<int, string>>
     */
    private const TRANSITIONS = [
        PurchaseRequest::STATUS_DRAFT => [PurchaseRequest::STATUS_CANCELLED],
        PurchaseRequest::STATUS_CANCELLED => [],
    ];

    /**
     * @param  array<string, mixed>  $data  from purchaseRequestData()
     */
    public function create(array $data, User $user): PurchaseRequest
    {
        return $this->withCodeRetry(function () use ($data, $user): PurchaseRequest {
            return DB::transaction(function () use ($data, $user): PurchaseRequest {
                $purchaseRequest = PurchaseRequest::create([
                    'code' => PurchaseRequest::nextCode(),
                    'status' => PurchaseRequest::STATUS_DRAFT,
                    'pr_date' => $data['pr_date'],
                    'vendor_type' => $data['vendor_type'],
                    'project_name' => $data['project_name'] ?? null,
                    'delivery_date' => $data['delivery_date'] ?? null,
                    'delivery_place' => $data['delivery_place'] ?? null,
                    'department' => $data['department'],
                    'including_vat' => (bool) ($data['including_vat'] ?? false),
                    'total_amount' => 0,
                    'remark' => $data['remark'] ?? null,
                    'requested_by' => $user->getKey(),
                    'created_by' => $user->getKey(),
                    'updated_by' => $user->getKey(),
                ]);

                $this->syncLines($purchaseRequest, $data, $user);

                return $purchaseRequest->refresh();
            });
        });
    }

    /**
     * @param  array<string, mixed>  $data  from purchaseRequestData()
     */
    public function update(PurchaseRequest $purchaseRequest, array $data, User $user): PurchaseRequest
    {
        $this->ensureEditable($purchaseRequest);

        return DB::transaction(function () use ($purchaseRequest, $data, $user): PurchaseRequest {
            $purchaseRequest->update([
                'pr_date' => $data['pr_date'],
                'vendor_type' => $data['vendor_type'],
                'project_name' => $data['project_name'] ?? null,
                'delivery_date' => $data['delivery_date'] ?? null,
                'delivery_place' => $data['delivery_place'] ?? null,
                'department' => $data['department'],
                'including_vat' => (bool) ($data['including_vat'] ?? false),
                'remark' => $data['remark'] ?? null,
                'updated_by' => $user->getKey(),
            ]);

            // Wholesale replace: forceDelete so re-entered lines never collide
            // with soft-deleted rows on a future unique index.
            $purchaseRequest->lines()->forceDelete();

            $this->syncLines($purchaseRequest, $data, $user);

            return $purchaseRequest->refresh();
        });
    }

    public function changeStatus(PurchaseRequest $purchaseRequest, string $status, User $user): PurchaseRequest
    {
        $allowed = self::TRANSITIONS[$purchaseRequest->status] ?? [];

        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "A purchase request with status '{$purchaseRequest->status}' cannot move to '{$status}'.",
            ]);
        }

        $purchaseRequest->update([
            'status' => $status,
            'updated_by' => $user->getKey(),
        ]);

        return $purchaseRequest->refresh();
    }

    public function ensureEditable(PurchaseRequest $purchaseRequest): void
    {
        if ($purchaseRequest->status !== PurchaseRequest::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => "A purchase request with status '{$purchaseRequest->status}' cannot be modified.",
            ]);
        }
    }

    public function ensureDeletable(PurchaseRequest $purchaseRequest): void
    {
        if ($purchaseRequest->status !== PurchaseRequest::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => "Only a draft purchase request can be deleted, this one is '{$purchaseRequest->status}'.",
            ]);
        }
    }

    /**
     * Rewrite the line list and recompute the header total from qty × price_unit.
     * Lines are bulk-inserted (one statement) so large grids stay cheap.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncLines(PurchaseRequest $purchaseRequest, array $data, User $user): void
    {
        $now = now();
        $total = 0.0;
        $rows = [];

        foreach (array_values($data['lines']) as $position => $line) {
            $qty = (float) $line['qty'];
            $priceUnit = (float) $line['price_unit'];
            $amount = round($qty * $priceUnit, 2);
            $total += $amount;

            $rows[] = [
                'id' => (string) Str::ulid(),
                'purchase_request_id' => $purchaseRequest->getKey(),
                'position' => $position,
                'code' => $line['code'] ?? null,
                'description' => $line['description'],
                'uom' => $line['uom'] ?? null,
                'currency' => $line['currency'] ?? 'USD',
                'qty' => $qty,
                'price_unit' => $priceUnit,
                'amount' => $amount,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            PurchaseRequestLine::insert($rows);
        }

        $purchaseRequest->update([
            'total_amount' => round($total, 2),
            'updated_by' => $user->getKey(),
        ]);
    }

    /**
     * Concurrent creates can race on `nextCode()`; unique `code` is the
     * authority — retry a few times with a fresh sequence before failing.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function withCodeRetry(callable $callback): mixed
    {
        $attempts = 0;

        while (true) {
            try {
                return $callback();
            } catch (UniqueConstraintViolationException $exception) {
                $attempts++;

                if ($attempts >= 3 || ! str_contains($exception->getMessage(), 'code')) {
                    throw $exception;
                }
            }
        }
    }
}
