/** A comparison line while it is being edited — qty stays a raw string. */
export type LineForm = {
  description: string;
  qty: string;
  remark: string;
};

/** One supplier column block: who quoted and on what terms. */
export type SupplierForm = {
  supplierName: string;
  paymentTerms: string;
};

export const EMPTY_LINE: LineForm = {
  description: "",
  qty: "",
  remark: "",
};

export const EMPTY_SUPPLIER: SupplierForm = {
  supplierName: "",
  paymentTerms: "",
};

export function toNumber(value: string): number {
  const parsed = Number.parseFloat(value);
  return Number.isFinite(parsed) ? parsed : 0;
}

export function toDateInput(date: Date | undefined): string | null {
  if (!date) return null;
  const year = date.getFullYear();
  const month = `${date.getMonth() + 1}`.padStart(2, "0");
  const day = `${date.getDate()}`.padStart(2, "0");
  return `${year}-${month}-${day}`;
}

export function toDate(value: string | null | undefined): Date | undefined {
  if (!value) return undefined;
  const [year, month, day] = value.split("-").map(Number);
  if (!year || !month || !day) return undefined;
  return new Date(year, month - 1, day);
}

/** Server-computed cell twin: qty × unit price, rounded like the API. */
export function lineTotal(qty: string, unitPrice: string): number {
  return Math.round(toNumber(qty) * toNumber(unitPrice) * 100) / 100;
}

/** The block's Total Amount: Σ over the lines of this one supplier. */
export function supplierTotal(
  qty: string[],
  prices: string[],
  lineCount: number
): number {
  let total = 0;
  for (let index = 0; index < lineCount; index++) {
    total += lineTotal(qty[index] ?? "", prices[index] ?? "");
  }
  return Math.round(total * 100) / 100;
}

export function hasLineError(line: LineForm): boolean {
  return !line.description.trim() || line.qty.trim() === "" || toNumber(line.qty) <= 0;
}

export function hasSupplierError(supplier: SupplierForm): boolean {
  return !supplier.supplierName.trim();
}

/**
 * The sheet's proportions in screen px, shared by the editable and the
 * read-only matrix so the two line up column for column. The print blade
 * carries the same ratios in millimetres — two supplier blocks fit a laptop
 * width without a horizontal scrollbar.
 */
export const INDEX_WIDTH = 32;
export const DESCRIPTION_WIDTH = 216;
export const QTY_WIDTH = 68;
export const REMARK_WIDTH = 108;
export const SUPPLIER_EXPRESSION_WIDTH = 160;
export const SUPPLIER_PRICE_WIDTH = 76;
export const SUPPLIER_TOTAL_WIDTH = 92;
export const SUPPLIER_GROUP_WIDTH =
  SUPPLIER_EXPRESSION_WIDTH + SUPPLIER_PRICE_WIDTH + SUPPLIER_TOTAL_WIDTH;
export const LEADING_COLUMNS_WIDTH =
  INDEX_WIDTH + DESCRIPTION_WIDTH + QTY_WIDTH + REMARK_WIDTH;

/**
 * Header and totals cells from the print sheet, so the grid still reads like
 * F-PM06-03-05. The item rows themselves use the line-items grid's tokens
 * (`@/components/line-items-table`) — every editable grid in the app shares
 * one cell style. Keep these two in sync with
 * `Modules/Procurement/resources/views/print/supplier-evaluation.blade.php`.
 */
export const printHead =
  "border border-border bg-muted/60 px-2 py-1.5 text-center text-sm font-medium align-middle";
export const printCell = "border border-border p-1 align-middle text-sm";

/**
 * Live twin of the sheet's wide cell — `(1 Unit 2.38$) 155 Unit *2.38$=368.28$` —
 * so the editor shows what will print. A preview only: the cell's stored
 * `expression` from the API stays the source of truth.
 */
export function cellExpression(
  qty: string,
  unitPrice: string,
  lineTotal: number
): string | null {
  if (qty.trim() === "" || unitPrice.trim() === "") return null;

  const parsedQty = Number.parseFloat(qty);
  const parsedUnit = Number.parseFloat(unitPrice);
  if (!Number.isFinite(parsedQty) || !Number.isFinite(parsedUnit)) return null;

  const unit = String(parsedUnit);
  const total = String(lineTotal);

  return `(1 Unit ${unit}$) ${String(parsedQty)} Unit *${unit}$=${total}$`;
}

/**
 * The sheet's group heading — Supplier A, Supplier B … by column position.
 * The printed form labels its supplier blocks this way; no stored field.
 */
export function supplierLetter(index: number): string {
  return ["A", "B", "C", "D", "E", "F"][index] ?? String(index + 1);
}

/**
 * Keeps a `string[][]` cell matrix — unit prices or hand-typed expressions —
 * rectangular after a line or a supplier is added or removed.
 */
export function alignCells(
  matrix: string[][],
  supplierCount: number,
  lineCount: number
): string[][] {
  return Array.from({ length: supplierCount }, (_, supplierIndex) =>
    Array.from(
      { length: lineCount },
      (_, lineIndex) => matrix[supplierIndex]?.[lineIndex] ?? ""
    )
  );
}
