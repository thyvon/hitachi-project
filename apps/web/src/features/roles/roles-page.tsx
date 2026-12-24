"use client"

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { useState } from "react"
import { useRouter } from "next/navigation"
import { useTranslations } from "next-intl"
import { toast } from "sonner"
import { createColumnHelper, type ColumnDef } from "@tanstack/react-table"
import { MoreHorizontal, Pencil, Plus, Trash2 } from "lucide-react"
import { rolesDestroy, rolesIndex } from "@/lib/api/role/role"
import type { RoleResource } from "@/lib/api/model"
import { unwrap, withAuth } from "@/lib/api-client"
import { DataTable } from "@/components/ui/data-table"
import { DataTableSkeleton } from "@/components/ui/data-table-skeleton"
import { DataTableColumnHeader } from "@/components/ui/data-table-column-header"
import { type DataTableFeatures } from "@/components/ui/data-table-features"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import { useMe } from "@/hooks/use-me"
import { DeleteRoleDialog } from "./components/delete-role-dialog"
import { RoleDialog } from "./components/role-dialog"

const columnHelper = createColumnHelper<DataTableFeatures, RoleResource>()

function useRoleColumns({
  canManage,
  onEdit,
  onDelete,
}: {
  canManage: boolean
  onEdit: (role: RoleResource) => void
  onDelete: (role: RoleResource) => void
}): ColumnDef<DataTableFeatures, RoleResource>[] {
  const tc = useTranslations("roles.columns")
  const tt = useTranslations("roles.table")

  return [
    columnHelper.accessor("name", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("name")} />
      ),
      cell: ({ row }) => (
        <div className="flex items-center gap-2">
          <span className="font-medium">{row.getValue("name")}</span>
          {row.original.isSystem ? (
            <Badge variant="outline">{tt("system")}</Badge>
          ) : null}
        </div>
      ),
    }),
    columnHelper.accessor("permissions", {
      enableSorting: false,
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("permissions")} />
      ),
      cell: ({ row }) => {
        const permissions = row.getValue("permissions")
        if (!Array.isArray(permissions) || permissions.length === 0) return "—"
        return (
          <div className="flex max-w-lg flex-wrap gap-1">
            {permissions.map((permission) => (
              <Badge key={permission} variant="secondary" className="font-mono text-[11px]">
                {permission}
              </Badge>
            ))}
          </div>
        )
      },
    }),
    columnHelper.accessor("userCount", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("users")} />
      ),
      cell: ({ row }) => (
        <span className="tabular-nums text-muted-foreground">
          {row.getValue("userCount")}
        </span>
      ),
    }),
    ...(canManage
      ? [
          columnHelper.display({
            id: "actions",
            enableSorting: false,
            enableHiding: false,
            cell: ({ row }) => (
              <DropdownMenu>
                <DropdownMenuTrigger
                  render={<Button variant="ghost" className="size-8 p-0" />}
                >
                  <span className="sr-only">{tt("openMenu")}</span>
                  <MoreHorizontal className="size-4" />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                  <DropdownMenuGroup>
                    <DropdownMenuItem onClick={() => onEdit(row.original)}>
                      <Pencil className="mr-2 size-4" />
                      {tt("edit")}
                    </DropdownMenuItem>
                    {!row.original.isSystem ? (
                      <DropdownMenuItem
                        className="text-destructive"
                        onClick={() => onDelete(row.original)}
                      >
                        <Trash2 className="mr-2 size-4" />
                        {tt("delete")}
                      </DropdownMenuItem>
                    ) : null}
                  </DropdownMenuGroup>
                </DropdownMenuContent>
              </DropdownMenu>
            ),
          }),
        ]
      : []),
  ] as ColumnDef<DataTableFeatures, RoleResource>[]
}

export function RolesPage() {
  const router = useRouter()
  const tt = useTranslations("roles.table")
  const qc = useQueryClient()
  const [formTarget, setFormTarget] = useState<RoleResource | "new" | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<RoleResource | null>(null)

  const meQuery = useMe()
  const permissions = (meQuery.data?.permissions ?? []) as string[]
  const canManage = permissions.includes("roles.manage")

  const deleteMutation = useMutation({
    mutationFn: async (id: number) => unwrap(await rolesDestroy(id, withAuth())),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["roles"] })
      setDeleteTarget(null)
      toast.success(tt("deleted"))
    },
  })

  const columns = useRoleColumns({
    canManage,
    onEdit: (role) => setFormTarget(role),
    onDelete: setDeleteTarget,
  })

  const query = useQuery({
    queryKey: ["roles"],
    queryFn: async (): Promise<RoleResource[]> =>
      unwrap<RoleResource[]>(await rolesIndex(withAuth())),
    retry: false,
  })

  if (query.isPending) {
    return (
      <DataTableSkeleton
        columns={canManage ? 4 : 3}
        actions={canManage ? 1 : 0}
      />
    )
  }

  if (query.isError) {
    const status = (query.error as { statusCode?: number }).statusCode
    if (status === 401) {
      router.push("/login")
      return null
    }
    return (
      <div className="p-8 text-destructive">
        {(query.error as Error).message || tt("loadFailed")}
      </div>
    )
  }

  const rows = query.data ?? []

  return (
    <div className="flex min-h-0 flex-1 flex-col">
      <DataTable
        columns={columns}
        data={rows}
        loading={query.isFetching}
        searchColumn="name"
        searchPlaceholder={tt("searchPlaceholder")}
        toolbar={
          <div className="flex flex-wrap items-center gap-2">
            {canManage ? (
              <Button type="button" onClick={() => setFormTarget("new")}>
                <Plus className="mr-2 size-4" />
                {tt("newTitle")}
              </Button>
            ) : null}
          </div>
        }
      />

      <RoleDialog
        open={formTarget !== null}
        editing={formTarget === "new" || formTarget === null ? null : formTarget}
        onOpenChange={(open) => !open && setFormTarget(null)}
      />

      <DeleteRoleDialog
        open={deleteTarget !== null}
        name={deleteTarget?.name ?? null}
        pending={deleteMutation.isPending}
        onOpenChange={(open) => !open && setDeleteTarget(null)}
        onConfirm={() =>
          deleteTarget && deleteMutation.mutate(deleteTarget.id)
        }
      />
    </div>
  )
}
