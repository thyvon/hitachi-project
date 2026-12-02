import { SupplierEvaluationFormPage } from "@/features/supplier-evaluations/supplier-evaluation-form-page"

export const instant = false

export default async function Page({
  params,
}: {
  params: Promise<{ id: string }>
}) {
  const { id } = await params
  return <SupplierEvaluationFormPage supplierEvaluationId={id} />
}
