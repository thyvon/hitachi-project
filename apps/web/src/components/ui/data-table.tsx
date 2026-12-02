"use client"

import * as React from "react"
import {
  useTable,
  FlexRender,
  type ColumnDef,
  type ColumnFiltersState,
  type ColumnVisibilityState,
  type PaginationState,
  type RowData,
  type SortingState,
  type TableOptions,
  type Updater,
} from "@tanstack/react-table"
import { useTranslations } from "next-intl"
import { Loader2 } from "lucide-react"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table"
import { features, type DataTableFeatures } from "./data-table-features"
import { DataTablePagination } from "./data-table-pagination"
import { DataTableToolbar } from "./data-table-toolbar"

interface FilterOption {
  label: string
  value: string
}

/** Parent-owned pagination (0-based page) for server-side tables. */
export interface DataTableServerPagination {
  page: number
  perPage: number
  total: number
  onPaginationChange: (next: { page: number; perPage: number }) => void
}

/** Parent-owned search value (sent to the API instead of a column filter). */
export interface DataTableServerSearch {
  value: string
  onChange: (value: string) => void
}

/** Parent-owned sorting (applied by the API instead of the row model). */
export interface DataTableServerSorting {
  sorting: SortingState
  onSortingChange: (next: SortingState) => void
}

interface DataTableProps<TData extends RowData> {
  columns: ColumnDef<DataTableFeatures, TData>[]
  data: TData[]
  /** Client mode: TanStack filters this column locally. */
  searchColumn?: string
  searchPlaceholder?: string
  /**
   * Toolbar status filter. Client mode: merged into columnFilters and applied
   * locally. Server mode (serverPagination/serverSearch/serverSorting present):
   * the prop value is UI state only — send it to the API yourself; the table
   * sets manualFiltering so the already-filtered page is not re-filtered.
   */
  filterColumn?: string
  filterValue?: string
  onFilterChange?: (value: string) => void
  filterOptions?: FilterOption[]
  filterPlaceholder?: string
  toolbar?: React.ReactNode
  serverPagination?: DataTableServerPagination
  serverSearch?: DataTableServerSearch
  serverSorting?: DataTableServerSorting
  /** In-flight server request (e.g. query.isFetching) — shows a centered spinner over the table. */
  loading?: boolean
}

