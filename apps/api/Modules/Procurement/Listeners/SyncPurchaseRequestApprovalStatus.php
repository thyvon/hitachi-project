<?php

namespace Modules\Procurement\Listeners;

use App\Events\ApprovalStatusChanged;
use Modules\Procurement\Models\PurchaseRequest;

/**
 * Translates approval-engine status changes into the purchase request's own
 * status vocabulary. The engine never writes subject tables — this listener
 * is the single bridge, running synchronously inside the approval transaction.
 */
class SyncPurchaseRequestApprovalStatus
{
    public function handle(ApprovalStatusChanged $event): void
    {
        if ($event->subjectType !== 'purchase_request') {
            return;
        }

        $status = match ($event->status) {
            'pending' => PurchaseRequest::STATUS_IN_REVIEW,
            'approved' => PurchaseRequest::STATUS_APPROVED,
            'rejected' => PurchaseRequest::STATUS_REJECTED,
            'returned', 'cancelled' => PurchaseRequest::STATUS_DRAFT,
            default => null,
        };

        if ($status === null) {
            return;
        }

        PurchaseRequest::query()
            ->whereKey($event->subjectId)
            ->update([
                'status' => $status,
                'updated_by' => $event->actedBy,
            ]);
    }
}
