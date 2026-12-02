"use client";

import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import { ArrowLeft, Save } from "lucide-react";
import {
  procurementSupplierEvaluationsShow,
  procurementSupplierEvaluationsStore,
  procurementSupplierEvaluationsUpdate,
} from "@/lib/api/supplier-evaluation/supplier-evaluation";
import type {
  StoreSupplierEvaluationRequest,
  SupplierEvaluationResource,
} from "@/lib/api/model";
import { unwrap, withAuth } from "@/lib/api-client";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { RequiredMark } from "@/components/required-mark";
import { Textarea } from "@/components/ui/textarea";
import { DatePicker } from "@/components/ui/date-picker";
import { formatMoney } from "@/lib/utils";
import { useMe } from "@/hooks/use-me";
import { SubmitApprovalPanel } from "@/features/approvals/components/submit-approval-panel";
import { useApprovalSubmit } from "@/features/approvals/use-approval-submit";
import { SUPPLIER_EVALUATION_SUBJECT } from "@/features/approvals/approval-types";
import { SupplierEvaluationFormSkeleton } from "./components/supplier-evaluation-form-skeleton";
import {
  SupplierEvaluationMatrix,
  type SupplierMatrixValue,
} from "./components/supplier-evaluation-matrix";
import {
  EMPTY_LINE,
  EMPTY_SUPPLIER,
  alignPrices,
  fieldLabelClass,
  hasLineError,
  hasSupplierError,
  supplierTotal,
  toDate,
  toDateInput,
  toNumber,
  type LineForm,
  type SupplierForm,
} from "./supplier-evaluation-helpers";

type SupplierEvaluationFormValue = {
  subject: string;
  evaluationDate: Date | undefined;
  note: string;
} & SupplierMatrixValue;

const EMPTY_FORM: SupplierEvaluationFormValue = {
  subject: "",
  evaluationDate: undefined,
  note: "",
  lines: [{ ...EMPTY_LINE }],
  suppliers: [{ ...EMPTY_SUPPLIER }, { ...EMPTY_SUPPLIER }],
  prices: [[""], [""]],
  recommendedIndex: null,
};

function toForm(
  resource?: SupplierEvaluationResource | null
): SupplierEvaluationFormValue {
  if (!resource) return structuredClone(EMPTY_FORM);

  const sourceLines = resource.lines ?? [];
  const lines: LineForm[] = sourceLines.map((line) => ({
    description: line.description,
    qty: String(line.qty),
    remark: line.remark ?? "",
  }));
  const quotations = [...(resource.quotations ?? [])].sort(
    (a, b) => a.position - b.position
  );
  const suppliers: SupplierForm[] = quotations.map((quotation) => ({
    supplierName: quotation.supplierName,
    paymentTerms: quotation.paymentTerms ?? "",
  }));
  const prices = quotations.map((quotation) =>
    sourceLines.map((line) => {
      const cell = quotation.prices?.find((price) => price.lineId === line.id);
      return cell ? String(cell.unitPrice) : "";
    })
  );
  const recommendedIndex = quotations.findIndex(
    (quotation) => quotation.id === resource.recommendedQuotationId
  );

  return {
    subject: resource.subject,
    evaluationDate: toDate(resource.evaluationDate),
    note: resource.note ?? "",
    lines: lines.length > 0 ? lines : [{ ...EMPTY_LINE }],
    suppliers:
      suppliers.length >= 2
        ? suppliers
        : [
            ...suppliers,
            { ...EMPTY_SUPPLIER },
            { ...EMPTY_SUPPLIER },
          ].slice(0, 2),
    prices: alignPrices(
      prices,
      Math.max(suppliers.length, 2),
      Math.max(lines.length, 1)
    ),
    recommendedIndex: recommendedIndex >= 0 ? recommendedIndex : null,
  };
}

interface SupplierEvaluationFormProps {
  supplierEvaluationId?: string;
  onBack: () => void;
}

