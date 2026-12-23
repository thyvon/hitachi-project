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
  alignCells,
  awardedTotal,
  hasLineError,
  hasSupplierError,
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
  expressions: [[""], [""]],
  winners: [[false], [false]],
};

/** Colon-suffix field label — the sheet's toolbar and detail-page labels. */
const labelClass = "shrink-0 text-xs after:ml-1 after:content-[':']";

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
  const expressions = quotations.map((quotation) =>
    sourceLines.map((line) =>
      quotation.prices?.find((price) => price.lineId === line.id)?.expression ?? ""
    )
  );
  const winners = quotations.map((quotation) =>
    sourceLines.map((line) =>
      quotation.prices?.find((price) => price.lineId === line.id)?.isWinner ??
      false
    )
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
    prices: alignCells(
      prices,
      Math.max(suppliers.length, 2),
      Math.max(lines.length, 1),
      ""
    ),
    expressions: alignCells(
      expressions,
      Math.max(suppliers.length, 2),
      Math.max(lines.length, 1),
      ""
    ),
    winners: alignCells(
      winners,
      Math.max(suppliers.length, 2),
      Math.max(lines.length, 1),
      false
    ),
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
  const ta = useTranslations("approvals.form");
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
  // Mirrors the server's `awarded_total`: Σ of the winning cells' line totals.
  const awardedTotalValue = awardedTotal(
    qtyList,
    form.prices,
    form.winners,
    lineCount
  );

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
          expression: form.expressions[index]?.[lineIndex]?.trim() || null,
          is_winner: form.winners[index]?.[lineIndex] ?? false,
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
    amount: awardedTotalValue,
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

  // The same status banners as the detail page — they explain why the
  // fieldset locks as soon as the document leaves draft.
  const statusBanner =
    status === "in_review" ? (
      <div className="rounded-lg border border-border bg-muted/40 px-3 py-2 text-sm">
        {ta("inReview")}
      </div>
    ) : status === "approved" ? (
      <div className="rounded-lg border border-border bg-muted/40 px-3 py-2 text-sm">
        {ta("approvedState")}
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

      {statusBanner}

      <fieldset disabled={locked} className="min-w-0 border-0 p-0">
        {/* The sheet as a card: title in the header, the subject/date toolbar,
            the comparison matrix, then the Noted line — the printed
            F-PM06-03-05 blocks in the app's card conventions. */}
        <Card size="sm" className="min-w-0 text-xs">
          <CardHeader>
            <CardTitle className="text-xs">{t("title")}</CardTitle>
          </CardHeader>
          <CardContent className="min-w-0 space-y-3">
            <div className="flex flex-wrap items-end gap-x-6 gap-y-3 border-b border-border pb-3">
              <div className="flex min-w-56 flex-1 items-center gap-2">
                <Label htmlFor="se-subject" className={labelClass}>
                  {t("subject")} <RequiredMark />
                </Label>
                <Input
                  id="se-subject"
                  value={form.subject}
                  onChange={(e) => patch({ subject: e.target.value })}
                  placeholder={t("subject")}
                  aria-label={t("subject")}
                  className="h-8 min-w-0 flex-1 text-xs md:text-xs"
                />
              </div>
              <div className="flex items-center gap-2">
                <Label className={labelClass}>{t("date")}</Label>
                <DatePicker
                  value={form.evaluationDate}
                  onChange={(date) => patch({ evaluationDate: date })}
                  placeholder={t("date")}
                  className="h-8 w-44 text-xs md:text-xs"
                />
              </div>
            </div>

            <SupplierEvaluationMatrix value={form} onChange={patchMatrix} />

            {/* The sheet's closing line: Noted: and the note. */}
            <div className="space-y-2 border-t border-border pt-3">
              <Label htmlFor="se-note" className="text-xs">
                {t("noted")}
              </Label>
              <Textarea
                id="se-note"
                value={form.note}
                onChange={(e) => patch({ note: e.target.value })}
                placeholder={t("note")}
                aria-label={t("note")}
                rows={2}
                className="min-h-12 text-xs placeholder:text-xs md:text-xs"
              />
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
