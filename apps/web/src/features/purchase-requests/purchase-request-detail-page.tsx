"use client";

import { PurchaseRequestDetail } from "./purchase-request-detail";

export function PurchaseRequestDetailPage({
  purchaseRequestId,
}: {
  purchaseRequestId: string;
}) {
  return (
    <div className="min-w-0">
      <PurchaseRequestDetail purchaseRequestId={purchaseRequestId} />
    </div>
  );
}
