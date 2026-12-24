"use client";

import { useMemo, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import { toast } from "sonner";
import { unwrap, withAuth } from "@/lib/api-client";
import { permissionsIndex, rolesStore, rolesUpdate } from "@/lib/api/role/role";
import type {
  PermissionResource,
  RoleResource,
  StoreRoleRequest,
  UpdateRoleRequest,
} from "@/lib/api/model";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { RequiredMark } from "@/components/required-mark";

type RoleForm = {
  name: string;
  permissions: string[];
};

const EMPTY_FORM: RoleForm = { name: "", permissions: [] };

function toForm(role: RoleResource | null): RoleForm {
  if (!role) return EMPTY_FORM;
  return { name: role.name, permissions: [...role.permissions] };
}

/** `users.manage` → group `users`; grouping is presentation, not data. */
function groupOf(name: string): string {
  return name.split(".")[0] ?? name;
}

export function RoleDialog({
  open,
  editing,
  onOpenChange,
}: {
  open: boolean;
  editing: RoleResource | null;
  onOpenChange: (open: boolean) => void;
}) {
  const t = useTranslations("roles.dialog");
  const qc = useQueryClient();
  const [form, setForm] = useState<RoleForm>(() => toForm(editing));

  // Reset the form whenever the dialog reopens (render-phase adjustment —
  // the same pattern the employee-profile dialog uses).
  const [resetKey, setResetKey] = useState("");
  const openKey = open ? String(editing?.id ?? "new") : "";
  if (openKey !== resetKey) {
    setResetKey(openKey);
    setForm(toForm(editing));
  }

  const permissionsQuery = useQuery({
    queryKey: ["permissions"],
    queryFn: async (): Promise<PermissionResource[]> =>
      unwrap<PermissionResource[]>(await permissionsIndex(withAuth())),
    enabled: open,
    retry: false,
  });

  const groups = useMemo(() => {
    const buckets = new Map<string, string[]>();
    for (const permission of permissionsQuery.data ?? []) {
      const group = groupOf(permission.name);
      buckets.set(group, [...(buckets.get(group) ?? []), permission.name]);
    }
    return [...buckets.entries()].sort(([a], [b]) => a.localeCompare(b));
  }, [permissionsQuery.data]);

  const togglePermission = (name: string, checked: boolean) =>
    setForm((prev) => ({
      ...prev,
      permissions: checked
        ? [...prev.permissions, name]
        : prev.permissions.filter((permission) => permission !== name),
    }));

  const canSave = form.name.trim().length > 0;

  const saveMutation = useMutation({
    mutationFn: async () => {
      if (editing) {
        const payload: UpdateRoleRequest = {
          name: form.name.trim(),
          permissions: form.permissions,
        };
        unwrap(await rolesUpdate(editing.id, payload, withAuth()));
        return;
      }

      const payload: StoreRoleRequest = {
        name: form.name.trim(),
        permissions: form.permissions,
      };
      unwrap(await rolesStore(payload, withAuth()));
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["roles"] });
      toast.success(editing ? t("updated") : t("created"));
      onOpenChange(false);
    },
  });

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>{editing ? t("editTitle") : t("newTitle")}</DialogTitle>
          <DialogDescription>
            {editing ? t("editDescription") : t("newDescription")}
          </DialogDescription>
        </DialogHeader>
        <div className="space-y-4">
          <div className="flex flex-wrap items-center gap-3">
            <Label
              htmlFor="role-name"
              className="w-28 shrink-0 text-left after:ml-1 after:content-[':']"
            >
              {t("roleName")} <RequiredMark />
            </Label>
            <Input
              id="role-name"
              value={form.name}
              onChange={(e) =>
                setForm((prev) => ({ ...prev, name: e.target.value }))
              }
              placeholder={t("roleNamePlaceholder")}
              className="min-w-48 flex-1"
            />
          </div>

          <div className="space-y-2 rounded-md border p-3">
            <div>
              <Label className="text-sm font-medium">{t("permissions")}</Label>
              <p className="text-xs text-muted-foreground">
                {t("permissionsHint")}
              </p>
            </div>
            {groups.length === 0 ? (
              <p className="text-sm text-muted-foreground">
                {t("noPermissions")}
              </p>
            ) : (
              <div className="grid gap-3 sm:grid-cols-2">
                {groups.map(([group, permissions]) => (
                  <div key={group} className="space-y-1.5">
                    <p className="text-xs font-medium text-muted-foreground">
                      {group}
                    </p>
                    {permissions.map((permission) => (
                      <label
                        key={permission}
                        className="flex items-center gap-2 text-sm"
                      >
                        <Checkbox
                          checked={form.permissions.includes(permission)}
                          onCheckedChange={(checked) =>
                            togglePermission(permission, checked === true)
                          }
                        />
                        {permission}
                      </label>
                    ))}
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>
        <DialogFooter>
          <Button
            variant="outline"
            onClick={() => onOpenChange(false)}
            disabled={saveMutation.isPending}
          >
            {t("cancel")}
          </Button>
          <Button
            onClick={() => saveMutation.mutate()}
            disabled={saveMutation.isPending || !canSave}
          >
            {saveMutation.isPending ? t("saving") : t("save")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
