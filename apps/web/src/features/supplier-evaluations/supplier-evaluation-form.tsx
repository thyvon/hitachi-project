"use client";

import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import { ArrowLeft, Plus, Save, Trash2 } from "lucide-react";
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
import { Checkbox } from "@/components/ui/checkbox";
import { RequiredMark } from "@/components/required-mark";
import {
  LineItemsTable,
  cellInputClass,
  cellInputRightClass,
  cellTextareaClass,
} from "@/components/line-items-table";
import { Textarea } from "@/components/ui/textarea";
import { DatePicker } from "@/components/ui/date-picker";
import { cn, formatMoney } from "@/lib/utils";
import { useMe } from "@/hooks/use-me";
import { SubmitApprovalPanel } from "@/features/approvals/components/submit-approval-panel";
import { useApprovalSubmit } from "@/features/approvals/use-approval-submit";
import { SUPPLIER_EVALUATION_SUBJECT } from "@/features/approvals/approval-types";
import { SupplierEvaluationFormSkeleton } from "./components/supplier-evaluation-form-skeleton";
import {
  EMPTY_LINE,
  EMPTY_SUPPLIER,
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
  lines: LineForm[];
  suppliers: SupplierForm[];
  /** [supplierIndex][lineIndex] — the raw unit price of every cell. */
  prices: string[][];
  recommendedIndex: number | null;
};

