"use client"

import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query"
import { useState } from "react"
import { useRouter } from "next/navigation"
import { useTranslations } from "next-intl"
import { toast } from "sonner"
import { createColumnHelper, type ColumnDef } from "@tanstack/react-table"
import { Ban, MoreHorizontal, Pencil, Plus, Power, UserCircle } from "lucide-react"
import { usersDestroy, usersIndex, usersUpdate } from "@/lib/api/user/user"
import type { UserResource } from "@/lib/api/model"
import { unwrap, unwrapWithMeta, withAuth } from "@/lib/api-client"
import { DataTable } from "@/components/ui/data-table"
import { DataTableSkeleton } from "@/components/ui/data-table-skeleton"
import { DataTableColumnHeader } from "@/components/ui/data-table-column-header"
import { type DataTableFeatures } from "@/components/ui/data-table-features"
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import { useDebouncedValue } from "@/hooks/use-debounced-value"
import { useMe } from "@/hooks/use-me"
import { EmployeeProfileDialog } from "@/features/employees/employee-profile-dialog"
import { DeactivateUserDialog } from "./components/deactivate-user-dialog"
import { UserFormDialog } from "./components/user-form-dialog"

type UsersPage = {
  data: UserResource[]
  meta?: { page: number; perPage: number; total: number }
}

const columnHelper = createColumnHelper<DataTableFeatures, UserResource>()

const initialsOf = (name: string) =>
  name
    .split(" ")
    .map((part) => part[0])
    .slice(0, 2)
    .join("")
    .toUpperCase()

function useUserColumns({
  canViewProfiles,
  canManage,
  currentUserId,
  onProfile,
  onEdit,
  onDeactivate,
  onReactivate,
}: {
  canViewProfiles: boolean
  canManage: boolean
  currentUserId: number | null
  onProfile: (user: UserResource) => void
  onEdit: (user: UserResource) => void
  onDeactivate: (user: UserResource) => void
  onReactivate: (user: UserResource) => void
}): ColumnDef<DataTableFeatures, UserResource>[] {
  const tc = useTranslations("users.columns")
  const tt = useTranslations("users.table")
  const te = useTranslations("employees")

  return [
    columnHelper.accessor("name", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("name")} />
      ),
      cell: ({ row }) => (
        <div className="flex items-center gap-2">
          <Avatar className="size-8">
            {row.original.avatar && (
              <AvatarImage src={row.original.avatar} alt="" />
            )}
            <AvatarFallback className="text-xs">
              {initialsOf(row.getValue("name"))}
            </AvatarFallback>
          </Avatar>
          <span className="font-medium">{row.getValue("name")}</span>
        </div>
      ),
    }),
    columnHelper.accessor("email", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("email")} />
      ),
    }),
    columnHelper.accessor("roles", {
      enableSorting: false,
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("roles")} />
      ),
      cell: ({ row }) => {
        const roles = row.getValue("roles")
        if (!Array.isArray(roles) || roles.length === 0) return "—"
        return (
          <div className="flex flex-wrap gap-1">
            {roles.map((role) => (
              <Badge key={role} variant="secondary">
                {role}
              </Badge>
            ))}
          </div>
        )
      },
    }),
    columnHelper.accessor("isActive", {
      header: ({ column }) => (
        <DataTableColumnHeader column={column} title={tc("status")} />
      ),
      cell: ({ row }) => (
        <span
          className={
            row.getValue("isActive")
              ? "text-green-600"
              : "text-muted-foreground"
          }
        >
          {row.getValue("isActive") ? tt("active") : tt("inactive")}
        </span>
      ),
    }),
    ...(canViewProfiles || canManage
      ? [
          columnHelper.display({
            id: "actions",
            enableSorting: false,
            enableHiding: false,
            cell: ({ row }) => {
              const user = row.original
              // Mirrors UserPolicy: anyone may open their own record, only
              // `users.manage` writes others — and nobody deactivates self.
              const isSelf = currentUserId !== null && user.id === currentUserId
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
                      {canViewProfiles ? (
                        <DropdownMenuItem onClick={() => onProfile(user)}>
                          <UserCircle className="mr-2 size-4" />
                          {te("action")}
                        </DropdownMenuItem>
                      ) : null}
                      {canManage ? (
                        <DropdownMenuItem onClick={() => onEdit(user)}>
                          <Pencil className="mr-2 size-4" />
                          {tt("edit")}
                        </DropdownMenuItem>
                      ) : null}
                      {canManage && user.isActive && !isSelf ? (
                        <DropdownMenuItem
                          className="text-destructive"
                          onClick={() => onDeactivate(user)}
                        >
                          <Ban className="mr-2 size-4" />
                          {tt("deactivate")}
                        </DropdownMenuItem>
                      ) : null}
                      {canManage && !user.isActive ? (
                        <DropdownMenuItem onClick={() => onReactivate(user)}>
                          <Power className="mr-2 size-4" />
                          {tt("reactivate")}
                        </DropdownMenuItem>
                      ) : null}
                    </DropdownMenuGroup>
                  </DropdownMenuContent>
                </DropdownMenu>
              )
            },
          }),
        ]
      : []),
  ] as ColumnDef<DataTableFeatures, UserResource>[]
}

