import { SupplierEvaluationDetailPage } from "@/features/supplier-evaluations/supplier-evaluation-detail-page"

export const instant = false

export default async function Page({
  params,
}: {
  params: Promise<{ id: string }>
}) {
  const { id } = await params
  return <SupplierEvaluationDetailPage supplierEvaluationId={id} />
}
