"use client";

import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { useRouter } from "next/navigation";
import { useTranslations } from "next-intl";
import { toast } from "sonner";
import { createColumnHelper, type ColumnDef } from "@tanstack/react-table";
import { Ban, Eye, MoreHorizontal, Pencil, Plus, Trash2 } from "lucide-react";
import {
  procurementPurchaseRequestsDestroy,
  procurementPurchaseRequestsIndex,
  procurementPurchaseRequestsStatus,
} from "@/lib/api/purchase-request/purchase-request";
import type { PurchaseRequestResource } from "@/lib/api/model";
import type { ProcurementPurchaseRequestsIndexStatus } from "@/lib/api/model/procurementPurchaseRequestsIndexStatus";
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
import { PurchaseRequestStatusBadge } from "./components/purchase-request-status-badge";
import { CancelPurchaseRequestDialog } from "./components/cancel-purchase-request-dialog";
import { DeletePurchaseRequestDialog } from "./components/delete-purchase-request-dialog";

type PurchaseRequestRow = {
  id: string;
  code: string;
  prDate: string;
  department: string;
  vendorType: string;
  totalAmount: number;
  status: string;
  createdById: number | null;
};

type PurchaseRequestsPage = {
  data: PurchaseRequestRow[];
  meta?: { page: number; perPage: number; total: number };
};

function toRow(resource: PurchaseRequestResource): PurchaseRequestRow {
  return {
    id: resource.id,
    code: resource.code,
    prDate: resource.prDate,
    department: resource.department,
    vendorType: resource.vendorType,
    totalAmount: resource.totalAmount,
    status: resource.status,
    createdById: resource.createdById ?? null,
  };
}

const columnHelper = createColumnHelper<DataTableFeatures, PurchaseRequestRow>();

