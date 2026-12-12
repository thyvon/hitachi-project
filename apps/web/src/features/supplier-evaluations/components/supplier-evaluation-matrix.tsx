"use client";

import { Fragment } from "react";
import { useTranslations } from "next-intl";
import { Plus, X } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import { RequiredMark } from "@/components/required-mark";
import { formatMoney } from "@/lib/utils";
import {
  EMPTY_LINE,
  EMPTY_SUPPLIER,
  alignPrices,
  cellExpression,
  lineTotal,
  printCell,
  printHead,
  printLineCell,
  supplierLetter,
  supplierTotal,
  type LineForm,
  type SupplierForm,
} from "../supplier-evaluation-helpers";

export type SupplierMatrixValue = {
  lines: LineForm[];
  suppliers: SupplierForm[];
  /** [supplierIndex][lineIndex] — the raw unit price of every cell. */
  prices: string[][];
  recommendedIndex: number | null;
};

export const DESCRIPTION_WIDTH = 360;
const FIXED_COLUMNS_WIDTH = 8 + DESCRIPTION_WIDTH + 60 + 160;
/** The sheet's proportions: a wide name/expression column, a narrow price. */
const SUPPLIER_NAME_WIDTH = 170;
const SUPPLIER_PRICE_WIDTH = 100;
const SUPPLIER_GROUP_WIDTH = SUPPLIER_NAME_WIDTH + SUPPLIER_PRICE_WIDTH;

function createEmptyLine(): LineForm {
  return { ...EMPTY_LINE };
}

function createEmptySupplier(): SupplierForm {
  return { ...EMPTY_SUPPLIER };
}

interface SupplierEvaluationMatrixProps {
  value: SupplierMatrixValue;
  currency?: string;
  onChange: (
    next:
      | SupplierMatrixValue
      | ((prev: SupplierMatrixValue) => SupplierMatrixValue)
  ) => void;
}

/**
 * The price comparison as one table: rows are the lines, each supplier owns a
 * two-column group (unit price → derived amount), and the totals / payment
 * terms live in the same grid as the print sheet's criteria rows.
 */
