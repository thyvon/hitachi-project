"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import { toast } from "sonner";
import { ArrowLeft, Pencil, Printer, Trash2 } from "lucide-react";
import { unwrap, withAuth } from "@/lib/api-client";
import { formatDate, formatDateTime, formatMoney } from "@/lib/utils";
import type { SupplierEvaluationResource } from "@/lib/api/model";
import {
  getProcurementSupplierEvaluationsPrintUrl,
  procurementSupplierEvaluationsDestroy,
  procurementSupplierEvaluationsShow,
} from "@/lib/api/supplier-evaluation/supplier-evaluation";
import { Button } from "@/components/ui/button";
import { PagePreloader } from "@/components/layout/page-preloader";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Label } from "@/components/ui/label";
import {
  SUPPLIER_EVALUATION_SUBJECT,
  fetchApprovalRounds,
  type ApprovalRequestView,
} from "@/features/approvals/approval-types";
import { ApprovalTimeline } from "@/features/approvals/components/approval-timeline";
import { useMe } from "@/hooks/use-me";
import { usePrintPreview } from "@/hooks/use-print-preview";
import { SupplierEvaluationStatusBadge } from "./components/supplier-evaluation-status-badge";
import { SupplierEvaluationMatrixReadOnly } from "./components/supplier-evaluation-matrix-readonly";
import { DeleteSupplierEvaluationDialog } from "./components/delete-supplier-evaluation-dialog";

