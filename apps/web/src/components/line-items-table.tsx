"use client";

import type { ReactNode } from "react";
import { Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { RequiredMark } from "@/components/required-mark";
import { cn } from "@/lib/utils";

export const headCell =
  "border border-border bg-muted/60 px-2 py-1.5 text-left text-sm font-medium";
/**
 * `align-middle` (procurement-system ships `align-top` here): cells that do
 * not fill the row — plain text like Description — must sit on the same line
 * level as the `h-8` wrapped cells instead of clinging to the top edge.
 */
export const bodyCell = "border border-border p-1 align-middle text-sm";
/** Fixed 32px so every editable cell in a row shares one height token. */
export const cellInputClass =
  "h-8 rounded-none border-border/60 bg-background px-1.5 text-xs shadow-none placeholder:text-xs md:text-xs";
export const cellInputRightClass = `${cellInputClass} text-right`;
/** Textarea cells must not grow past the row — field-sizing-content would. */
export const cellTextareaClass =
  "h-8 min-h-8! rounded-none border-border/60 bg-background px-1.5 py-[5px] text-xs shadow-none resize-none overflow-hidden placeholder:text-xs md:text-xs";
/**
 * Same cell, but the row grows with the text: no fixed `h-8`, so the base
 * `field-sizing-content` expands it when the value wraps (the invoice form's
 * pattern). `overflow-hidden` keeps the caret scrolling inside the field
 * instead of drawing a scrollbar — the cell's height is already set by the
 * sheet cell's invisible twin, so the text always fits.
 */
export const cellTextareaGrowClass =
  "min-h-8! rounded-none border-border/60 bg-background px-1.5 py-[5px] text-xs shadow-none resize-none overflow-hidden placeholder:text-xs md:text-xs";

const ALIGN_CLASS: Record<string, string> = {
  left: "text-left",
  right: "text-right",
  center: "text-center",
};

const WIDTH_PX: Record<string, number> = {
  "w-8": 32,
  "w-10": 40,
  "w-20": 80,
  "w-24": 96,
  "w-28": 112,
  "w-32": 128,
  "w-36": 144,
  "w-40": 160,
  "w-44": 176,
  "w-48": 192,
  "w-56": 224,
  "w-64": 256,
  "w-72": 288,
  "w-80": 320,
  "w-96": 384,
};

const DESCRIPTION_MIN_WIDTH = 256;
const INDEX_COLUMN_WIDTH = 32;
const ACTIONS_COLUMN_WIDTH = 40;

export type LineItemsColumn<T> = {
  key: string;
  label: string;
  width?: string;
  align?: "left" | "right" | "center";
  required?: boolean;
  minWidth?: number;
  cell: (row: T, index: number) => ReactNode;
};

export type LineItemsSummary = {
  key: string;
  label: string;
  value: ReactNode;
  strong?: boolean;
};

export interface LineItemsTableProps<T> {
  columns: LineItemsColumn<T>[];
  rows: T[];
  rowKey: (row: T, index: number) => string;
  disabled?: boolean;
  showIndex?: boolean;
  actionsLabel?: string;
  actions?: (row: T, index: number) => ReactNode;
  onRemove?: (index: number) => void;
  minRows?: number;
  removeLabel?: string;
  summary?: LineItemsSummary[];
  footerLeading?: ReactNode;
  minWidth?: number;
}

/** Spreadsheet-flavoured editable grid for line editors. */
export function LineItemsTable<T>({
  columns,
  rows,
  rowKey,
  disabled = false,
  showIndex = false,
  actionsLabel,
  actions,
  onRemove,
  minRows = 1,
  removeLabel,
  summary,
  footerLeading,
  minWidth,
}: LineItemsTableProps<T>) {
  const hasActions = Boolean(actions) || Boolean(onRemove);
  const canRemove = !disabled && rows.length > minRows;
  const fixedWidth = columns.reduce(
    (sum, column) => sum + (column.width ? (WIDTH_PX[column.width] ?? 0) : 0),
    0,
  );
  const flexibleColumns = columns.filter((column) => !column.width);
  const tableWidth =
    fixedWidth +
    flexibleColumns.reduce(
      (sum, column) => sum + (column.minWidth ?? DESCRIPTION_MIN_WIDTH),
      0,
    ) +
    (showIndex ? INDEX_COLUMN_WIDTH : 0) +
    (hasActions ? ACTIONS_COLUMN_WIDTH : 0);

  function handleGridKeyDown(
    event: React.KeyboardEvent<HTMLTableSectionElement>,
  ) {
    const keys = ["ArrowUp", "ArrowDown", "ArrowLeft", "ArrowRight", "Enter"];
    if (!keys.includes(event.key)) return;

    const target = event.target as HTMLElement;
    const cell = target.closest("td");
    if (!cell || !cell.closest("tbody")) return;

    if (
      document.querySelector('[data-slot="combobox-content"][data-open]')
    ) {
      return;
    }

    const isTextEntry =
      target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement;
    const isNumberInput =
      target instanceof HTMLInputElement && target.type === "number";

    if (
      isTextEntry &&
      !isNumberInput &&
      (event.key === "ArrowLeft" || event.key === "ArrowRight")
    ) {
      const value = target.value;
      const start = target.selectionStart ?? 0;
      const end = target.selectionEnd ?? 0;
      if (event.key === "ArrowLeft" && (start > 0 || end > 0)) return;
      if (event.key === "ArrowRight" && (start < value.length || end < value.length)) {
        return;
      }
    }

    if (event.key === "Enter" && target instanceof HTMLTextAreaElement) return;

    const row = cell.parentElement as HTMLTableRowElement | null;
    const body = row?.parentElement as HTMLTableSectionElement | null;
    if (!row || !body) return;

    const rowsEls = Array.from(body.rows);
    const rowIndex = rowsEls.indexOf(row);
    const cellIndex = cell.cellIndex;

    const sameRow = event.key === "ArrowLeft" || event.key === "ArrowRight";
    const nextRowIndex = sameRow
      ? rowIndex
      : event.key === "ArrowUp"
        ? rowIndex - 1
        : rowIndex + 1;
    const nextCellIndex = sameRow
      ? cellIndex + (event.key === "ArrowLeft" ? -1 : 1)
      : cellIndex;

    const nextRowEl = rowsEls[nextRowIndex];
    const nextCell = nextRowEl?.cells[nextCellIndex] as HTMLElement | undefined;
    if (!nextCell) return;

    const focusable = nextCell.querySelector<HTMLElement>(
      'input:not([disabled]), textarea:not([disabled]), button:not([disabled]), [tabindex]:not([tabindex="-1"])',
    );
    if (!focusable) return;

    event.preventDefault();
    event.stopPropagation();
    focusable.focus();
    if (
      focusable instanceof HTMLInputElement &&
      (focusable.type === "text" || focusable.type === "")
    ) {
      const atEnd = event.key === "ArrowLeft" || event.key === "ArrowUp";
      const pos = atEnd ? focusable.value.length : 0;
      focusable.setSelectionRange(pos, pos);
    }
  }

  return (
    <div className="w-full">
      <div className="w-full overflow-x-auto border border-border">
        <table
          className="w-full border-collapse text-sm table-fixed"
          style={{ width: "100%", minWidth: minWidth ?? tableWidth }}
        >
          <colgroup>
            {showIndex ? <col className="w-8" /> : null}
            {columns.map((column) => (
              <col key={column.key} className={column.width} />
            ))}
            {hasActions ? <col className="w-10" /> : null}
          </colgroup>
          <thead>
            <tr>
              {showIndex ? <th className={headCell} /> : null}
              {columns.map((column) => (
                <th
                  key={column.key}
                  className={cn(headCell, ALIGN_CLASS[column.align ?? "left"])}
                >
                  {column.label} {column.required ? <RequiredMark /> : null}
                </th>
              ))}
              {hasActions ? (
                <th className={cn(headCell, "text-center")}>{actionsLabel}</th>
              ) : null}
            </tr>
          </thead>
          <tbody onKeyDownCapture={handleGridKeyDown}>
            {rows.map((row, index) => (
              <tr
                key={rowKey(row, index)}
                className="border-b border-border hover:bg-muted/30"
              >
                {showIndex ? (
                  <td className="border border-border p-1 align-middle text-center text-sm text-muted-foreground">
                    {index + 1}
                  </td>
                ) : null}
                {columns.map((column) => (
                  <td key={column.key} className={bodyCell}>
                    {column.cell(row, index)}
                  </td>
                ))}
                {hasActions ? (
                  <td className="border border-border p-1 align-middle text-center text-sm">
                    <div className="flex h-8 items-center justify-center">
                      {actions?.(row, index)}
                      {onRemove ? (
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon-xs"
                          onClick={() => onRemove(index)}
                          disabled={!canRemove}
                          aria-label={`${removeLabel ?? "Remove"} ${index + 1}`}
                          className="text-muted-foreground hover:text-destructive"
                        >
                          <Trash2 className="size-3.5" />
                        </Button>
                      ) : null}
                    </div>
                  </td>
                ) : null}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {summary && summary.length > 0 ? (
        <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 border border-t-0 border-border bg-muted/20 p-2">
          {footerLeading ?? null}
          <div className="ml-auto flex min-w-56 flex-col gap-1">
            {summary.map((row, index) => {
              const divider = row.strong && !summary[index - 1]?.strong;
              return (
                <div
                  key={row.key}
                  className={`flex items-center justify-between gap-8 text-sm${
                    divider ? " mt-1 border-t border-border pt-1.5" : ""
                  }`}
                >
                  <span
                    className={
                      row.strong ? "font-semibold" : "text-muted-foreground"
                    }
                  >
                    {row.label}
                  </span>
                  <span
                    className={`tabular-nums text-right${
                      row.strong ? " text-base font-semibold" : ""
                    }`}
                  >
                    {row.value}
                  </span>
                </div>
              );
            })}
          </div>
        </div>
      ) : null}
    </div>
  );
}
