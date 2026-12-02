"use client";

import { SupplierEvaluationDetail } from "./supplier-evaluation-detail";

export function SupplierEvaluationDetailPage({
  supplierEvaluationId,
}: {
  supplierEvaluationId: string;
}) {
  return (
    <div className="min-w-0">
      <SupplierEvaluationDetail supplierEvaluationId={supplierEvaluationId} />
    </div>
  );
}
