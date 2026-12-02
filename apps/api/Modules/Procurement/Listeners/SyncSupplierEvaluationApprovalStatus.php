<?php

namespace Modules\Procurement\Listeners;

use App\Events\ApprovalStatusChanged;
use Modules\Procurement\Models\SupplierEvaluation;

/**
 * Translates approval-engine status changes into the supplier evaluation's
 * own status vocabulary. The engine never writes subject tables — this
 * listener is the single bridge, running synchronously inside the approval
 * transaction.
 */
class SyncSupplierEvaluationApprovalStatus
{
    public function handle(ApprovalStatusChanged $event): void
    {
        if ($event->subjectType !== 'supplier_evaluation') {
            return;
        }

        $status = match ($event->status) {
            'pending' => SupplierEvaluation::STATUS_IN_REVIEW,
            'approved' => SupplierEvaluation::STATUS_APPROVED,
            'rejected' => SupplierEvaluation::STATUS_REJECTED,
            'returned', 'cancelled' => SupplierEvaluation::STATUS_DRAFT,
            default => null,
        };

        if ($status === null) {
            return;
        }

        SupplierEvaluation::query()
            ->whereKey($event->subjectId)
            ->update([
                'status' => $status,
                'updated_by' => $event->actedBy,
            ]);
    }
}
