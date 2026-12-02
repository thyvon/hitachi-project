"use client";

import { useRouter } from "next/navigation";
import { SupplierEvaluationForm } from "./supplier-evaluation-form";

export function SupplierEvaluationFormPage({
  supplierEvaluationId,
}: {
  supplierEvaluationId?: string;
}) {
  const router = useRouter();

  return (
    <div className="min-w-0">
      <SupplierEvaluationForm
        supplierEvaluationId={supplierEvaluationId}
        onBack={() => router.push("/supplier-evaluations")}
      />
    </div>
  );
}