export function UsersPage() {
  const router = useRouter()
  const tt = useTranslations("users.table")
  const qc = useQueryClient()
  const [search, setSearch] = useState("")
  const [statusFilter, setStatusFilter] = useState("all")
  const [page, setPage] = useState(0)
  const [perPage, setPerPage] = useState(20)
  const [profileTarget, setProfileTarget] = useState<UserResource | null>(null)
  const [formTarget, setFormTarget] = useState<UserResource | "new" | null>(null)
  const [deactivateTarget, setDeactivateTarget] = useState<UserResource | null>(null)

  const debouncedSearch = useDebouncedValue(search, 300)
  const status = statusFilter === "all" ? undefined : statusFilter

  const meQuery = useMe()
  const permissions = (meQuery.data?.permissions ?? []) as string[]
  const canViewProfiles = permissions.includes("employee-profiles.view")
  const canManage = permissions.includes("users.manage")
  const currentUserId = meQuery.data?.id ?? null

  const deactivateMutation = useMutation({
    mutationFn: async (id: number) => unwrap(await usersDestroy(id, withAuth())),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["users"] })
      setDeactivateTarget(null)
      toast.success(tt("deactivated"))
    },
  })

  const reactivateMutation = useMutation({
    mutationFn: async (id: number) =>
      unwrap(await usersUpdate(id, { is_active: true }, withAuth())),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["users"] })
      toast.success(tt("reactivated"))
    },
  })

  const columns = useUserColumns({
    canViewProfiles,
    canManage,
    currentUserId,
    onProfile: setProfileTarget,
    onEdit: (user) => setFormTarget(user),
    onDeactivate: setDeactivateTarget,
    onReactivate: (user) => reactivateMutation.mutate(user.id),
  })

  const query = useQuery({
    queryKey: ["users", debouncedSearch, status, page, perPage],
    queryFn: async (): Promise<UsersPage> => {
      const response = await usersIndex(
        {
          search: debouncedSearch || undefined,
          status: status as "true" | "false" | undefined,
          page: page + 1,
          per_page: perPage,
        },
        withAuth(),
      )
      return unwrapWithMeta<UserResource[], UsersPage["meta"]>(response)
    },
    placeholderData: keepPreviousData,
    retry: false,
  })

  if (query.isPending) {
    return (
      <DataTableSkeleton columns={canViewProfiles ? 5 : 4} actions={canViewProfiles ? 1 : 0} />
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

  const meta = query.data?.meta ?? { page: page + 1, perPage, total: 0 }

  return (
    <div className="flex min-h-0 flex-1 flex-col">
      <DataTable
        columns={columns}
        data={query.data?.data ?? []}
        loading={query.isFetching}
        serverSearch={{
          value: search,
          onChange: (value) => {
            setSearch(value)
            setPage(0)
          },
        }}
        serverPagination={{
          page,
          perPage,
          total: meta.total,
          onPaginationChange: (next) => {
            setPage(next.page)
            setPerPage(next.perPage)
          },
        }}
        filterColumn="isActive"
        filterValue={statusFilter}
        onFilterChange={(value) => {
          setStatusFilter(value)
          setPage(0)
        }}
        filterOptions={[
          { label: tt("active"), value: "true" },
          { label: tt("inactive"), value: "false" },
        ]}
        filterPlaceholder={tt("allStatuses")}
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

      <EmployeeProfileDialog
        open={profileTarget !== null}
        user={profileTarget}
        onOpenChange={(open) => !open && setProfileTarget(null)}
      />

      <UserFormDialog
        open={formTarget !== null}
        editing={formTarget === "new" || formTarget === null ? null : formTarget}
        onOpenChange={(open) => !open && setFormTarget(null)}
      />

      <DeactivateUserDialog
        open={deactivateTarget !== null}
        name={deactivateTarget?.name ?? null}
        pending={deactivateMutation.isPending}
        onOpenChange={(open) => !open && setDeactivateTarget(null)}
        onConfirm={() =>
          deactivateTarget && deactivateMutation.mutate(deactivateTarget.id)
        }
      />
    </div>
  )
}