export function DataTable<TData extends RowData>({
  columns,
  data,
  searchColumn,
  searchPlaceholder,
  filterColumn,
  filterValue,
  onFilterChange,
  filterOptions,
  filterPlaceholder,
  toolbar,
  serverPagination,
  serverSearch,
  serverSorting,
  loading = false,
}: DataTableProps<TData>) {
  const t = useTranslations("common")
  const [sorting, setSorting] = React.useState<SortingState>([])
  const [columnFilters, setColumnFilters] =
    React.useState<ColumnFiltersState>([])
  const [columnVisibility, setColumnVisibility] =
    React.useState<ColumnVisibilityState>({})
  const [rowSelection, setRowSelection] = React.useState({})

  const isServerMode = Boolean(serverPagination || serverSearch || serverSorting)
  const parentOwnsFilter = Boolean(filterColumn && onFilterChange)

  // Toolbar status filter (parent-owned via filterValue) merged into the
  // columnFilters state. Its id is always excluded from the internal state so
  // the prop value stays the single source of truth for that column.
  // In server mode the parent sends the filter to the API, so the merge is
  // UI-only and manualFiltering keeps TanStack from re-filtering the page.
  const mergedColumnFilters = React.useMemo<ColumnFiltersState>(() => {
    if (!filterColumn) return columnFilters
    const others = columnFilters.filter((f) => f.id !== filterColumn)
    if (!filterValue || filterValue === "all") return others
    if (isServerMode && parentOwnsFilter) return others
    return [...others, { id: filterColumn, value: filterValue }]
  }, [columnFilters, filterColumn, filterValue, isServerMode, parentOwnsFilter])

  const options: TableOptions<DataTableFeatures, TData> = {
    features,
    data,
    columns,
    onColumnFiltersChange: setColumnFilters,
    onColumnVisibilityChange: setColumnVisibility,
    onRowSelectionChange: setRowSelection,
    initialState: {
      pagination: { pageIndex: 0, pageSize: 20 },
    },
    state: {
      columnFilters: mergedColumnFilters,
      columnVisibility,
      rowSelection,
      ...(serverSorting
        ? { sorting: serverSorting.sorting }
        : { sorting }),
      ...(serverPagination
        ? {
            pagination: {
              pageIndex: serverPagination.page,
              pageSize: serverPagination.perPage,
            } satisfies PaginationState,
          }
        : {}),
    },
    ...(serverSorting
      ? {
          manualSorting: true,
          onSortingChange: (updater: Updater<SortingState>) => {
            const next =
              typeof updater === "function"
                ? updater(serverSorting.sorting)
                : updater
            serverSorting.onSortingChange(next)
          },
        }
      : {
          onSortingChange: setSorting,
        }),
    ...(isServerMode && parentOwnsFilter
      ? { manualFiltering: true }
      : {}),
    ...(serverPagination
      ? {
          manualPagination: true,
          rowCount: serverPagination.total,
          autoResetPageIndex: false,
          onPaginationChange: (updater: Updater<PaginationState>) => {
            const next =
              typeof updater === "function"
                ? updater({
                    pageIndex: serverPagination.page,
                    pageSize: serverPagination.perPage,
                  })
                : updater
            serverPagination.onPaginationChange({
              page: next.pageIndex,
              perPage: next.pageSize,
            })
          },
        }
      : {}),
  }

  const table = useTable(options)

  const showToolbar = Boolean(searchColumn || serverSearch)
  const searchValue = serverSearch
    ? serverSearch.value
    : searchColumn
      ? ((table.getColumn(searchColumn)?.getFilterValue() as string) ?? "")
      : ""
  const handleSearchChange = serverSearch
    ? serverSearch.onChange
    : searchColumn
      ? (value: string) => table.getColumn(searchColumn)?.setFilterValue(value)
      : undefined

  return (
    <div className="flex min-h-0 flex-1 flex-col space-y-4">
      {showToolbar && (
        <DataTableToolbar
          searchValue={searchValue}
          onSearchChange={handleSearchChange}
          searchPlaceholder={searchPlaceholder}
          filterColumn={filterColumn}
          filterValue={filterValue}
          onFilterChange={onFilterChange}
          filterOptions={filterOptions}
          filterPlaceholder={filterPlaceholder}
        >
          {toolbar}
        </DataTableToolbar>
      )}
      <div
        className="relative flex min-h-0 flex-1 flex-col overflow-hidden rounded-md border"
        aria-busy={loading || undefined}
      >
        <Table containerClassName="min-h-0 flex-1 overflow-y-auto print:overflow-x-visible print:overflow-y-visible">
          <TableHeader className="[&>tr>th]:sticky [&>tr>th]:top-0 [&>tr>th]:z-10 [&>tr>th]:border-b [&>tr>th]:bg-background">
            {table.getHeaderGroups().map((headerGroup) => (
              <TableRow key={headerGroup.id}>
                {headerGroup.headers.map((header) => (
                  <TableHead key={header.id}>
                    {header.isPlaceholder ? null : (
                      <FlexRender header={header} />
                    )}
                  </TableHead>
                ))}
              </TableRow>
            ))}
          </TableHeader>
          <TableBody>
            {table.getRowModel().rows?.length ? (
              table.getRowModel().rows.map((row) => (
                <TableRow
                  key={row.id}
                  data-state={row.getIsSelected() && "selected"}
                >
                  {row.getVisibleCells().map((cell) => (
                    <TableCell key={cell.id}>
                      <FlexRender cell={cell} />
                    </TableCell>
                  ))}
                </TableRow>
              ))
            ) : (
              <TableRow>
                <TableCell
                  colSpan={columns.length}
                  className="h-24 text-center"
                >
                  No results.
                </TableCell>
              </TableRow>
            )}
          </TableBody>
        </Table>
        {loading && (
          <div
            role="status"
            className="absolute inset-0 z-10 flex items-center justify-center bg-background/60"
          >
            <Loader2 className="size-5 animate-spin text-muted-foreground" />
            <span className="sr-only">{t("loading")}</span>
          </div>
        )}
      </div>
      <DataTablePagination table={table} />
    </div>
  )
}
