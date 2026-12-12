"use client";

import { Fragment } from "react";
import { useTranslations } from "next-intl";
import { formatMoney } from "@/lib/utils";
import { bodyCell } from "@/components/line-items-table";
import type {
  SupplierEvaluationLineResource,
  SupplierEvaluationQuotationResource,
  SupplierEvaluationResource,
} from "@/lib/api/model";
import {
  DESCRIPTION_WIDTH,
  INDEX_WIDTH,
  LEADING_COLUMNS_WIDTH,
  QTY_WIDTH,
  REMARK_WIDTH,
  SUPPLIER_EXPRESSION_WIDTH,
  SUPPLIER_GROUP_WIDTH,
  SUPPLIER_PRICE_WIDTH,
  SUPPLIER_TOTAL_WIDTH,
  printCell,
  printHead,
  supplierLetter,
} from "../supplier-evaluation-helpers";

/** The sheet's `PrintFormatter::orDash()`: empty renders an em dash. */
function orDash(value: string | null | undefined): string {
  return !value ? "—" : value;
}

const LEADING_COLUMNS = 3;
/** Expression, Price and Line Total — the sheet's three cells per block. */
const SUPPLIER_SPAN = 3;

interface SupplierEvaluationMatrixReadOnlyProps {
  evaluation: SupplierEvaluationResource;
}

/** The F-PM06-03-05 matrix, read-only: same columns, rows and totals. */
export function SupplierEvaluationMatrixReadOnly({
  evaluation,
}: SupplierEvaluationMatrixReadOnlyProps) {
  const t = useTranslations("supplierEvaluations.form");

  const lines: SupplierEvaluationLineResource[] = [...(evaluation.lines ?? [])];
  const quotations: SupplierEvaluationQuotationResource[] = [
    ...(evaluation.quotations ?? []),
  ].sort((a, b) => a.position - b.position);

  const supplierCount = Math.max(quotations.length, 1);
  const tableWidth =
    LEADING_COLUMNS_WIDTH + supplierCount * SUPPLIER_GROUP_WIDTH;
  const colCount = LEADING_COLUMNS + supplierCount * SUPPLIER_SPAN + 1;

  /** The cell of one supplier on one line — null when the cell is missing. */
  const cellOf = (quotation: SupplierEvaluationQuotationResource, lineId: string) =>
    quotation.prices?.find((price) => price.lineId === lineId);

  return (
    <div className="min-w-0 space-y-3">
      <div className="w-full max-w-full overflow-x-auto border border-border">
        <table
          className="w-full table-fixed border-collapse text-sm"
          style={{ minWidth: tableWidth }}
        >
          <colgroup>
            <col style={{ width: INDEX_WIDTH }} />
            <col style={{ width: DESCRIPTION_WIDTH }} />
            <col style={{ width: QTY_WIDTH }} />
            {quotations.map((quotation) => (
              <Fragment key={`col-${quotation.id}`}>
                <col style={{ width: SUPPLIER_EXPRESSION_WIDTH }} />
                <col style={{ width: SUPPLIER_PRICE_WIDTH }} />
                <col style={{ width: SUPPLIER_TOTAL_WIDTH }} />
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
                {t("description")}
              </th>
              <th className={printHead} rowSpan={2}>
                {t("qty")}
              </th>
              {quotations.map((quotation, index) => (
                <th
                  key={`head-${quotation.id}`}
                  className={printHead}
                  colSpan={SUPPLIER_SPAN}
                >
                  {t("supplierGroup", { n: supplierLetter(index) })}
                </th>
              ))}
              <th className={printHead} rowSpan={2}>
                {t("remark")}
              </th>
            </tr>
            <tr>
              {quotations.map((quotation) => (
                <Fragment key={`sub-${quotation.id}`}>
                  <th className={printHead}>{orDash(quotation.supplierName)}</th>
                  <th className={printHead}>{t("price")}</th>
                  <th className={printHead}>{t("lineTotal")}</th>
                </Fragment>
              ))}
            </tr>
          </thead>
          <tbody>
            {lines.map((line, lineIndex) => (
              <tr key={line.id}>
                <td className="border border-border p-1 align-middle text-center text-sm text-muted-foreground">
                  {lineIndex + 1}
                </td>
                <td className={bodyCell}>
                  <div className="min-h-5 whitespace-pre-wrap break-words">
                    {orDash(line.description)}
                  </div>
                </td>
                <td className={`${bodyCell} text-right tabular-nums`}>
                  {String(line.qty)}
                </td>
                {quotations.map((quotation) => {
                  const cell = cellOf(quotation, line.id);
                  return (
                    <Fragment key={`cell-${line.id}-${quotation.id}`}>
                      <td className={bodyCell}>
                        <div className="min-h-5 whitespace-pre-wrap break-words">
                          {cell?.expression ?? "—"}
                        </div>
                      </td>
                      <td className={`${bodyCell} text-right tabular-nums`}>
                        {cell ? String(cell.unitPrice) : "—"}
                      </td>
                      <td className={`${bodyCell} text-right tabular-nums`}>
                        {cell ? formatMoney(cell.lineTotal, "USD") : "—"}
                      </td>
                    </Fragment>
                  );
                })}
                <td className={bodyCell}>
                  <div className="min-h-5 break-words">
                    {orDash(line.remark)}
                  </div>
                </td>
              </tr>
            ))}

            {/* The official form leaves one empty row before the totals. */}
            <tr>
              <td className={bodyCell} colSpan={colCount}>
                {"\u00A0"}
              </td>
            </tr>

            <tr className="border-t-2 border-border">
              <td
                className={`${printCell} bg-muted/20 text-right font-bold`}
                colSpan={LEADING_COLUMNS}
              >
                <div className="pr-2">{t("totalAmount")}</div>
              </td>
              {quotations.map((quotation) => (
                <td
                  key={`total-${quotation.id}`}
                  className={`${printCell} text-right font-bold tabular-nums`}
                  colSpan={SUPPLIER_SPAN}
                >
                  {formatMoney(quotation.totalAmount, "USD")}
                </td>
              ))}
              <td className={printCell} />
            </tr>

            <tr>
              <td
                className={`${printCell} bg-muted/20 text-right font-bold`}
                colSpan={LEADING_COLUMNS}
              >
                <div className="pr-2">{t("paymentTerms")}</div>
              </td>
              {quotations.map((quotation) => (
                <td
                  key={`terms-${quotation.id}`}
                  className={`${printCell} text-center font-bold`}
                  colSpan={SUPPLIER_SPAN}
                >
                  {orDash(quotation.paymentTerms)}
                </td>
              ))}
              <td className={printCell} />
            </tr>
          </tbody>
        </table>
      </div>

      {evaluation.note ? (
        <div className="border border-border px-2 py-1.5 text-sm">
          <span className="font-semibold">{t("noted")}</span> {evaluation.note}
        </div>
      ) : null}
    </div>
  );
}
