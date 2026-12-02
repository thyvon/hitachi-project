import { PurchaseRequestDetailPage } from "@/features/purchase-requests/purchase-request-detail-page"

export const instant = false

export default async function Page({
  params,
}: {
  params: Promise<{ id: string }>
}) {
  const { id } = await params
  return <PurchaseRequestDetailPage purchaseRequestId={id} />
}
