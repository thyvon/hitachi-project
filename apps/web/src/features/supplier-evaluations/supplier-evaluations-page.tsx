"use client";

import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { useRouter } from "next/navigation";
import { useTranslations } from "next-intl";
import { toast } from "sonner";
import { createColumnHelper, type ColumnDef } from "@tanstack/react-table";
import { Eye, MoreHorizontal, Pencil, Plus, Trash2 } from "lucide-react";
import {
  procurementSupplierEvaluationsDestroy,
  procurementSupplierEvaluationsIndex,
} from "@/lib/api/supplier-evaluation/supplier-evaluation";
import type { SupplierEvaluationResource } from "@/lib/api/model";
import type { ProcurementSupplierEvaluationsIndexStatus } from "@/lib/api/model/procurementSupplierEvaluationsIndexStatus";
import { unwrap, unwrapWithMeta, withAuth } from "@/lib/api-client";
import { DataTable } from "@/components/ui/data-table";
import { DataTableSkeleton } from "@/components/ui/data-table-skeleton";
import { DataTableColumnHeader } from "@/components/ui/data-table-column-header";
import { type DataTableFeatures } from "@/components/ui/data-table-features";
import { Button } from "@/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { useDebouncedValue } from "@/hooks/use-debounced-value";
import { useMe } from "@/hooks/use-me";
import { formatDate, formatMoney } from "@/lib/utils";
import { SupplierEvaluationStatusBadge } from "./components/supplier-evaluation-status-badge";
import { DeleteSupplierEvaluationDialog } from "./components/delete-supplier-evaluation-dialog";

type SupplierEvaluationRow = {
  id: string;
  code: string;
  evaluationDate: string;
  subject: string;
  awardedTotal: number;
  status: string;
  createdById: number | null;
};

type SupplierEvaluationsPage = {
  data: SupplierEvaluationRow[];
  meta?: { page: number; perPage: number; total: number };
};

function toRow(resource: SupplierEvaluationResource): SupplierEvaluationRow {
  return {
    id: resource.id,
    code: resource.code,
    evaluationDate: resource.evaluationDate,
    subject: resource.subject,
    awardedTotal: resource.awardedTotal,
    status: resource.status,
    createdById: resource.createdById ?? null,
  };
}

const columnHelper = createColumnHelper<DataTableFeatures, SupplierEvaluationRow>();

function useSupplierEvaluationColumns({
  canManage,
  currentUserId,
  onView,
  onEdit,
  onDelete,
}: {
  canManage: boolean;
  currentUserId: number | null;
  onView: (row: SupplierEvaluationRow) => void;
  onEdit: (row: SupplierEvaluationRow) => void;
  onDelete: (row: SupplierEvaluationRow) => void;
}): ColumnDef<DataTableFeatures, SupplierEvaluationRow>[] {
  const tc = useTranslations("supplierEvaluations.columns");
  const tt = useTranslations("supplierEvaluations.table");

  return [
    columnHelper.accessor("code", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("code")} />
      ),
      cell: ({ row }) => (
        <span className="font-mono text-xs">{row.getValue("code")}</span>
      ),
    }),
    columnHelper.accessor("evaluationDate", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("evaluationDate")} />
      ),
      cell: ({ row }) => (
        <span className="text-muted-foreground">
          {formatDate(row.getValue("evaluationDate"))}
        </span>
      ),
    }),
    columnHelper.accessor("subject", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("subject")} />
      ),
      cell: ({ row }) => (
        <span className="block truncate" title={row.getValue("subject")}>
          {row.getValue("subject")}
        </span>
      ),
    }),
    columnHelper.accessor("awardedTotal", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("totalAmount")} />
      ),
      cell: ({ row }) => (
        <span className="tabular-nums">
          {formatMoney(Number(row.getValue("awardedTotal")), "USD")}
        </span>
      ),
    }),
    columnHelper.accessor("status", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("status")} />
      ),
      cell: ({ row }) => (
        <SupplierEvaluationStatusBadge status={row.getValue("status") as string} />
      ),
    }),
    columnHelper.display({
      id: "actions",
      enableSorting: false,
      enableHiding: false,
      cell: ({ row }) => {
        const evaluation = row.original;
        // Mirrors the API policy: supplier-evaluations.manage AND owner may
        // write; edit/delete while draft (no manual status endpoint).
        const isOwner =
          evaluation.createdById !== null &&
          currentUserId !== null &&
          Number(evaluation.createdById) === currentUserId;
        const canAct = canManage && isOwner;
        const canEdit = canAct && evaluation.status === "draft";
        const canDelete = canAct && evaluation.status === "draft";
        return (
          <DropdownMenu>
            <DropdownMenuTrigger
              render={<Button variant="ghost" className="size-8 p-0" />}
            >
              <span className="sr-only">{tt("openMenu")}</span>
              <MoreHorizontal className="size-4" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              <DropdownMenuGroup>
                <DropdownMenuItem onClick={() => onView(evaluation)}>
                  <Eye className="mr-2 size-4" />
                  {tt("view")}
                </DropdownMenuItem>
                {canEdit ? (
                  <DropdownMenuItem onClick={() => onEdit(evaluation)}>
                    <Pencil className="mr-2 size-4" />
                    {tt("edit")}
                  </DropdownMenuItem>
                ) : null}
                {canDelete ? (
                  <DropdownMenuItem
                    className="text-destructive"
                    onClick={() => onDelete(evaluation)}
                  >
                    <Trash2 className="mr-2 size-4" />
                    {tt("deleteDocument")}
                  </DropdownMenuItem>
                ) : null}
              </DropdownMenuGroup>
            </DropdownMenuContent>
          </DropdownMenu>
        );
      },
    }),
  ] as ColumnDef<DataTableFeatures, SupplierEvaluationRow>[];
}

