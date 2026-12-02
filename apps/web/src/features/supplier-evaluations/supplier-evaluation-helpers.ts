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

export const fieldLabelClass =
  "w-36 shrink-0 text-left after:ml-1 after:content-[':']";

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

/** Keeps the price grid rectangular after a line or supplier is added/removed. */
export function alignPrices(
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
