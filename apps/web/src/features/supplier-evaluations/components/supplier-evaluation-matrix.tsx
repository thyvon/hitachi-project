"use client";

import { Fragment } from "react";
import { useTranslations } from "next-intl";
import { Plus, X } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Textarea } from "@/components/ui/textarea";
import { RequiredMark } from "@/components/required-mark";
import {
  cellInputClass,
  cellInputRightClass,
  cellTextareaGrowClass,
} from "@/components/line-items-table";
import { cn, formatMoney } from "@/lib/utils";
import {
  EMPTY_LINE,
  EMPTY_SUPPLIER,
  alignCells,
  awardedTotal,
  lineTotal,
  MATRIX_FIELD_MIN_HEIGHT,
  matrixCell,
  printCell,
  printHead,
  supplierLetter,
  DESCRIPTION_WIDTH,
  INDEX_WIDTH,
  LEADING_COLUMNS_WIDTH,
  QTY_WIDTH,
  REMARK_WIDTH,
  SUPPLIER_EDIT_GROUP_WIDTH,
  SUPPLIER_EXPRESSION_WIDTH,
  SUPPLIER_PRICE_WIDTH,
  SUPPLIER_TOTAL_WIDTH,
  SUPPLIER_WINNER_WIDTH,
  supplierTotal,
  type LineForm,
  type SupplierForm,
} from "../supplier-evaluation-helpers";

export type SupplierMatrixValue = {
  lines: LineForm[];
  suppliers: SupplierForm[];
  /** [supplierIndex][lineIndex] — the raw unit price of every cell. */
  prices: string[][];
  /** [supplierIndex][lineIndex] — the wide cell, typed like the paper form. */
  expressions: string[][];
  /** [supplierIndex][lineIndex] — one winning cell per item line at most. */
  winners: boolean[][];
};

function createEmptyLine(): LineForm {
  return { ...EMPTY_LINE };
}

function createEmptySupplier(): SupplierForm {
  return { ...EMPTY_SUPPLIER };
}

/** Columns one supplier block occupies here: the sheet's three + `Winner`. */
const SUPPLIER_SPAN = 4;

/**
 * Invisible twin of a growing text cell. It stays in flow so the row grows
 * with the text, while the real field is absolutely positioned to fill the
 * cell — percentage heights never resolve inside an auto-height table cell,
 * and this is the only way every field on the line shares one height.
 */
