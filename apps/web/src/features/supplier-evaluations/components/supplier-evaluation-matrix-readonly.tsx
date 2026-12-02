"use client";

import { Fragment } from "react";
import { useTranslations } from "next-intl";
import { formatMoney } from "@/lib/utils";
import type {
  SupplierEvaluationLineResource,
  SupplierEvaluationQuotationResource,
  SupplierEvaluationResource,
} from "@/lib/api/model";

/**
 * Cell styles lifted verbatim from the print sheet — keep in sync with
 * `Modules/Procurement/resources/views/print/supplier-evaluation.blade.php`
 * so the screen and the paper render the same grid.
 */
const printHead =
  "border border-border bg-muted/60 px-2 py-1.5 text-center text-sm font-medium align-middle";
const printCell = "border border-border p-1 align-middle text-sm";
/** Item rows run one step smaller than the header/totals rows. */
const printLineCell = "border border-border p-1 align-middle text-xs";

/** The sheet's `PrintFormatter::orDash()`: empty renders an em dash. */
function orDash(value: string | null | undefined): string {
  return !value ? "—" : value;
}

const LEADING_COLUMNS = 3;
const SUPPLIER_SPAN = 2;

/** Same mm proportions as the sheet, in screen px (1mm ≈ 3.78px). */
function columnWidths(supplierCount: number) {
  const nameWidth = supplierCount <= 2 ? 200 : supplierCount <= 3 ? 150 : 118;
  const priceWidth = supplierCount <= 2 ? 96 : supplierCount <= 3 ? 76 : 62;

  return { nameWidth, priceWidth, no: 40, description: 220, qty: 56, remark: 152 };
}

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
  const widths = columnWidths(supplierCount);
  const tableWidth =
    widths.no +
    widths.description +
    widths.qty +
    widths.remark +
    supplierCount * (widths.nameWidth + widths.priceWidth);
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
            <col style={{ width: widths.no }} />
            <col style={{ width: widths.description }} />
            <col style={{ width: widths.qty }} />
            {quotations.map((quotation) => (
              <Fragment key={`col-${quotation.id}`}>
                <col style={{ width: widths.nameWidth }} />
                <col style={{ width: widths.priceWidth }} />
              </Fragment>
            ))}
            <col style={{ width: widths.remark }} />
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
              {quotations.map((quotation) => (
                <th
                  key={`head-${quotation.id}`}
                  className={printHead}
                  colSpan={SUPPLIER_SPAN}
                >
                  {orDash(quotation.supplierName)}
                </th>
              ))}
              <th className={printHead} rowSpan={2}>
                {t("remark")}
              </th>
            </tr>
            <tr>
              {quotations.map((quotation) => (
                <Fragment key={`sub-${quotation.id}`}>
                  <th className={printHead}>{t("supplierName")}</th>
                  <th className={printHead}>{t("price")}</th>
                </Fragment>
              ))}
            </tr>
          </thead>
          <tbody>
            {lines.map((line, lineIndex) => (
              <tr key={line.id}>
                <td
                  className={`${printLineCell} text-center text-muted-foreground`}
                >
                  {lineIndex + 1}
                </td>
                <td className={printLineCell}>
                  <div className="min-h-5 whitespace-pre-wrap break-words">
                    {orDash(line.description)}
                  </div>
                </td>
                <td className={`${printLineCell} text-center tabular-nums`}>
                  {String(line.qty)}
                </td>
                {quotations.map((quotation) => {
                  const cell = cellOf(quotation, line.id);
                  return (
                    <Fragment key={`cell-${line.id}-${quotation.id}`}>
                      <td className={printLineCell}>
                        <div className="min-h-5 break-words">
                          {cell?.expression ?? "—"}
                        </div>
                      </td>
                      <td
                        className={`${printLineCell} text-right tabular-nums`}
                      >
                        {cell ? formatMoney(cell.lineTotal, "USD") : "—"}
                      </td>
                    </Fragment>
                  );
                })}
                <td className={printLineCell}>
                  <div className="min-h-5 break-words">
                    {orDash(line.remark)}
                  </div>
                </td>
              </tr>
            ))}

            {/* The official form leaves one empty row before the totals. */}
            <tr>
              <td className={printLineCell} colSpan={colCount}>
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
