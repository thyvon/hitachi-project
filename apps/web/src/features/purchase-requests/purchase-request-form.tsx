"use client";

import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import { ArrowLeft, Plus, Save } from "lucide-react";
import {
  procurementPurchaseRequestsShow,
  procurementPurchaseRequestsStore,
  procurementPurchaseRequestsUpdate,
} from "@/lib/api/purchase-request/purchase-request";
import type {
  PurchaseRequestResource,
  StorePurchaseRequestRequest,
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
import {
  LineItemsTable,
  cellInputClass,
  cellInputRightClass,
  cellTextareaClass,
} from "@/components/line-items-table";
import { Textarea } from "@/components/ui/textarea";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { DatePicker } from "@/components/ui/date-picker";
import { Checkbox } from "@/components/ui/checkbox";
import { Switch } from "@/components/ui/switch";
import { cn, formatMoney } from "@/lib/utils";
import { useMe } from "@/hooks/use-me";
import { SubmitApprovalPanel } from "@/features/approvals/components/submit-approval-panel";
import { useApprovalSubmit } from "@/features/approvals/use-approval-submit";
import { PURCHASE_REQUEST_SUBJECT } from "@/features/approvals/approval-types";
import { PurchaseRequestFormSkeleton } from "./components/purchase-request-form-skeleton";
import {
  EMPTY_LINE,
  fieldLabelClass,
  hasLineError,
  lineAmount,
  toDate,
  toDateInput,
  toNumber,
  type LineForm,
} from "./purchase-request-helpers";

type PurchaseRequestFormValue = {
  prDate: Date | undefined;
  vendorType: "sub_con" | "general";
  projectName: string;
  deliveryDate: Date | undefined;
  deliveryPlace: string;
  department: "manage" | "service" | "install" | "sale";
  includingVat: boolean;
  remark: string;
  lines: LineForm[];
};

const EMPTY_FORM: PurchaseRequestFormValue = {
  prDate: undefined,
  vendorType: "general",
  projectName: "",
  deliveryDate: undefined,
  deliveryPlace: "",
  department: "manage",
  includingVat: false,
  remark: "",
  lines: [{ ...EMPTY_LINE }],
};

function toForm(resource?: PurchaseRequestResource | null): PurchaseRequestFormValue {
  if (!resource) return { ...EMPTY_FORM, lines: [{ ...EMPTY_LINE }] };
  const lines = resource.lines ?? [];
  return {
    prDate: toDate(resource.prDate),
    vendorType: resource.vendorType === "sub_con" ? "sub_con" : "general",
    projectName: resource.projectName ?? "",
    deliveryDate: toDate(resource.deliveryDate),
    deliveryPlace: resource.deliveryPlace ?? "",
    department:
      resource.department === "service" ||
      resource.department === "install" ||
      resource.department === "sale"
        ? resource.department
        : "manage",
    includingVat: resource.includingVat,
    remark: resource.remark ?? "",
    lines:
      lines.length > 0
        ? lines.map((line) => ({
            code: line.code ?? "",
            description: line.description,
            uom: line.uom ?? "",
            currency: line.currency === "KHR" ? "KHR" : "USD",
            qty: String(line.qty),
            priceUnit: String(line.priceUnit),
          }))
        : [{ ...EMPTY_LINE }],
  };
}

interface PurchaseRequestFormProps {
  purchaseRequestId?: string;
  onBack: () => void;
}

export function PurchaseRequestForm({
  purchaseRequestId,
  onBack,
}: PurchaseRequestFormProps) {
  const t = useTranslations("purchaseRequests.form");
  const tt = useTranslations("purchaseRequests.table");
  const td = useTranslations("breadcrumb");
  const meQuery = useMe();
  const isEdit = Boolean(purchaseRequestId);
  const [form, setForm] = useState<PurchaseRequestFormValue>(() => ({
    ...toForm(null),
    prDate: new Date(),
  }));
  const [hydratedId, setHydratedId] = useState<string | null>(null);

  const showQuery = useQuery({
    queryKey: ["purchaseRequests", "detail", purchaseRequestId],
    queryFn: async (): Promise<PurchaseRequestResource> =>
      unwrap(await procurementPurchaseRequestsShow(purchaseRequestId!, withAuth())),
    enabled: isEdit,
  });

  const permissions = (meQuery.data?.permissions ?? []) as string[];
  const canManage = permissions.includes("purchase-requests.manage");
  const status = showQuery.data?.status ?? null;
  const isOwner =
    !isEdit ||
    (showQuery.data != null &&
      meQuery.data != null &&
      Number(showQuery.data.createdById) === meQuery.data.id);
  const locked = !canManage || (isEdit && (status !== "draft" || !isOwner));

  const patch = (changes: Partial<PurchaseRequestFormValue>) =>
    setForm((current) => ({ ...current, ...changes }));

  const patchLine = (index: number, changes: Partial<LineForm>) =>
    setForm((current) => ({
      ...current,
      lines: current.lines.map((line, i) =>
        i === index ? { ...line, ...changes } : line,
      ),
    }));

  const removeLine = (index: number) =>
    setForm((current) => ({
      ...current,
      lines: current.lines.filter((_, i) => i !== index),
    }));

  const addLine = () =>
    setForm((current) => {
      const last = current.lines[current.lines.length - 1];
      return {
        ...current,
        lines: [
          ...current.lines,
          {
            ...EMPTY_LINE,
            currency: last?.currency ?? "USD",
            code: "",
          },
        ],
      };
    });

  const totalAmount = form.lines.reduce((sum, line) => sum + lineAmount(line), 0);

  // UX-only gate: the API's 422 is the source of truth.
  const missingLines = form.lines.some(hasLineError);
  const canSave =
    !!form.prDate &&
    form.lines.length > 0 &&
    !missingLines;

  const save = async (): Promise<string> => {
    const payload: StorePurchaseRequestRequest = {
      pr_date: toDateInput(form.prDate) ?? "",
      vendor_type: form.vendorType,
      project_name: form.projectName.trim() || null,
      delivery_date: toDateInput(form.deliveryDate),
      delivery_place: form.deliveryPlace.trim() || null,
      department: form.department,
      including_vat: form.includingVat,
      remark: form.remark.trim() || null,
      lines: form.lines.map((line) => ({
        code: line.code.trim() || null,
        description: line.description.trim(),
        uom: line.uom.trim() || null,
        currency: line.currency,
        qty: toNumber(line.qty),
        price_unit: toNumber(line.priceUnit),
      })),
    };

    if (isEdit) {
      unwrap(
        await procurementPurchaseRequestsUpdate(
          purchaseRequestId!,
          payload,
          withAuth(),
        ),
      );
      return purchaseRequestId!;
    }
    const created = unwrap<{ id: string }>(
      await procurementPurchaseRequestsStore(payload, withAuth()),
    );
    return created.id;
  };

  const approval = useApprovalSubmit({
    subjectType: PURCHASE_REQUEST_SUBJECT,
    isEdit,
    documentId: purchaseRequestId ?? null,
    invalidateKey: ["purchaseRequests"],
    createEditPath: (id) => `/purchase-requests/${id}`,
    createdMessage: t("created"),
    updatedMessage: t("updated"),
    canSave,
    save,
    snapshot: JSON.stringify(form),
    amount: totalAmount,
  });

  if (isEdit && showQuery.data && hydratedId !== showQuery.data.id) {
    setHydratedId(showQuery.data.id);
    const nextForm = toForm(showQuery.data);
    setForm(nextForm);
    approval.markClean(JSON.stringify(nextForm));
  }

  if (isEdit && showQuery.isPending) {
    return <PurchaseRequestFormSkeleton />;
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
            <div className="grid grid-cols-1 gap-x-16 gap-y-3 lg:grid-cols-2">
              <div className="space-y-3">
                <div className="flex items-center gap-2">
                  <Label className={fieldLabelClass}>
                    {t("prDate")} <RequiredMark />
                  </Label>
                  <DatePicker
                    value={form.prDate}
                    onChange={(date) => patch({ prDate: date })}
                    placeholder={t("prDate")}
                    className="flex-1"
                  />
                </div>

                <div className="flex items-center gap-2">
                  <Label className={fieldLabelClass}>
                    {t("vendorType")} <RequiredMark />
                  </Label>
                  <div className="flex h-8 items-center gap-4">
                    <label className="flex cursor-pointer items-center gap-1.5">
                      <Checkbox
                        checked={form.vendorType === "general"}
                        onCheckedChange={(checked) => {
                          if (checked === true) {
                            patch({ vendorType: "general" });
                          }
                        }}
                        aria-label={t("vendorGeneral")}
                      />
                      <span className="text-sm">{t("vendorGeneral")}</span>
                    </label>
                    <label className="flex cursor-pointer items-center gap-1.5">
                      <Checkbox
                        checked={form.vendorType === "sub_con"}
                        onCheckedChange={(checked) => {
                          if (checked === true) {
                            patch({ vendorType: "sub_con" });
                          }
                        }}
                        aria-label={t("vendorSubCon")}
                      />
                      <span className="text-sm">{t("vendorSubCon")}</span>
                    </label>
                  </div>
                </div>

                <div className="flex items-center gap-2">
                  <Label htmlFor="pr-project" className={fieldLabelClass}>
                    {t("projectName")}
                  </Label>
                  <Input
                    id="pr-project"
                    value={form.projectName}
                    onChange={(e) => patch({ projectName: e.target.value })}
                    placeholder={t("projectName")}
                    className="flex-1"
                  />
                </div>
              </div>

              <div className="space-y-3 lg:-ml-8 lg:border-l lg:border-border lg:pl-8">
                <div className="flex items-center gap-2">
                  <Label className={fieldLabelClass}>
                    {t("department")} <RequiredMark />
                  </Label>
                  <Select
                    value={form.department}
                    onValueChange={(value) =>
                      patch({
                        department:
                          value === "service" ||
                          value === "install" ||
                          value === "sale"
                            ? value
                            : "manage",
                      })
                    }
                    items={[
                      { value: "manage", label: t("deptManage") },
                      { value: "service", label: t("deptService") },
                      { value: "install", label: t("deptInstall") },
                      { value: "sale", label: t("deptSale") },
                    ]}
                  >
                    <SelectTrigger className="flex-1" aria-label={t("department")}>
                      <SelectValue placeholder={t("department")} />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="manage">{t("deptManage")}</SelectItem>
                      <SelectItem value="service">{t("deptService")}</SelectItem>
                      <SelectItem value="install">{t("deptInstall")}</SelectItem>
                      <SelectItem value="sale">{t("deptSale")}</SelectItem>
                    </SelectContent>
                  </Select>
                </div>

                <div className="flex items-center gap-2">
                  <Label className={fieldLabelClass}>{t("deliveryDate")}</Label>
                  <DatePicker
                    value={form.deliveryDate}
                    onChange={(date) => patch({ deliveryDate: date })}
                    placeholder={t("deliveryDate")}
                    className="flex-1"
                  />
                </div>

                <div className="flex items-center gap-2">
                  <Label htmlFor="pr-delivery-place" className={fieldLabelClass}>
                    {t("deliveryPlace")}
                  </Label>
                  <Input
                    id="pr-delivery-place"
                    value={form.deliveryPlace}
                    onChange={(e) => patch({ deliveryPlace: e.target.value })}
                    placeholder={t("deliveryPlace")}
                    className="flex-1"
                  />
                </div>
              </div>
            </div>
          </CardContent>
        </Card>

        <Card size="sm" className="mt-4 min-w-0">
          <CardHeader>
            <CardTitle>
              {t("lines")} <RequiredMark />
            </CardTitle>
          </CardHeader>
          <CardContent className="min-w-0">
            <LineItemsTable
              columns={[
                {
                  key: "code",
                  label: t("code"),
                  width: "w-32",
                  cell: (line, index) => (
                    <Input
                      value={line.code}
                      onChange={(e) => patchLine(index, { code: e.target.value })}
                      placeholder={t("code")}
                      aria-label={t("code")}
                      className={cn(cellInputClass, "w-full")}
                    />
                  ),
                },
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
                  key: "uom",
                  label: t("uom"),
                  width: "w-24",
                  cell: (line, index) => (
                    <Input
                      value={line.uom}
                      onChange={(e) =>
                        patchLine(index, { uom: e.target.value })
                      }
                      placeholder={t("uom")}
                      aria-label={t("uom")}
                      className={cn(cellInputClass, "w-full")}
                    />
                  ),
                },
                {
                  key: "currency",
                  label: t("currency"),
                  width: "w-24",
                  cell: (line, index) => (
                    <Select
                      value={line.currency}
                      onValueChange={(value) =>
                        patchLine(index, {
                          currency: value === "KHR" ? "KHR" : "USD",
                        })
                      }
                      items={[
                        { value: "USD", label: "USD" },
                        { value: "KHR", label: "KHR" },
                      ]}
                    >
                      <SelectTrigger
                        aria-label={t("currency")}
                        className={cn(
                          cellInputClass,
                          "w-full justify-start font-normal",
                        )}
                      >
                        <SelectValue placeholder={t("currency")} />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="USD">USD</SelectItem>
                        <SelectItem value="KHR">KHR</SelectItem>
                      </SelectContent>
                    </Select>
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
                {
                  key: "priceUnit",
                  label: t("priceUnit"),
                  width: "w-32",
                  align: "right",
                  required: true,
                  cell: (line, index) => (
                    <Input
                      type="number"
                      min={0}
                      step="any"
                      inputMode="decimal"
                      value={line.priceUnit}
                      onChange={(e) =>
                        patchLine(index, { priceUnit: e.target.value })
                      }
                      aria-label={t("priceUnit")}
                      className={cn(cellInputRightClass, "w-full")}
                    />
                  ),
                },
                {
                  key: "amount",
                  label: t("amount"),
                  width: "w-32",
                  align: "right",
                  cell: (line) => (
                    <div className="flex h-8 w-full items-center justify-end text-xs tabular-nums">
                      {formatMoney(lineAmount(line), line.currency)}
                    </div>
                  ),
                },
              ]}
              rows={form.lines}
              rowKey={(_, index) => String(index)}
              showIndex
              disabled={locked}
              onRemove={removeLine}
              removeLabel={t("removeLine")}
              summary={[
                {
                  key: "vat",
                  label: t("includingVat"),
                  value: (
                    <Switch
                      checked={form.includingVat}
                      onCheckedChange={(checked) =>
                        patch({ includingVat: checked === true })
                      }
                      aria-label={t("includingVat")}
                    />
                  ),
                },
                {
                  key: "total",
                  label: t("total"),
                  value: formatMoney(totalAmount, "USD"),
                  strong: true,
                },
              ]}
              footerLeading={
                <Button type="button" size="xs" onClick={addLine} disabled={locked}>
                  <Plus className="size-3" />
                  {t("addLine")}
                </Button>
              }
            />

            <div className="mt-3 flex items-center gap-2">
              <Label htmlFor="pr-remark" className={fieldLabelClass}>
                {t("remark")}
              </Label>
              <Textarea
                id="pr-remark"
                value={form.remark}
                onChange={(e) => patch({ remark: e.target.value })}
                placeholder={t("remark")}
                className="min-h-0 flex-1 rounded-none border-0 border-b border-border bg-transparent px-0 shadow-none resize-none focus-visible:ring-0"
                rows={1}
              />
            </div>
          </CardContent>
        </Card>
      </fieldset>

      {locked ? null : (
        <SubmitApprovalPanel
          subjectType={PURCHASE_REQUEST_SUBJECT}
          subjectId={purchaseRequestId ?? null}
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
