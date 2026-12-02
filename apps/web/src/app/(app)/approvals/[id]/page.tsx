import { ApprovalDetail } from "@/features/approvals/approval-detail"

export const instant = false

export default async function Page({
  params,
}: {
  params: Promise<{ id: string }>
}) {
  const { id } = await params
  return <ApprovalDetail requestId={id} />
}