export function SupplierEvaluationsPage() {
  const router = useRouter();
  const tt = useTranslations("supplierEvaluations.table");
  const qc = useQueryClient();
  const meQuery = useMe();
  const permissions = (meQuery.data?.permissions ?? []) as string[];
  const canManage = permissions.includes("supplier-evaluations.manage");
  const currentUserId = meQuery.data?.id ?? null;
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [page, setPage] = useState(0);
  const [perPage, setPerPage] = useState(20);
  const [deleteTarget, setDeleteTarget] = useState<SupplierEvaluationRow | null>(null);

  const debouncedSearch = useDebouncedValue(search, 300);

  const deleteMutation = useMutation({
    mutationFn: async (id: string) =>
      unwrap(await procurementSupplierEvaluationsDestroy(id, withAuth())),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["supplierEvaluations"] });
      setDeleteTarget(null);
      toast.success(tt("deleted"));
    },
  });

  const query = useQuery({
    queryKey: ["supplierEvaluations", debouncedSearch, statusFilter, page, perPage],
    queryFn: async (): Promise<SupplierEvaluationsPage> => {
      const response = await procurementSupplierEvaluationsIndex(
        {
          search: debouncedSearch || undefined,
          status:
            statusFilter === "all"
              ? undefined
              : (statusFilter as ProcurementSupplierEvaluationsIndexStatus),
          page: page + 1,
          per_page: perPage,
        },
        withAuth(),
      );
      const envelope = unwrapWithMeta<
        unknown,
        { page: number; perPage: number; total: number }
      >(response);
      const resources = (envelope.data ?? []) as SupplierEvaluationResource[];
      return {
        data: resources.map(toRow),
        meta: envelope.meta,
      };
    },
    placeholderData: keepPreviousData,
    retry: false,
  });

  const columns = useSupplierEvaluationColumns({
    canManage,
    currentUserId,
    onView: (row) => router.push(`/supplier-evaluations/${row.id}`),
    onEdit: (row) => router.push(`/supplier-evaluations/${row.id}/edit`),
    onDelete: setDeleteTarget,
  });

  if (query.isPending) {
    return <DataTableSkeleton columns={6} actions={1} />;
  }

  if (query.isError) {
    const status = (query.error as { statusCode?: number }).statusCode;
    if (status === 401) {
      router.push("/login");
      return null;
    }
    return (
      <div className="p-8 text-destructive">
        {(query.error as Error).message || tt("loadFailed")}
      </div>
    );
  }

  const meta = query.data?.meta ?? { page: page + 1, perPage, total: 0 };
  const rows = query.data?.data ?? [];

  return (
    <div className="flex min-h-0 min-w-0 flex-1 flex-col">
      <DataTable
        columns={columns}
        data={rows}
        loading={query.isFetching}
        serverSearch={{
          value: search,
          onChange: (value) => {
            setSearch(value);
            setPage(0);
          },
        }}
        serverPagination={{
          page,
          perPage,
          total: meta.total,
          onPaginationChange: (next) => {
            setPage(next.page);
            setPerPage(next.perPage);
          },
        }}
        filterColumn="status"
        filterValue={statusFilter}
        onFilterChange={(value) => {
          setStatusFilter(value);
          setPage(0);
        }}
        filterOptions={[
          { label: tt("draft"), value: "draft" },
          { label: tt("inReview"), value: "in_review" },
          { label: tt("approved"), value: "approved" },
          { label: tt("rejected"), value: "rejected" },
          { label: tt("returned"), value: "returned" },
        ]}
        filterPlaceholder={tt("allStatuses")}
        searchPlaceholder={tt("searchPlaceholder")}
        toolbar={
          <div className="flex flex-wrap items-center gap-2">
            {canManage ? (
              <Button
                type="button"
                onClick={() => router.push("/supplier-evaluations/new")}
              >
                <Plus className="mr-2 size-4" />
                {tt("newTitle")}
              </Button>
            ) : null}
          </div>
        }
      />

      <DeleteSupplierEvaluationDialog
        open={!!deleteTarget}
        code={deleteTarget?.code ?? null}
        title={tt("deleteDocumentTitle")}
        pending={deleteMutation.isPending}
        onOpenChange={(open) => !open && setDeleteTarget(null)}
        onConfirm={() => deleteTarget && deleteMutation.mutate(deleteTarget.id)}
      />
    </div>
  );
}