/** Keeps the price grid rectangular after a line or supplier is added/removed. */
function alignPrices(
  prices: string[][],
  supplierCount: number,
  lineCount: number
): string[][] {
  return Array.from({ length: supplierCount }, (_, supplierIndex) =>
    Array.from(
      { length: lineCount },
      (_, lineIndex) => prices[supplierIndex]?.[lineIndex] ?? ""
    )
  );
}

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
    lines:
      lines.length > 0 ? lines : [{ ...EMPTY_LINE }],
    suppliers:
      suppliers.length >= 2
        ? suppliers
        : [...suppliers, { ...EMPTY_SUPPLIER, supplierName: "" }].slice(0, 2),
    prices: alignPrices(prices, Math.max(suppliers.length, 2), lines.length),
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

  const patchLine = (index: number, changes: Partial<LineForm>) =>
    setForm((current) => ({
      ...current,
      lines: current.lines.map((line, i) =>
        i === index ? { ...line, ...changes } : line
      ),
    }));

  const patchPrice = (supplierIndex: number, lineIndex: number, value: string) =>
    setForm((current) => ({
      ...current,
      prices: current.prices.map((row, si) =>
        si === supplierIndex
          ? row.map((cell, li) => (li === lineIndex ? value : cell))
          : row
      ),
    }));

  const patchSupplier = (
    index: number,
    changes: Partial<SupplierForm>
  ) =>
    setForm((current) => ({
      ...current,
      suppliers: current.suppliers.map((supplier, i) =>
        i === index ? { ...supplier, ...changes } : supplier
      ),
    }));

  const removeLine = (index: number) =>
    setForm((current) => ({
      ...current,
      lines: current.lines.filter((_, i) => i !== index),
      prices: alignPrices(
        current.prices.map((row) => row.filter((_, li) => li !== index)),
        current.suppliers.length,
        current.lines.length - 1
      ),
    }));

  const addLine = () =>
    setForm((current) => ({
      ...current,
      lines: [...current.lines, { ...EMPTY_LINE }],
      prices: alignPrices(current.prices, current.suppliers.length, current.lines.length + 1),
    }));

  const addSupplier = () =>
    setForm((current) => ({
      ...current,
      suppliers: [...current.suppliers, { ...EMPTY_SUPPLIER }],
      prices: alignPrices(current.prices, current.suppliers.length + 1, current.lines.length),
    }));

  const removeSupplier = (index: number) =>
    setForm((current) => {
      const suppliers = current.suppliers.filter((_, i) => i !== index);
      const prices = current.prices.filter((_, i) => i !== index);
      const recommended =
        current.recommendedIndex === index
          ? null
          : current.recommendedIndex !== null &&
              current.recommendedIndex > index
            ? current.recommendedIndex - 1
            : current.recommendedIndex;
      return {
        ...current,
        suppliers,
        prices: alignPrices(prices, suppliers.length, current.lines.length),
        recommendedIndex: recommended,
      };
    });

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
              {t("suppliers")} <RequiredMark />
            </CardTitle>
          </CardHeader>
          <CardContent className="min-w-0 space-y-2">
            {form.suppliers.map((supplier, index) => (
              <div
                key={index}
                className="flex flex-wrap items-center gap-3 border border-border p-2"
              >
                <span className="w-6 shrink-0 text-center text-sm text-muted-foreground">
                  {index + 1}
                </span>
                <Input
                  value={supplier.supplierName}
                  onChange={(e) => patchSupplier(index, { supplierName: e.target.value })}
                  placeholder={t("supplierName")}
                  aria-label={`${t("supplierName")} ${index + 1}`}
                  className="min-w-44 flex-1"
                />
                <Input
                  value={supplier.paymentTerms}
                  onChange={(e) => patchSupplier(index, { paymentTerms: e.target.value })}
                  placeholder={t("paymentTerms")}
                  aria-label={`${t("paymentTerms")} ${index + 1}`}
                  className="min-w-44 flex-1"
                />
                <label className="flex cursor-pointer items-center gap-1.5 text-sm">
                  <Checkbox
                    checked={form.recommendedIndex === index}
                    onCheckedChange={(checked) =>
                      patch({ recommendedIndex: checked === true ? index : null })
                    }
                    aria-label={t("recommended")}
                  />
                  {t("recommended")}
                </label>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  onClick={() => removeSupplier(index)}
                  disabled={locked || form.suppliers.length <= 2}
                  aria-label={t("removeSupplier")}
                >
                  <Trash2 className="size-4" />
                </Button>
              </div>
            ))}

            <Button
              type="button"
              size="xs"
              variant="outline"
              onClick={addSupplier}
              disabled={locked}
            >
              <Plus className="size-3" />
              {t("addSupplier")}
            </Button>
          </CardContent>
        </Card>

        <Card size="sm" className="mt-4 min-w-0">
          <CardHeader>
            <CardTitle>
              {t("matrix")} <RequiredMark />
            </CardTitle>
          </CardHeader>
          <CardContent className="min-w-0">
            <LineItemsTable
              minWidth={320 + form.suppliers.length * 176}
              columns={[
                {
                  key: "description",
                  label: t("description"),
                  required: true,
                  cell: (line, index) => (
                    <Textarea
                      value={line.description}
                      onChange={(e) =>
                        patchLine(index, { description: e.target.value })
                      }
                      placeholder={t("description")}
                      aria-label={t("description")}
                      rows={1}
                      className={cellTextareaClass}
                    />
                  ),
                },
                {
                  key: "qty",
                  label: t("qty"),
                  width: "w-24",
                  align: "right",
                  required: true,
                  cell: (line, index) => (
                    <Input
                      type="number"
                      min={0}
                      step="any"
                      inputMode="decimal"
                      value={line.qty}
                      onChange={(e) => patchLine(index, { qty: e.target.value })}
                      aria-label={t("qty")}
                      className={cn(cellInputRightClass, "w-full")}
                    />
                  ),
                },
                ...form.suppliers.map((supplier, supplierIndex) => ({
                  key: `price-${supplierIndex}`,
                  label: supplier.supplierName.trim() ||
                    `${t("supplierName")} ${supplierIndex + 1}`,
                  width: "w-44",
                  align: "right" as const,
                  required: true,
                  cell: (_line: LineForm, lineIndex: number) => (
                    <Input
                      type="number"
                      min={0}
                      step="any"
                      inputMode="decimal"
                      value={form.prices[supplierIndex]?.[lineIndex] ?? ""}
                      onChange={(e) =>
                        patchPrice(supplierIndex, lineIndex, e.target.value)
                      }
                      aria-label={`${t("unitPrice")} ${supplierIndex + 1}`}
                      className={cn(cellInputRightClass, "w-full")}
                    />
                  ),
                })),
                {
                  key: "remark",
                  label: t("remark"),
                  width: "w-40",
                  cell: (line, index) => (
                    <Input
                      value={line.remark}
                      onChange={(e) => patchLine(index, { remark: e.target.value })}
                      placeholder={t("remark")}
                      aria-label={t("remark")}
                      className={cn(cellInputClass, "w-full")}
                    />
                  ),
                },
              ]}
              rows={form.lines}
              rowKey={(_, index) => String(index)}
              showIndex
              disabled={locked}
              onRemove={removeLine}
              removeLabel={t("removeLine")}
              summary={form.suppliers.map((supplier, index) => ({
                key: `total-${index}`,
                label: `${supplier.supplierName.trim() || `${t("supplierName")} ${index + 1}`} · ${t("total")}`,
                value: formatMoney(supplierTotals[index] ?? 0, "USD"),
                strong: form.recommendedIndex === index,
              }))}
              footerLeading={
                <Button type="button" size="xs" onClick={addLine} disabled={locked}>
                  <Plus className="size-3" />
                  {t("addLine")}
                </Button>
              }
            />

            <div className="mt-3 flex items-center gap-2">
              <Label className={fieldLabelClass}>{t("awardedTotal")}</Label>
              <span className="text-sm font-semibold tabular-nums">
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
