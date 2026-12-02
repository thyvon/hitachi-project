/** A PR line while it is being edited — qty/price stay raw strings. */
export type LineForm = {
  code: string;
  description: string;
  uom: string;
  currency: "USD" | "KHR";
  qty: string;
  priceUnit: string;
};

export const EMPTY_LINE: LineForm = {
  code: "",
  description: "",
  uom: "",
  currency: "USD",
  qty: "",
  priceUnit: "",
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

export function lineAmount(line: LineForm): number {
  return toNumber(line.qty) * toNumber(line.priceUnit);
}

export function hasLineError(line: LineForm): boolean {
  return (
    !line.description.trim() ||
    line.qty.trim() === "" ||
    toNumber(line.qty) <= 0 ||
    line.priceUnit.trim() === ""
  );
}