function CellSizer({ text }: { text: string }) {
  return (
    <div
      aria-hidden
      className={cn(
        cellTextareaGrowClass,
        MATRIX_FIELD_MIN_HEIGHT,
        "block border whitespace-pre-wrap break-words"
      )}
    >
      {text}
    </div>
  );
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
 * three-column group (hand-typed wide cell → unit price → derived amount) plus
 * the per-item `Winner` checkbox, and the totals / payment terms live in the
 * same grid as the print sheet's criteria rows.
 */
export function SupplierEvaluationMatrix({
  value,
  currency = "USD",
  onChange,
}: SupplierEvaluationMatrixProps) {
  const t = useTranslations("supplierEvaluations.form");
  const { lines, suppliers, prices, expressions, winners } = value;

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

  const patchExpression = (
    supplierIndex: number,
    lineIndex: number,
    value: string
  ) =>
    onChange((current) => ({
      ...current,
      expressions: current.expressions.map((row, si) =>
        si === supplierIndex
          ? row.map((cell, li) => (li === lineIndex ? value : cell))
          : row
      ),
    }));

  /**
   * One winner per item: ticking a cell clears the same line in every other
   * block, so the payload can never claim two winners for one line.
   */
  const patchWinner = (supplierIndex: number, lineIndex: number) =>
    onChange((current) => ({
      ...current,
      winners: current.winners.map((row, si) =>
        si === supplierIndex
          ? row.map((cell, li) => (li === lineIndex ? !cell : cell))
          : row.map((cell, li) => (li === lineIndex ? false : cell))
      ),
    }));

  const addLine = () =>
    onChange((current) => ({
      ...current,
      lines: [...current.lines, createEmptyLine()],
      prices: alignCells(
        current.prices,
        current.suppliers.length,
        current.lines.length + 1,
        ""
      ),
      expressions: alignCells(
        current.expressions,
        current.suppliers.length,
        current.lines.length + 1,
        ""
      ),
      winners: alignCells(
        current.winners,
        current.suppliers.length,
        current.lines.length + 1,
        false
      ),
    }));

  const removeLine = (lineIndex: number) =>
    onChange((current) => {
      if (current.lines.length <= 1) return current;
      return {
        ...current,
        lines: current.lines.filter((_, i) => i !== lineIndex),
        prices: alignCells(
          current.prices.map((row) => row.filter((_, li) => li !== lineIndex)),
          current.suppliers.length,
          current.lines.length - 1,
          ""
        ),
        expressions: alignCells(
          current.expressions.map((row) =>
            row.filter((_, li) => li !== lineIndex)
          ),
          current.suppliers.length,
          current.lines.length - 1,
          ""
        ),
        winners: alignCells(
          current.winners.map((row) => row.filter((_, li) => li !== lineIndex)),
          current.suppliers.length,
          current.lines.length - 1,
          false
        ),
      };
    });

  const addSupplier = () =>
    onChange((current) => ({
      ...current,
      suppliers: [...current.suppliers, createEmptySupplier()],
      prices: alignCells(
        current.prices,
        current.suppliers.length + 1,
        current.lines.length,
        ""
      ),
      expressions: alignCells(
        current.expressions,
        current.suppliers.length + 1,
        current.lines.length,
        ""
      ),
      winners: alignCells(
        current.winners,
        current.suppliers.length + 1,
        current.lines.length,
        false
      ),
    }));

  const removeSupplier = (index: number) =>
    onChange((current) => {
      if (index < 2 || current.suppliers.length <= 2) return current;
      const suppliers = current.suppliers.filter((_, i) => i !== index);
      const prices = current.prices.filter((_, i) => i !== index);
      const expressions = current.expressions.filter((_, i) => i !== index);
      const winners = current.winners.filter((_, i) => i !== index);
      return {
        ...current,
        suppliers,
        prices: alignCells(prices, suppliers.length, current.lines.length, ""),
        expressions: alignCells(
          expressions,
          suppliers.length,
          current.lines.length,
          ""
        ),
        winners: alignCells(
          winners,
          suppliers.length,
          current.lines.length,
          false
        ),
      };
    });

  const tableWidth =
    LEADING_COLUMNS_WIDTH + suppliers.length * SUPPLIER_EDIT_GROUP_WIDTH;

  /** The approval amount preview: Σ of the cells ticked as winners. */
  const awarded = awardedTotal(
    lines.map((line) => line.qty),
    prices,
    winners,
    lines.length
  );
  const winnerCount = winners.reduce(
    (count, row) => count + row.filter(Boolean).length,
    0
  );

  const totalRows = [
    { key: "totalAmount", readonly: true },
    { key: "paymentTerms", readonly: false },
  ] as const;

  return (
    <div className="min-w-0 space-y-2">
      <div className="w-full max-w-full overflow-x-auto border border-border">
        <table
          className="w-full border-collapse text-xs table-fixed"
          style={{ width: "100%", minWidth: tableWidth }}
        >
          <colgroup>
            <col style={{ width: INDEX_WIDTH }} />
            <col style={{ width: DESCRIPTION_WIDTH }} />
            <col style={{ width: QTY_WIDTH }} />
            {suppliers.map((_, index) => (
              <Fragment key={`s-cols-${index}`}>
                <col style={{ width: SUPPLIER_EXPRESSION_WIDTH }} />
                <col style={{ width: SUPPLIER_PRICE_WIDTH }} />
                <col style={{ width: SUPPLIER_TOTAL_WIDTH }} />
                <col style={{ width: SUPPLIER_WINNER_WIDTH }} />
              </Fragment>
            ))}
            <col style={{ width: REMARK_WIDTH }} />
          </colgroup>
          <thead>
            <tr>
              <th className={printHead} rowSpan={2}>
                {t("no")}
              </th>
              <th className={printHead} rowSpan={2}>
                {t("description")} <RequiredMark />
              </th>
              <th className={printHead} rowSpan={2}>
                {t("qty")} <RequiredMark />
              </th>
              {suppliers.map((supplier, index) => (
                <th
                  key={`s-head-${index}`}
                  className={`${printHead} px-1.5`}
                  colSpan={4}
                >
                  <div className="flex items-center justify-center gap-1.5">
                    <span className="text-sm">
                      {t("supplierGroup", { n: supplierLetter(index) })}
                    </span>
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
              <th className={printHead} rowSpan={2}>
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
                      className={cn(
                        cellInputClass,
                        "h-7",
                        "min-w-0 text-center font-normal placeholder:text-muted-foreground"
                      )}
                    />
                  </th>
                  <th className={`${printHead} whitespace-nowrap`}>
                    {t("price")}
                  </th>
                  <th className={`${printHead} whitespace-nowrap`}>
                    {t("lineTotal")}
                  </th>
                  <th
                    className={cn(
                      printHead,
                      "whitespace-nowrap px-0.5"
                    )}
                    scope="col"
                  >
                    <span className="text-[11px]">{t("winner")}</span>
                  </th>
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
                <td className="relative border border-border p-0.5 align-middle text-center text-xs text-muted-foreground">
                  <div className="absolute inset-0.5 flex min-h-7 items-center justify-center gap-0.5">
                    <span>{lineIndex + 1}</span>
                    {lines.length > 1 ? (
                      <Button
                        type="button"
                        variant="ghost"
                        size="icon-xs"
                        onClick={() => removeLine(lineIndex)}
                        aria-label={`${t("removeLine")} ${lineIndex + 1}`}
                        className="text-muted-foreground hover:text-destructive"
                      >
                        <X className="size-3.5" />
                      </Button>
                    ) : null}
                  </div>
                </td>
                <td className={`${matrixCell} relative`}>
                  <CellSizer text={line.description} />
                  <div className="absolute inset-0.5">
                    <Textarea
                      value={line.description}
                      onChange={(e) =>
                        patchLine(lineIndex, { description: e.target.value })
                      }
                      placeholder={t("description")}
                      aria-label={t("description")}
                      rows={1}
                      className={cn(cellTextareaGrowClass, MATRIX_FIELD_MIN_HEIGHT, "h-full w-full")}
                    />
                  </div>
                </td>
                <td className={`${matrixCell} relative`}>
                  <div className="absolute inset-0.5">
                    <Input
                      type="number"
                      min={0}
                      step="any"
                      inputMode="decimal"
                      value={line.qty}
                      onChange={(e) => patchLine(lineIndex, { qty: e.target.value })}
                      placeholder={t("qty")}
                      aria-label={t("qty")}
                      className={cn(cellInputRightClass, "h-full w-full")}
                    />
                  </div>
                </td>
                {suppliers.map((_, supplierIndex) => {
                  const unit = prices[supplierIndex]?.[lineIndex] ?? "";
                  const expression =
                    expressions[supplierIndex]?.[lineIndex] ?? "";
                  const total =
                    unit.trim() !== "" &&
                    Number.isFinite(Number.parseFloat(unit)) &&
                    line.qty.trim() !== ""
                      ? lineTotal(line.qty, unit)
                      : null;
                  return (
                    <Fragment key={`line-${lineIndex}-s-${supplierIndex}`}>
                      {/* The sheet's wide cell, written by hand on paper. */}
                      <td className={`${matrixCell} relative`}>
                        <CellSizer text={expression} />
                        <div className="absolute inset-0.5">
                          <Textarea
                            value={expression}
                            onChange={(e) =>
                              patchExpression(
                                supplierIndex,
                                lineIndex,
                                e.target.value
                              )
                            }
                            placeholder={t("expression")}
                            aria-label={`${t("expression")} ${supplierLetter(supplierIndex)}`}
                            rows={1}
                            className={cn(cellTextareaGrowClass, MATRIX_FIELD_MIN_HEIGHT, "h-full w-full")}
                          />
                        </div>
                      </td>
                      <td className={`${matrixCell} relative`}>
                        <div className="absolute inset-0.5">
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
                            className={cn(cellInputRightClass, "h-full w-full")}
                          />
                        </div>
                      </td>
                      {/* Derived: qty × unit price, never typed. */}
                      <td className={`${matrixCell} relative`}>
                        <div className="absolute inset-0.5 flex min-h-7 items-center justify-end text-xs tabular-nums">
                          {total !== null ? formatMoney(total, currency) : "—"}
                        </div>
                      </td>
                      {/* The per-item choice: ticking one block clears the
                          same line in every other block. */}
                      <td className={`${matrixCell} relative`}>
                        <div className="absolute inset-0.5 flex min-h-7 items-center justify-center">
                          <Checkbox
                            checked={winners[supplierIndex]?.[lineIndex] ?? false}
                            onCheckedChange={() =>
                              patchWinner(supplierIndex, lineIndex)
                            }
                            aria-label={`${t("winner")} ${supplierLetter(supplierIndex)}`}
                          />
                        </div>
                      </td>
                    </Fragment>
                  );
                })}
                <td className={`${matrixCell} relative`}>
                  <div className="absolute inset-0.5">
                    <Input
                      value={line.remark}
                      onChange={(e) =>
                        patchLine(lineIndex, { remark: e.target.value })
                      }
                      placeholder={t("remark")}
                      aria-label={t("remark")}
                      className={cn(cellInputClass, "h-full w-full")}
                    />
                  </div>
                </td>
              </tr>
            ))}

            {/* The official form leaves one empty row between the items and
                the totals. */}
            <tr>
              <td
                className={matrixCell}
                colSpan={3 + suppliers.length * SUPPLIER_SPAN + 1}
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
                  <div className="flex items-center justify-between gap-2 pr-2 text-xs font-bold">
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
                        colSpan={SUPPLIER_SPAN}
                      >
                        <div className="flex h-7 items-center justify-end text-xs font-bold tabular-nums">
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
                      colSpan={SUPPLIER_SPAN}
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
                        className={cn(
                          cellInputClass,
                          "h-7",
                          "w-full text-center font-normal"
                        )}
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
          {winnerCount === 0
            ? t("winnerHint")
            : `${t("awardedTotal")}: ${formatMoney(awarded, currency)}`}
        </span>
      </div>
    </div>
  );
}