function usePurchaseRequestColumns({
  canManage,
  currentUserId,
  onView,
  onEdit,
  onCancel,
  onDelete,
}: {
  canManage: boolean;
  currentUserId: number | null;
  onView: (row: PurchaseRequestRow) => void;
  onEdit: (row: PurchaseRequestRow) => void;
  onCancel: (row: PurchaseRequestRow) => void;
  onDelete: (row: PurchaseRequestRow) => void;
}): ColumnDef<DataTableFeatures, PurchaseRequestRow>[] {
  const tc = useTranslations("purchaseRequests.columns");
  const tt = useTranslations("purchaseRequests.table");

  return [
    columnHelper.accessor("code", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("code")} />
      ),
      cell: ({ row }) => (
        <span className="font-mono text-xs">{row.getValue("code")}</span>
      ),
    }),
    columnHelper.accessor("prDate", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("prDate")} />
      ),
      cell: ({ row }) => (
        <span className="text-muted-foreground">
          {formatDate(row.getValue("prDate"))}
        </span>
      ),
    }),
    columnHelper.accessor("department", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("department")} />
      ),
    }),
    columnHelper.accessor("vendorType", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("vendorType")} />
      ),
      cell: ({ row }) => tt(row.getValue("vendorType") as string),
    }),
    columnHelper.accessor("totalAmount", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("totalAmount")} />
      ),
      cell: ({ row }) => (
        <span className="tabular-nums">
          {formatMoney(Number(row.getValue("totalAmount")), "USD")}
        </span>
      ),
    }),
    columnHelper.accessor("status", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("status")} />
      ),
      cell: ({ row }) => (
        <PurchaseRequestStatusBadge status={row.getValue("status") as string} />
      ),
    }),
    columnHelper.display({
      id: "actions",
      enableSorting: false,
      enableHiding: false,
      cell: ({ row }) => {
        const purchaseRequest = row.original;
        // Mirrors the API policy: purchase-requests.manage AND owner may write;
        // edit/cancel while draft.
        const isOwner =
          purchaseRequest.createdById !== null &&
          currentUserId !== null &&
          Number(purchaseRequest.createdById) === currentUserId;
        const canAct = canManage && isOwner;
        const canEdit = canAct && purchaseRequest.status === "draft";
        const canCancel = canAct && purchaseRequest.status === "draft";
        const canDelete = canAct && purchaseRequest.status === "draft";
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
                <DropdownMenuItem onClick={() => onView(purchaseRequest)}>
                  <Eye className="mr-2 size-4" />
                  {tt("view")}
                </DropdownMenuItem>
                {canEdit ? (
                  <DropdownMenuItem onClick={() => onEdit(purchaseRequest)}>
                    <Pencil className="mr-2 size-4" />
                    {tt("edit")}
                  </DropdownMenuItem>
                ) : null}
                {canCancel ? (
                  <DropdownMenuItem onClick={() => onCancel(purchaseRequest)}>
                    <Ban className="mr-2 size-4" />
                    {tt("cancelDocument")}
                  </DropdownMenuItem>
                ) : null}
                {canDelete ? (
                  <DropdownMenuItem
                    className="text-destructive"
                    onClick={() => onDelete(purchaseRequest)}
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
  ] as ColumnDef<DataTableFeatures, PurchaseRequestRow>[];
}

export function PurchaseRequestsPage() {
  const router = useRouter();
  const tt = useTranslations("purchaseRequests.table");
  const qc = useQueryClient();
  const meQuery = useMe();
  const permissions = (meQuery.data?.permissions ?? []) as string[];
  const canManage = permissions.includes("purchase-requests.manage");
  const currentUserId = meQuery.data?.id ?? null;
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [page, setPage] = useState(0);
  const [perPage, setPerPage] = useState(20);
  const [cancelTarget, setCancelTarget] = useState<PurchaseRequestRow | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<PurchaseRequestRow | null>(null);

  const debouncedSearch = useDebouncedValue(search, 300);

  const cancelMutation = useMutation({
    mutationFn: async (id: string) =>
      unwrap(await procurementPurchaseRequestsStatus(id, { status: "cancelled" }, withAuth())),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["purchaseRequests"] });
      setCancelTarget(null);
    },
  });

  const deleteMutation = useMutation({
    mutationFn: async (id: string) =>
      unwrap(await procurementPurchaseRequestsDestroy(id, withAuth())),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["purchaseRequests"] });
      setDeleteTarget(null);
      toast.success(tt("deleted"));
    },
  });

  const query = useQuery({
    queryKey: ["purchaseRequests", debouncedSearch, statusFilter, page, perPage],
    queryFn: async (): Promise<PurchaseRequestsPage> => {
      const response = await procurementPurchaseRequestsIndex(
        {
          search: debouncedSearch || undefined,
          status:
            statusFilter === "all"
              ? undefined
              : (statusFilter as ProcurementPurchaseRequestsIndexStatus),
          page: page + 1,
          per_page: perPage,
        },
        withAuth(),
      );
      const envelope = unwrapWithMeta<
        unknown,
        { page: number; perPage: number; total: number }
      >(response);
      const resources = (envelope.data ?? []) as PurchaseRequestResource[];
      return {
        data: resources.map(toRow),
        meta: envelope.meta,
      };
    },
    placeholderData: keepPreviousData,
    retry: false,
  });

  const columns = usePurchaseRequestColumns({
    canManage,
    currentUserId,
    onView: (row) => router.push(`/purchase-requests/${row.id}`),
    onEdit: (row) => router.push(`/purchase-requests/${row.id}/edit`),
    onCancel: setCancelTarget,
    onDelete: setDeleteTarget,
  });

  if (query.isPending) {
    return <DataTableSkeleton columns={7} actions={1} />;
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
          { label: tt("cancelled"), value: "cancelled" },
        ]}
        filterPlaceholder={tt("allStatuses")}
        searchPlaceholder={tt("searchPlaceholder")}
        toolbar={
          <div className="flex flex-wrap items-center gap-2">
            {canManage ? (
              <Button
                type="button"
                onClick={() => router.push("/purchase-requests/new")}
              >
                <Plus className="mr-2 size-4" />
                {tt("newTitle")}
              </Button>
            ) : null}
          </div>
        }
      />

      <CancelPurchaseRequestDialog
        open={!!cancelTarget}
        code={cancelTarget?.code ?? null}
        title={tt("cancelDocumentTitle")}
        pending={cancelMutation.isPending}
        onOpenChange={(open) => !open && setCancelTarget(null)}
        onConfirm={() => cancelTarget && cancelMutation.mutate(cancelTarget.id)}
      />

      <DeletePurchaseRequestDialog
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
