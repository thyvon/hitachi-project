import { PurchaseRequestFormPage } from "@/features/purchase-requests/purchase-request-form-page"

export const instant = false

export default async function Page({
  params,
}: {
  params: Promise<{ id: string }>
}) {
  const { id } = await params
  return <PurchaseRequestFormPage purchaseRequestId={id} />
}
