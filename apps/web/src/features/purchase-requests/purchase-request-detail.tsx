"use client";

import { useState, type ReactNode } from "react";
import { useRouter } from "next/navigation";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import { toast } from "sonner";
import { ArrowLeft, Ban, Pencil, Printer, Trash2 } from "lucide-react";
import { unwrap, withAuth } from "@/lib/api-client";
import { formatDate, formatDateTime, formatMoney } from "@/lib/utils";
import type { PurchaseRequestResource } from "@/lib/api/model";
import {
  getProcurementPurchaseRequestsPrintUrl,
  procurementPurchaseRequestsDestroy,
  procurementPurchaseRequestsShow,
  procurementPurchaseRequestsStatus,
} from "@/lib/api/purchase-request/purchase-request";
import { Button } from "@/components/ui/button";
import { PagePreloader } from "@/components/layout/page-preloader";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Label } from "@/components/ui/label";
import { LineItemsTable } from "@/components/line-items-table";
import {
  PURCHASE_REQUEST_SUBJECT,
  fetchApprovalRounds,
  type ApprovalRequestView,
} from "@/features/approvals/approval-types";
import { ApprovalTimeline } from "@/features/approvals/components/approval-timeline";
import { useMe } from "@/hooks/use-me";
import { usePrintPreview } from "@/hooks/use-print-preview";
import { PurchaseRequestStatusBadge } from "./components/purchase-request-status-badge";
import { CancelPurchaseRequestDialog } from "./components/cancel-purchase-request-dialog";
import { DeletePurchaseRequestDialog } from "./components/delete-purchase-request-dialog";

function MetaRow({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="flex items-start gap-2">
      <Label className="w-36 shrink-0 text-left text-muted-foreground after:ml-1 after:content-[':']">
        {label}
      </Label>
      <span className="min-w-0 break-words text-sm">{value}</span>
    </div>
  );
}

type FormTranslator = (key: string) => string;

function departmentLabel(t: FormTranslator, value: string): string {
  switch (value) {
    case "manage":
      return t("deptManage");
    case "service":
      return t("deptService");
    case "install":
      return t("deptInstall");
    case "sale":
      return t("deptSale");
    default:
      return value;
  }
}

