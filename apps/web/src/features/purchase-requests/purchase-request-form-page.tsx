"use client";

import { useRouter } from "next/navigation";
import { PurchaseRequestForm } from "./purchase-request-form";

export function PurchaseRequestFormPage({
  purchaseRequestId,
}: {
  purchaseRequestId?: string;
}) {
  const router = useRouter();

  return (
    <div className="min-w-0">
      <PurchaseRequestForm
        purchaseRequestId={purchaseRequestId}
        onBack={() => router.push("/purchase-requests")}
      />
    </div>
  );
}