export function SupplierEvaluationDetail({
  supplierEvaluationId,
  embedded = false,
}: {
  supplierEvaluationId: string;
  /** Inside the approval detail page: content only, no page chrome. */
  embedded?: boolean;
}) {
  const router = useRouter();
  const tf = useTranslations("supplierEvaluations.form");
  const tt = useTranslations("supplierEvaluations.table");
  const tnav = useTranslations("nav");
  const ta = useTranslations("approvals.form");
  const meQuery = useMe();
  const qc = useQueryClient();
  const print = usePrintPreview();
  const [deleteOpen, setDeleteOpen] = useState(false);

  const showQuery = useQuery({
    queryKey: ["supplierEvaluations", "detail", supplierEvaluationId],
    queryFn: async (): Promise<SupplierEvaluationResource> =>
      unwrap(await procurementSupplierEvaluationsShow(supplierEvaluationId, withAuth())),
  });

  // Shared key/queryFn with supplier-evaluation-form and approval-detail:
  // every approval round for this evaluation, newest first.
  const roundsQuery = useQuery({
    queryKey: [
      "approvals",
      "requests",
      "subject",
      SUPPLIER_EVALUATION_SUBJECT,
      supplierEvaluationId,
    ],
    queryFn: (): Promise<ApprovalRequestView[]> =>
      fetchApprovalRounds(SUPPLIER_EVALUATION_SUBJECT, supplierEvaluationId),
  });

  const deleteMutation = useMutation({
    mutationFn: async (id: string) =>
      unwrap(await procurementSupplierEvaluationsDestroy(id, withAuth())),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["supplierEvaluations"] });
      setDeleteOpen(false);
      toast.success(tt("deleted"));
      router.push("/supplier-evaluations");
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
          onClick={() => router.push("/supplier-evaluations")}
        >
          {tf("back")}
        </Button>
        <p className="text-sm text-destructive">{tt("loadFailed")}</p>
      </div>
    );
  }

  const evaluation = showQuery.data;
  const quotations = [...(evaluation.quotations ?? [])].sort(
    (a, b) => a.position - b.position,
  );
  const status = evaluation.status;
  const permissions = (meQuery.data?.permissions ?? []) as string[];
  const canManage = permissions.includes("supplier-evaluations.manage");
  const isOwner =
    evaluation.createdById != null &&
    meQuery.data != null &&
    Number(evaluation.createdById) === meQuery.data.id;
  const canAct = canManage && isOwner;
  const canEdit = canAct && status === "draft";
  const canDelete = canAct && status === "draft";

  const recommended = quotations.find(
    (quotation) => quotation.id === evaluation.recommendedQuotationId,
  );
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

  const matrixCard = (
    <Card size="sm" className="min-w-0 text-xs">
      <CardHeader>
        <CardTitle className="text-xs">{tf("title")}</CardTitle>
      </CardHeader>
      <CardContent className="min-w-0 space-y-3">
        <SupplierEvaluationMatrixReadOnly evaluation={evaluation} />

        <div className="space-y-3 border-t border-border pt-3">
          <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
            <div className="flex items-center gap-1">
              <Label className="text-left text-xs after:ml-1 after:content-[':']">
                {tf("code")}
              </Label>
              <p className="font-mono text-xs">{evaluation.code}</p>
            </div>
            <div className="flex items-center gap-1">
              <Label className="text-left text-xs after:ml-1 after:content-[':']">
                {tf("subject")}
              </Label>
              <p className="text-xs">{evaluation.subject || "—"}</p>
            </div>
            <div className="flex items-center gap-1">
              <Label className="text-left text-xs after:ml-1 after:content-[':']">
                {tf("evaluationDate")}
              </Label>
              <p className="text-xs tabular-nums">
                {formatDate(evaluation.evaluationDate)}
              </p>
            </div>
            <div className="flex items-center gap-1">
              <Label className="text-left text-xs after:ml-1 after:content-[':']">
                {tf("recommended")}
              </Label>
              <p className="text-xs">{recommended?.supplierName || "—"}</p>
            </div>
            <div className="flex items-center gap-1">
              <Label className="text-left text-xs after:ml-1 after:content-[':']">
                {tf("awardedTotal")}
              </Label>
              <p className="text-xs tabular-nums">
                {formatMoney(Number(evaluation.awardedTotal ?? 0), "USD")}
              </p>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
            <div className="flex items-center gap-1">
              <Label className="text-left text-xs after:ml-1 after:content-[':']">
                {tt("updatedAt")}
              </Label>
              <p className="text-xs tabular-nums">
                {formatDateTime(evaluation.updatedAt)}
              </p>
            </div>
            <div className="flex items-center gap-1">
              <Label className="text-left text-xs after:ml-1 after:content-[':']">
                {tt("createdBy")}
              </Label>
              <p className="text-xs">{evaluation.createdBy || "—"}</p>
            </div>
          </div>

          <div className="space-y-2">
            <Label className="text-left text-xs after:ml-1 after:content-[':']">
              {tf("note")}
            </Label>
            <p className="whitespace-pre-wrap text-xs">
              {evaluation.note || (
                <span className="text-muted-foreground">—</span>
              )}
            </p>
          </div>
        </div>
      </CardContent>
    </Card>
  );

  if (embedded) {
    // The approval page shows the in-review notice from its own pending
    // state; keep only document-specific banners here. Printing this view
    // happens through the approval page's backend PDF.
    return (
      <div className="min-w-0 space-y-4">
        {status === "in_review" ? null : banner}
        {matrixCard}
      </div>
    );
  }

  return (
    <>
      <div className="mt-1 min-w-0 space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-center gap-3">
            <Button
              variant="outline"
              size="icon"
              onClick={() => router.push("/supplier-evaluations")}
              aria-label={tf("back")}
            >
              <ArrowLeft />
            </Button>
            <div>
              <div className="flex items-center gap-2">
                <h1 className="text-xl font-semibold tracking-tight">
                  {evaluation.code}
                </h1>
                <SupplierEvaluationStatusBadge status={status} />
              </div>
              <p className="text-sm text-muted-foreground">
                {tnav("supplierEvaluations")}
              </p>
            </div>
          </div>
          <div className="flex items-center gap-2">
            <Button
              variant="outline"
              onClick={() =>
                print.open(
                  getProcurementSupplierEvaluationsPrintUrl(evaluation.id),
                  evaluation.code,
                )
              }
              disabled={print.isPending}
            >
              <Printer />
              {tt("print")}
            </Button>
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
                  router.push(`/supplier-evaluations/${evaluation.id}/edit`)
                }
              >
                <Pencil />
                {tt("edit")}
              </Button>
            ) : null}
          </div>
        </div>

        {banner}
        {matrixCard}

        {approvalRequest ? (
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
        ) : null}
      </div>

      <DeleteSupplierEvaluationDialog
        open={deleteOpen}
        code={evaluation.code}
        title={tt("deleteDocumentTitle")}
        pending={deleteMutation.isPending}
        onOpenChange={setDeleteOpen}
        onConfirm={() => deleteMutation.mutate(evaluation.id)}
      />
      {print.dialog}
    </>
  );
}