export function PurchaseRequestDetail({
  purchaseRequestId,
  embedded = false,
}: {
  purchaseRequestId: string;
  /** Inside the approval detail page: content only, no page chrome. */
  embedded?: boolean;
}) {
  const router = useRouter();
  const tf = useTranslations("purchaseRequests.form");
  const tt = useTranslations("purchaseRequests.table");
  const tnav = useTranslations("nav");
  const tb = useTranslations("breadcrumb");
  const ta = useTranslations("approvals.form");
  const meQuery = useMe();
  const qc = useQueryClient();
  const print = usePrintPreview();
  const [cancelOpen, setCancelOpen] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);

  const showQuery = useQuery({
    queryKey: ["purchaseRequests", "detail", purchaseRequestId],
    queryFn: async (): Promise<PurchaseRequestResource> =>
      unwrap(await procurementPurchaseRequestsShow(purchaseRequestId, withAuth())),
  });

  // Shared key/queryFn with purchase-request-form and approval-detail: every
  // approval round for this request, newest first.
  const roundsQuery = useQuery({
    queryKey: [
      "approvals",
      "requests",
      "subject",
      PURCHASE_REQUEST_SUBJECT,
      purchaseRequestId,
    ],
    queryFn: (): Promise<ApprovalRequestView[]> =>
      fetchApprovalRounds(PURCHASE_REQUEST_SUBJECT, purchaseRequestId),
  });

  const cancelMutation = useMutation({
    mutationFn: async (id: string) =>
      unwrap(
        await procurementPurchaseRequestsStatus(id, { status: "cancelled" }, withAuth()),
      ),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["purchaseRequests"] });
      setCancelOpen(false);
    },
  });

  const deleteMutation = useMutation({
    mutationFn: async (id: string) =>
      unwrap(await procurementPurchaseRequestsDestroy(id, withAuth())),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["purchaseRequests"] });
      setDeleteOpen(false);
      toast.success(tt("deleted"));
      router.push("/purchase-requests");
    },
  });

  if (showQuery.isPending) {
    return <PagePreloader />;
  }

  if (showQuery.isError || !showQuery.data) {
    if (embedded) {
      return <p className="text-sm text-destructive">{tt("loadFailed")}</p>;
    }

    return (
      <div className="mt-1 min-w-0 space-y-4">
        <Button
          variant="outline"
          onClick={() => router.push("/purchase-requests")}
        >
          {tf("back")}
        </Button>
        <p className="text-sm text-destructive">{tt("loadFailed")}</p>
      </div>
    );
  }

  const purchaseRequest = showQuery.data;
  const status = purchaseRequest.status;
  const permissions = (meQuery.data?.permissions ?? []) as string[];
  const canManage = permissions.includes("purchase-requests.manage");
  const isOwner =
    purchaseRequest.createdById != null &&
    meQuery.data != null &&
    Number(purchaseRequest.createdById) === meQuery.data.id;
  const canAct = canManage && isOwner;
  const canEdit = canAct && status === "draft";
  const canCancel = canAct && status === "draft";
  const canDelete = canAct && status === "draft";
  const rounds = roundsQuery.data ?? [];
  const approvalRequest = rounds[0] ?? null;

  const banner =
    status === "in_review" ? (
      <div className="rounded-lg border border-border bg-muted/40 px-3 py-2 text-sm">
        {ta("inReview")}
      </div>
    ) : status === "rejected" ? (
      <div className="rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm">
        {ta("rejectedState")}
      </div>
    ) : status === "returned" ? (
      <div className="rounded-lg border border-border bg-muted/40 px-3 py-2 text-sm">
        {ta("returnedState")}
      </div>
    ) : null;

  return (
    <>
      <div
        className={
          embedded ? "min-w-0 space-y-6" : "mt-1 min-w-0 space-y-6"
        }
      >
        {embedded ? null : (
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="flex items-center gap-3">
              <Button
                variant="outline"
                size="icon"
                onClick={() => router.push("/purchase-requests")}
                aria-label={tf("back")}
              >
                <ArrowLeft />
              </Button>
              <div>
                <div className="flex items-center gap-2">
                  <h1 className="text-xl font-semibold tracking-tight">
                    {purchaseRequest.code}
                  </h1>
                  <PurchaseRequestStatusBadge status={status} />
                </div>
                <p className="text-sm text-muted-foreground">
                  {tnav("purchaseRequests")}
                </p>
              </div>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <Button
                variant="outline"
                onClick={() =>
                  print.open(
                    getProcurementPurchaseRequestsPrintUrl(purchaseRequest.id),
                    purchaseRequest.code,
                  )
                }
                disabled={print.isPending}
              >
                <Printer />
                {tt("print")}
              </Button>
              {canCancel ? (
                <Button variant="outline" onClick={() => setCancelOpen(true)}>
                  <Ban />
                  {tt("cancelDocument")}
                </Button>
              ) : null}
              {canDelete ? (
                <Button
                  variant="outline"
                  className="text-destructive hover:text-destructive"
                  onClick={() => setDeleteOpen(true)}
                >
                  <Trash2 />
                  {tt("deleteDocument")}
                </Button>
              ) : null}
              {canEdit ? (
                <Button
                  onClick={() =>
                    router.push(`/purchase-requests/${purchaseRequest.id}/edit`)
                  }
                >
                  <Pencil />
                  {tt("edit")}
                </Button>
              ) : null}
            </div>
          </div>
        )}

        {/* The approval page shows the in-review notice and the timeline
            itself; keep only document-specific banners when embedded. */}
        {embedded && status === "in_review" ? null : banner}

        <Card size="sm" className="min-w-0">
          <CardHeader>
            <CardTitle>{tb("details")}</CardTitle>
          </CardHeader>
          <CardContent className="min-w-0 space-y-3">
            <div className="grid grid-cols-1 gap-x-6 gap-y-3 md:grid-cols-2">
              <div className="space-y-3">
                <MetaRow
                  label={tf("code")}
                  value={<span className="font-mono">{purchaseRequest.code}</span>}
                />
                <MetaRow
                  label={tf("prDate")}
                  value={formatDate(purchaseRequest.prDate)}
                />
                <MetaRow
                  label={tf("vendorType")}
                  value={
                    purchaseRequest.vendorType === "sub_con"
                      ? tf("vendorSubCon")
                      : tf("vendorGeneral")
                  }
                />
                <MetaRow
                  label={tf("projectName")}
                  value={purchaseRequest.projectName || "—"}
                />
                <MetaRow
                  label={tf("department")}
                  value={departmentLabel(tf, purchaseRequest.department)}
                />
                <MetaRow
                  label={tf("includingVat")}
                  value={purchaseRequest.includingVat ? tf("yes") : tf("no")}
                />
              </div>
              <div className="space-y-3">
                <MetaRow
                  label={tf("deliveryDate")}
                  value={formatDate(purchaseRequest.deliveryDate)}
                />
                <MetaRow
                  label={tf("deliveryPlace")}
                  value={purchaseRequest.deliveryPlace || "—"}
                />
                <MetaRow
                  label={tf("requestor")}
                  value={purchaseRequest.requestorName || "—"}
                />
                <MetaRow
                  label={tt("updatedAt")}
                  value={formatDateTime(purchaseRequest.updatedAt)}
                />
                <MetaRow
                  label={tt("createdBy")}
                  value={purchaseRequest.createdBy || "—"}
                />
                <MetaRow
                  label={tf("total")}
                  value={
                    <span className="tabular-nums">
                      {formatMoney(
                        Number(purchaseRequest.totalAmount ?? 0),
                        "USD",
                      )}
                    </span>
                  }
                />
              </div>
            </div>
          </CardContent>
        </Card>

        <Card size="sm" className="min-w-0">
          <CardHeader>
            <CardTitle>{tf("lines")}</CardTitle>
          </CardHeader>
          <CardContent className="min-w-0">
            <LineItemsTable
              columns={[
                {
                  key: "code",
                  label: tf("code"),
                  width: "w-32",
                  cell: (line) => (
                    <span className="flex h-8 items-center text-xs">
                      {line.code || "—"}
                    </span>
                  ),
                },
                {
                  key: "description",
                  label: tf("description"),
                  cell: (line) => (
                    <span
                      className="block truncate text-xs"
                      title={line.description}
                    >
                      {line.description}
                    </span>
                  ),
                },
                {
                  key: "uom",
                  label: tf("uom"),
                  width: "w-24",
                  cell: (line) => (
                    <span className="flex h-8 items-center text-xs">
                      {line.uom || "—"}
                    </span>
                  ),
                },
                {
                  key: "currency",
                  label: tf("currency"),
                  width: "w-24",
                  cell: (line) => (
                    <span className="flex h-8 items-center text-xs">
                      {line.currency}
                    </span>
                  ),
                },
                {
                  key: "qty",
                  label: tf("qty"),
                  width: "w-24",
                  align: "right",
                  cell: (line) => (
                    <span className="flex h-8 items-center justify-end text-xs tabular-nums">
                      {line.qty}
                    </span>
                  ),
                },
                {
                  key: "priceUnit",
                  label: tf("priceUnit"),
                  width: "w-32",
                  align: "right",
                  cell: (line) => (
                    <span className="flex h-8 items-center justify-end text-xs tabular-nums">
                      {formatMoney(line.priceUnit, line.currency)}
                    </span>
                  ),
                },
                {
                  key: "amount",
                  label: tf("amount"),
                  width: "w-32",
                  align: "right",
                  cell: (line) => (
                    <span className="flex h-8 items-center justify-end text-xs tabular-nums">
                      {formatMoney(line.amount, line.currency)}
                    </span>
                  ),
                },
              ]}
              rows={purchaseRequest.lines ?? []}
              rowKey={(line) => line.id}
              summary={[
                {
                  key: "total",
                  label: tf("total"),
                  value: formatMoney(
                    Number(purchaseRequest.totalAmount ?? 0),
                    "USD",
                  ),
                  strong: true,
                },
              ]}
            />

            <div className="mt-3">
              <MetaRow label={tf("remark")} value={purchaseRequest.remark || "—"} />
            </div>
          </CardContent>
        </Card>

        {embedded || !approvalRequest ? null : (
          <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-sm font-medium">{ta("reviewTitle")}</h2>
              <Button
                variant="outline"
                onClick={() => router.push(`/approvals/${approvalRequest.id}`)}
              >
                {ta("viewRequest")}
              </Button>
            </div>

            <ApprovalTimeline request={approvalRequest} rounds={rounds} />
          </div>
        )}
      </div>

      <CancelPurchaseRequestDialog
        open={cancelOpen}
        code={purchaseRequest.code}
        title={tt("cancelDocumentTitle")}
        pending={cancelMutation.isPending}
        onOpenChange={setCancelOpen}
        onConfirm={() => cancelMutation.mutate(purchaseRequest.id)}
      />
      <DeletePurchaseRequestDialog
        open={deleteOpen}
        code={purchaseRequest.code}
        title={tt("deleteDocumentTitle")}
        pending={deleteMutation.isPending}
        onOpenChange={setDeleteOpen}
        onConfirm={() => deleteMutation.mutate(purchaseRequest.id)}
      />
      {print.dialog}
    </>
  );
}
