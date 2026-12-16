"use client";

import { useState, type ReactNode } from "react";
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
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Label } from "@/components/ui/label";
import { useMe } from "@/hooks/use-me";
import { usePrintPreview } from "@/hooks/use-print-preview";
import { SupplierEvaluationStatusBadge } from "./components/supplier-evaluation-status-badge";
import { SupplierEvaluationDetailSkeleton } from "./components/supplier-evaluation-detail-skeleton";
import { SupplierEvaluationMatrixReadOnly } from "./components/supplier-evaluation-matrix-readonly";
import { DeleteSupplierEvaluationDialog } from "./components/delete-supplier-evaluation-dialog";

function MetaRow({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div className="flex items-start gap-2">
      <Label className="w-36 shrink-0 text-left text-xs text-muted-foreground after:ml-1 after:content-[':']">
        {label}
      </Label>
      <span className="min-w-0 break-words text-xs">{value}</span>
    </div>
  );
}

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
  const tb = useTranslations("breadcrumb");
  const meQuery = useMe();
  const qc = useQueryClient();
  const print = usePrintPreview();
  const [deleteOpen, setDeleteOpen] = useState(false);

  const showQuery = useQuery({
    queryKey: ["supplierEvaluations", "detail", supplierEvaluationId],
    queryFn: async (): Promise<SupplierEvaluationResource> =>
      unwrap(await procurementSupplierEvaluationsShow(supplierEvaluationId, withAuth())),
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
    return <SupplierEvaluationDetailSkeleton />;
  }

  if (showQuery.isError || !showQuery.data) {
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
            <div className="flex flex-wrap items-center gap-2">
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
        )}

        <Card size="sm" className="min-w-0">
          <CardHeader>
            <CardTitle className="text-xs">{tb("details")}</CardTitle>
          </CardHeader>
          <CardContent className="min-w-0 space-y-3">
            <div className="grid grid-cols-1 gap-x-6 gap-y-3 md:grid-cols-2">
              <div className="space-y-3">
                <MetaRow
                  label={tf("code")}
                  value={<span className="font-mono">{evaluation.code}</span>}
                />
                <MetaRow label={tf("subject")} value={evaluation.subject || "—"} />
                <MetaRow
                  label={tf("evaluationDate")}
                  value={formatDate(evaluation.evaluationDate)}
                />
                <MetaRow
                  label={tf("recommended")}
                  value={recommended?.supplierName || "—"}
                />
              </div>
              <div className="space-y-3">
                <MetaRow
                  label={tf("awardedTotal")}
                  value={
                    <span className="tabular-nums">
                      {formatMoney(Number(evaluation.awardedTotal ?? 0), "USD")}
                    </span>
                  }
                />
                <MetaRow
                  label={tt("updatedAt")}
                  value={formatDateTime(evaluation.updatedAt)}
                />
                <MetaRow
                  label={tt("createdBy")}
                  value={evaluation.createdBy || "—"}
                />
              </div>
            </div>
          </CardContent>
        </Card>

        <Card size="sm" className="min-w-0">
          <CardHeader>
            <CardTitle className="text-xs">{tf("matrix")}</CardTitle>
          </CardHeader>
          <CardContent className="min-w-0">
            <SupplierEvaluationMatrixReadOnly evaluation={evaluation} />
          </CardContent>
        </Card>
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