export function SupplierEvaluationMatrix({
  value,
  currency = "USD",
  onChange,
}: SupplierEvaluationMatrixProps) {
  const t = useTranslations("supplierEvaluations.form");
  const { lines, suppliers, prices, recommendedIndex } = value;

  const patchLine = (lineIndex: number, patch: Partial<LineForm>) =>
    onChange((current) => ({
      ...current,
      lines: current.lines.map((line, i) =>
        i === lineIndex ? { ...line, ...patch } : line
      ),
    }));

  const patchSupplier = (index: number, patch: Partial<SupplierForm>) =>
    onChange((current) => ({
      ...current,
      suppliers: current.suppliers.map((supplier, i) =>
        i === index ? { ...supplier, ...patch } : supplier
      ),
    }));

  const patchPrice = (supplierIndex: number, lineIndex: number, value: string) =>
    onChange((current) => ({
      ...current,
      prices: current.prices.map((row, si) =>
        si === supplierIndex
          ? row.map((cell, li) => (li === lineIndex ? value : cell))
          : row
      ),
    }));

  const addLine = () =>
    onChange((current) => ({
      ...current,
      lines: [...current.lines, createEmptyLine()],
      prices: alignPrices(
        current.prices,
        current.suppliers.length,
        current.lines.length + 1
      ),
    }));

  const removeLine = (lineIndex: number) =>
    onChange((current) => {
      if (current.lines.length <= 1) return current;
      return {
        ...current,
        lines: current.lines.filter((_, i) => i !== lineIndex),
        prices: alignPrices(
          current.prices.map((row) => row.filter((_, li) => li !== lineIndex)),
          current.suppliers.length,
          current.lines.length - 1
        ),
      };
    });

  const addSupplier = () =>
    onChange((current) => ({
      ...current,
      suppliers: [...current.suppliers, createEmptySupplier()],
      prices: alignPrices(
        current.prices,
        current.suppliers.length + 1,
        current.lines.length
      ),
    }));

  const removeSupplier = (index: number) =>
    onChange((current) => {
      if (index < 2 || current.suppliers.length <= 2) return current;
      const suppliers = current.suppliers.filter((_, i) => i !== index);
      const prices = current.prices.filter((_, i) => i !== index);
      return {
        ...current,
        suppliers,
        prices: alignPrices(prices, suppliers.length, current.lines.length),
        recommendedIndex:
          current.recommendedIndex === index
            ? null
            : current.recommendedIndex !== null &&
                current.recommendedIndex > index
              ? current.recommendedIndex - 1
              : current.recommendedIndex,
      };
    });

  const toggleRecommended = (index: number) =>
    onChange((current) => ({
      ...current,
      recommendedIndex:
        current.recommendedIndex === index ? null : index,
    }));

  const tableWidth =
    FIXED_COLUMNS_WIDTH + suppliers.length * SUPPLIER_GROUP_WIDTH;

  const totalRows = [
    { key: "totalAmount", readonly: true },
    { key: "paymentTerms", readonly: false },
  ] as const;

  return (
    <div className="min-w-0 space-y-3">
      <div className="w-full max-w-full overflow-x-auto border border-border">
        <table
          className="w-full border-collapse text-xs table-fixed"
          style={{ width: "100%", minWidth: tableWidth }}
        >
          <colgroup>
            <col className="w-8" />
            <col className="w-[360px] print:w-auto" />
            <col className="w-15" />
            {suppliers.map((_, index) => (
              <Fragment key={`s-cols-${index}`}>
                <col className="w-[170px]" />
                <col className="w-[100px]" />
              </Fragment>
            ))}
            <col className="w-40" />
          </colgroup>
          <thead>
            <tr>
              <th className={`${printHead} w-8`} rowSpan={2}>
                {t("no")}
              </th>
              <th className={printHead} rowSpan={2}>
                {t("description")} <RequiredMark />
              </th>
              <th className={`${printHead} w-15`} rowSpan={2}>
                {t("qty")} <RequiredMark />
              </th>
              {suppliers.map((supplier, index) => (
                <th
                  key={`s-head-${index}`}
                  className={`${printHead} px-1.5`}
                  colSpan={2}
                >
                  <div className="flex items-center justify-center gap-1.5">
                    <span className="text-sm font-semibold">
                      {t("supplierGroup", { n: supplierLetter(index) })}
                    </span>
                    <label className="flex shrink-0 cursor-pointer items-center gap-1 text-[11px] font-normal text-muted-foreground">
                      <Checkbox
                        checked={recommendedIndex === index}
                        onCheckedChange={() => toggleRecommended(index)}
                        aria-label={t("recommended")}
                      />
                      {t("recommended")}
                    </label>
                    {index >= 2 && suppliers.length > 2 ? (
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon-xs"
                        onClick={() => removeSupplier(index)}
                        aria-label={`${t("removeSupplier")} ${supplierLetter(index)}`}
                        className="shrink-0 text-muted-foreground hover:text-foreground"
                      >
                        <X className="size-3.5" />
                      </Button>
                    ) : null}
                  </div>
                </th>
              ))}
              <th className={`${printHead} w-40`} rowSpan={2}>
                {t("remark")}
              </th>
            </tr>
            <tr>
              {suppliers.map((supplier, index) => (
                <Fragment key={`s-sub-${index}`}>
                  <th className={`${printHead} px-1.5`}>
                    <Input
                      value={supplier.supplierName}
                      onChange={(e) =>
                        patchSupplier(index, { supplierName: e.target.value })
                      }
                      placeholder={t("supplierName")}
                      aria-label={`${t("supplierGroup", { n: supplierLetter(index) })} ${t("supplierName")}`}
                      className="h-6 min-w-0 border-0 bg-transparent px-1 text-center text-sm font-medium shadow-none placeholder:text-xs placeholder:font-normal placeholder:text-muted-foreground focus-visible:ring-0 md:text-sm"
                    />
                  </th>
                  <th className={printHead}>{t("price")}</th>
                </Fragment>
              ))}
            </tr>
          </thead>
          <tbody>
            {lines.map((line, lineIndex) => (
              <tr
                key={`line-${lineIndex}`}
                className="border-b border-border hover:bg-muted/30"
              >
                <td className={`${printLineCell} text-center text-xs text-muted-foreground`}>
                  <div className="flex items-center justify-center gap-0.5">
                    <span>{lineIndex + 1}</span>
                    {lines.length > 1 ? (
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon-xs"
                        onClick={() => removeLine(lineIndex)}
                        aria-label={`${t("removeLine")} ${lineIndex + 1}`}
                        className="text-muted-foreground hover:text-foreground"
                      >
                        <X className="size-3.5" />
                      </Button>
                    ) : null}
                  </div>
                </td>
                <td className={printLineCell}>
                  <Textarea
                    value={line.description}
                    onChange={(e) =>
                      patchLine(lineIndex, { description: e.target.value })
                    }
                    placeholder={t("description")}
                    aria-label={t("description")}
                    rows={3}
                    className="min-h-[56px] resize-none border-0 bg-background px-1.5 text-xs shadow-none placeholder:text-xs md:text-xs"
                  />
                </td>
                <td className={printLineCell}>
                  <Input
                    type="number"
                    min={0}
                    step="any"
                    inputMode="decimal"
                    value={line.qty}
                    onChange={(e) => patchLine(lineIndex, { qty: e.target.value })}
                    placeholder={t("qty")}
                    aria-label={t("qty")}
                    className="h-7 border-0 bg-background px-1.5 text-right text-xs shadow-none placeholder:text-xs md:text-xs"
                  />
                </td>
                {suppliers.map((_, supplierIndex) => {
                  const unit = prices[supplierIndex]?.[lineIndex] ?? "";
                  const total =
                    unit.trim() !== "" &&
                    Number.isFinite(Number.parseFloat(unit)) &&
                    line.qty.trim() !== ""
                      ? lineTotal(line.qty, unit)
                      : null;
                  const expression =
                    total !== null ? cellExpression(line.qty, unit, total) : null;
                  return (
                    <Fragment key={`line-${lineIndex}-s-${supplierIndex}`}>
                      <td className={printLineCell}>
                        <Input
                          type="number"
                          min={0}
                          step="any"
                          inputMode="decimal"
                          value={unit}
                          onChange={(e) =>
                            patchPrice(supplierIndex, lineIndex, e.target.value)
                          }
                          placeholder={t("unitPrice")}
                          aria-label={`${t("unitPrice")} ${supplierLetter(supplierIndex)}`}
                          className="h-7 border-0 bg-background px-1.5 text-right text-xs shadow-none placeholder:text-xs md:text-xs"
                        />
                        {/* The wide cell of the sheet, live as you type. */}
                        <div className="mt-0.5 min-h-4 break-words text-[10px] leading-tight text-muted-foreground">
                          {expression ?? "—"}
                        </div>
                      </td>
                      <td className={printLineCell}>
                        <div className="flex h-7 items-center justify-end text-xs tabular-nums">
                          {total !== null ? formatMoney(total, currency) : "—"}
                        </div>
                      </td>
                    </Fragment>
                  );
                })}
                <td className={printLineCell}>
                  <Input
                    value={line.remark}
                    onChange={(e) =>
                      patchLine(lineIndex, { remark: e.target.value })
                    }
                    placeholder={t("remark")}
                    aria-label={t("remark")}
                    className="h-7 border-0 bg-background px-1.5 text-xs shadow-none placeholder:text-xs md:text-xs"
                  />
                </td>
              </tr>
            ))}

            {/* The official form leaves one empty row between the items and
                the totals. */}
            <tr>
              <td
                className={printLineCell}
                colSpan={3 + suppliers.length * 2 + 1}
              >
                &nbsp;
              </td>
            </tr>

            {totalRows.map(({ key, readonly }) => (
              <tr
                key={key}
                className={
                  key === "totalAmount" ? "border-t-2 border-border" : undefined
                }
              >
                <td className={`${printCell} bg-muted/20`} colSpan={3}>
                  <div className="flex items-center justify-between gap-2 pr-2 text-sm font-bold">
                    {key === "totalAmount" ? (
                      <Button
                        type="button"
                        variant="outline"
                        size="xs"
                        onClick={addLine}
                      >
                        <Plus className="size-3" />
                        {t("addLine")}
                      </Button>
                    ) : (
                      <span />
                    )}
                    <span>{t(key)}</span>
                  </div>
                </td>
                {suppliers.map((panel, supplierIndex) => {
                  if (readonly) {
                    return (
                      <td
                        key={`${key}-${supplierIndex}`}
                        className={printCell}
                        colSpan={2}
                      >
                        <div className="flex h-7 items-center justify-end text-sm font-bold tabular-nums">
                          {formatMoney(
                            supplierTotal(
                              lines.map((line) => line.qty),
                              prices[supplierIndex] ?? [],
                              lines.length
                            ),
                            currency
                          )}
                        </div>
                      </td>
                    );
                  }
                  return (
                    <td
                      key={`${key}-${supplierIndex}`}
                      className={printCell}
                      colSpan={2}
                    >
                      <Input
                        value={panel.paymentTerms}
                        onChange={(e) =>
                          patchSupplier(supplierIndex, {
                            paymentTerms: e.target.value,
                          })
                        }
                        placeholder={t("paymentTerms")}
                        aria-label={`${t("paymentTerms")} ${supplierLetter(supplierIndex)}`}
                        className="h-7 border-0 bg-background px-1.5 text-center text-xs font-bold shadow-none placeholder:text-xs placeholder:font-normal md:text-xs"
                      />
                    </td>
                  );
                })}
                {/* The Remark column stays open through the criteria rows. */}
                <td className={printCell} />
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <div className="flex flex-wrap items-center justify-between gap-2 border border-t-0 border-border bg-muted/20 p-2">
        <Button type="button" variant="outline" size="xs" onClick={addSupplier}>
          <Plus className="size-3" />
          {t("addSupplier")}
        </Button>
        <span className="text-xs text-muted-foreground">
          {recommendedIndex !== null
            ? `${t("recommended")}: ${suppliers[recommendedIndex]?.supplierName || supplierLetter(recommendedIndex)}`
            : t("recommendedHint")}
        </span>
      </div>
    </div>
  );
}