export function SupplierEvaluationForm({
  supplierEvaluationId,
  onBack,
}: SupplierEvaluationFormProps) {
  const t = useTranslations("supplierEvaluations.form");
  const tt = useTranslations("supplierEvaluations.table");
  const td = useTranslations("breadcrumb");
  const meQuery = useMe();
  const isEdit = Boolean(supplierEvaluationId);
  const [form, setForm] = useState<SupplierEvaluationFormValue>(() => ({
    ...toForm(null),
    evaluationDate: new Date(),
  }));
  const [hydratedId, setHydratedId] = useState<string | null>(null);

  const showQuery = useQuery({
    queryKey: ["supplierEvaluations", "detail", supplierEvaluationId],
    queryFn: async (): Promise<SupplierEvaluationResource> =>
      unwrap(
        await procurementSupplierEvaluationsShow(
          supplierEvaluationId!,
          withAuth()
        )
      ),
    enabled: isEdit,
  });

  const permissions = (meQuery.data?.permissions ?? []) as string[];
  const canManage = permissions.includes("supplier-evaluations.manage");
  const status = showQuery.data?.status ?? null;
  const isOwner =
    !isEdit ||
    (showQuery.data != null &&
      meQuery.data != null &&
      Number(showQuery.data.createdById) === meQuery.data.id);
  const locked = !canManage || (isEdit && (status !== "draft" || !isOwner));

  const patch = (changes: Partial<SupplierEvaluationFormValue>) =>
    setForm((current) => ({ ...current, ...changes }));

  const patchMatrix = (
    next:
      | SupplierMatrixValue
      | ((prev: SupplierMatrixValue) => SupplierMatrixValue)
  ) =>
    setForm((current) =>
      typeof next === "function" ? { ...current, ...next(current) } : { ...current, ...next }
    );

  const qtyList = form.lines.map((line) => line.qty);
  const lineCount = form.lines.length;
  const supplierTotals = form.suppliers.map((_, index) =>
    supplierTotal(qtyList, form.prices[index] ?? [], lineCount)
  );
  const awardedTotal =
    form.recommendedIndex !== null
      ? (supplierTotals[form.recommendedIndex] ?? 0)
      : 0;

  // UX-only gate: the API's 422 is the source of truth.
  const missingLines = form.lines.some(hasLineError);
  const missingSuppliers = form.suppliers.some(hasSupplierError);
  const missingCells = form.prices.some(
    (row) =>
      row.length !== lineCount ||
      row.some((cell) => cell.trim() === "" || toNumber(cell) < 0)
  );
  const canSave =
    form.subject.trim() !== "" &&
    !!form.evaluationDate &&
    form.lines.length > 0 &&
    !missingLines &&
    !missingSuppliers &&
    !missingCells;

  const save = async (): Promise<string> => {
    const payload: StoreSupplierEvaluationRequest = {
      subject: form.subject.trim(),
      evaluation_date: toDateInput(form.evaluationDate) ?? "",
      note: form.note.trim() || null,
      recommended_index: form.recommendedIndex,
      lines: form.lines.map((line) => ({
        description: line.description.trim(),
        qty: toNumber(line.qty),
        remark: line.remark.trim() || null,
      })),
      quotations: form.suppliers.map((supplier, index) => ({
        supplier_name: supplier.supplierName.trim(),
        payment_terms: supplier.paymentTerms.trim() || null,
        prices: form.lines.map((_, lineIndex) => ({
          unit_price: toNumber(form.prices[index]?.[lineIndex] ?? ""),
        })),
      })),
    };

    if (isEdit) {
      unwrap(
        await procurementSupplierEvaluationsUpdate(
          supplierEvaluationId!,
          payload,
          withAuth()
        )
      );
      return supplierEvaluationId!;
    }
    const created = unwrap<{ id: string }>(
      await procurementSupplierEvaluationsStore(payload, withAuth())
    );
    return created.id;
  };

  const approval = useApprovalSubmit({
    subjectType: SUPPLIER_EVALUATION_SUBJECT,
    isEdit,
    documentId: supplierEvaluationId ?? null,
    invalidateKey: ["supplierEvaluations"],
    createEditPath: (id) => `/supplier-evaluations/${id}`,
    createdMessage: t("created"),
    updatedMessage: t("updated"),
    canSave,
    save,
    snapshot: JSON.stringify(form),
    amount: awardedTotal,
  });

  if (isEdit && showQuery.data && hydratedId !== showQuery.data.id) {
    setHydratedId(showQuery.data.id);
    const nextForm = toForm(showQuery.data);
    setForm(nextForm);
    approval.markClean(JSON.stringify(nextForm));
  }

  if (isEdit && showQuery.isPending) {
    return <SupplierEvaluationFormSkeleton />;
  }

  if (isEdit && showQuery.isError) {
    return (
      <div className="mt-1 min-w-0 space-y-4">
        <Button variant="outline" onClick={onBack}>
          {t("back")}
        </Button>
        <p className="text-sm text-destructive">{tt("loadFailed")}</p>
      </div>
    );
  }

  return (
    <div className="mt-1 min-w-0 space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <Button
            variant="outline"
            size="icon"
            onClick={onBack}
            aria-label={t("back")}
          >
            <ArrowLeft />
          </Button>
          <div>
            <h1 className="text-xl font-semibold tracking-tight">
              {isEdit ? tt("editTitle") : tt("newTitle")}
            </h1>
            <p className="text-sm text-muted-foreground">
              {isEdit ? tt("editDescription") : tt("newDescription")}
            </p>
          </div>
        </div>
        {isEdit ? (
          <span className="font-mono text-sm text-muted-foreground">
            {showQuery.data?.code}
          </span>
        ) : null}
      </div>

      <fieldset disabled={locked} className="min-w-0 border-0 p-0">
        <Card size="sm" className="min-w-0">
          <CardHeader>
            <CardTitle>{td("details")}</CardTitle>
          </CardHeader>
          <CardContent className="min-w-0 space-y-3">
            <div className="flex items-center gap-2">
              <Label className={fieldLabelClass}>
                {t("subject")} <RequiredMark />
              </Label>
              <Input
                id="se-subject"
                value={form.subject}
                onChange={(e) => patch({ subject: e.target.value })}
                placeholder={t("subject")}
                className="flex-1"
              />
            </div>

            <div className="flex items-center gap-2">
              <Label className={fieldLabelClass}>
                {t("evaluationDate")} <RequiredMark />
              </Label>
              <DatePicker
                value={form.evaluationDate}
                onChange={(date) => patch({ evaluationDate: date })}
                placeholder={t("evaluationDate")}
                className="flex-1"
              />
            </div>

            <div className="flex items-center gap-2">
              <Label htmlFor="se-note" className={fieldLabelClass}>
                {t("note")}
              </Label>
              <Textarea
                id="se-note"
                value={form.note}
                onChange={(e) => patch({ note: e.target.value })}
                placeholder={t("note")}
                className="min-h-0 flex-1 rounded-none border-0 border-b border-border bg-transparent px-0 shadow-none resize-none focus-visible:ring-0"
                rows={1}
              />
            </div>
          </CardContent>
        </Card>

        <Card size="sm" className="mt-4 min-w-0">
          <CardHeader>
            <CardTitle>
              {t("matrix")} <RequiredMark />
            </CardTitle>
          </CardHeader>
          <CardContent className="min-w-0">
            <SupplierEvaluationMatrix
              value={{
                lines: form.lines,
                suppliers: form.suppliers,
                prices: form.prices,
                recommendedIndex: form.recommendedIndex,
              }}
              onChange={patchMatrix}
            />

            <div className="mt-3 flex items-center justify-between gap-2 border border-t-0 border-border bg-muted/20 p-2 text-xs">
              <span className="font-bold">{t("awardedTotal")}</span>
              <span className="font-semibold tabular-nums">
                {formatMoney(awardedTotal, "USD")}
              </span>
            </div>
          </CardContent>
        </Card>
      </fieldset>

      {locked ? null : (
        <SubmitApprovalPanel
          subjectType={SUPPLIER_EVALUATION_SUBJECT}
          subjectId={supplierEvaluationId ?? null}
          amount={approval.draftAmount}
          dirty={approval.isDirty}
          disabled={!canSave}
          prepareDocument={approval.prepareDocument}
          onAssigneesChange={approval.onAssigneesChange}
          actions={
            <>
              <Button
                variant="outline"
                onClick={onBack}
                disabled={approval.saving}
              >
                {t("back")}
              </Button>
              <Button
                onClick={approval.handleSave}
                disabled={approval.saving || !canSave}
              >
                <Save />
                <span>{approval.saving ? t("saving") : t("save")}</span>
              </Button>
            </>
          }
        />
      )}
    </div>
  );
}
