"use client";

import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import { toast } from "sonner";
import { unwrap, withAuth } from "@/lib/api-client";
import { rolesIndex } from "@/lib/api/role/role";
import { usersStore, usersUpdate } from "@/lib/api/user/user";
import type {
  RoleResource,
  StoreUserRequest,
  UpdateUserRequest,
  UserResource,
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
import { Switch } from "@/components/ui/switch";

type UserForm = {
  name: string;
  email: string;
  /** Blank on edit = keep the current password. */
  password: string;
  isActive: boolean;
  roles: string[];
};

const EMPTY_FORM: UserForm = {
  name: "",
  email: "",
  password: "",
  isActive: true,
  roles: [],
};

function toForm(user: UserResource | null): UserForm {
  if (!user) return EMPTY_FORM;

  return {
    name: user.name,
    email: user.email,
    password: "",
    isActive: user.isActive,
    roles: (user.roles ?? []) as string[],
  };
}

export function UserFormDialog({
  open,
  editing,
  onOpenChange,
}: {
  open: boolean;
  editing: UserResource | null;
  onOpenChange: (open: boolean) => void;
}) {
  const t = useTranslations("users.dialog");
  const tc = useTranslations("common");
  const qc = useQueryClient();
  const [form, setForm] = useState<UserForm>(() => toForm(editing));

  // Reset the form whenever the dialog reopens (render-phase adjustment —
  // the same pattern the employee-profile dialog uses).
  const [resetKey, setResetKey] = useState("");
  const openKey = open ? String(editing?.id ?? "new") : "";
  if (openKey !== resetKey) {
    setResetKey(openKey);
    setForm(toForm(editing));
  }

  // The assignable roles come from the API — the client never invents them.
  const rolesQuery = useQuery({
    queryKey: ["roles"],
    queryFn: async (): Promise<RoleResource[]> =>
      unwrap<RoleResource[]>(await rolesIndex(withAuth())),
    enabled: open,
    retry: false,
  });

  const patch = (next: Partial<UserForm>) =>
    setForm((prev) => ({ ...prev, ...next }));

  const toggleRole = (name: string, checked: boolean) =>
    patch({
      roles: checked
        ? [...form.roles, name]
        : form.roles.filter((role) => role !== name),
    });

  // UX-only hint; the API response stays authoritative.
  const canSave =
    form.name.trim().length > 0 &&
    /.+@.+\..+/.test(form.email.trim()) &&
    (editing !== null || form.password.length >= 10);

  const saveMutation = useMutation({
    mutationFn: async () => {
      if (editing) {
        const payload: UpdateUserRequest = {
          name: form.name.trim(),
          email: form.email.trim(),
          is_active: form.isActive,
          roles: form.roles,
          ...(form.password.length > 0 ? { password: form.password } : {}),
        };
        unwrap(await usersUpdate(editing.id, payload, withAuth()));
        return;
      }

      const payload: StoreUserRequest = {
        name: form.name.trim(),
        email: form.email.trim(),
        password: form.password,
        is_active: form.isActive,
        roles: form.roles,
      };
      unwrap(await usersStore(payload, withAuth()));
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["users"] });
      toast.success(editing ? t("updated") : t("created"));
      onOpenChange(false);
    },
  });

  const roles = rolesQuery.data ?? [];

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{editing ? t("editTitle") : t("newTitle")}</DialogTitle>
          <DialogDescription>
            {editing ? t("editDescription") : t("newDescription")}
          </DialogDescription>
        </DialogHeader>
        <div className="space-y-4">
          <div className="flex flex-wrap items-center gap-3">
            <Label
              htmlFor="user-name"
              className="w-28 shrink-0 text-left after:ml-1 after:content-[':']"
            >
              {t("name")} <RequiredMark />
            </Label>
            <Input
              id="user-name"
              value={form.name}
              onChange={(e) => patch({ name: e.target.value })}
              placeholder={t("namePlaceholder")}
              className="min-w-48 flex-1"
            />
          </div>
          <div className="flex flex-wrap items-center gap-3">
            <Label
              htmlFor="user-email"
              className="w-28 shrink-0 text-left after:ml-1 after:content-[':']"
            >
              {tc("email")} <RequiredMark />
            </Label>
            <Input
              id="user-email"
              type="email"
              value={form.email}
              onChange={(e) => patch({ email: e.target.value })}
              className="min-w-48 flex-1"
            />
          </div>
          <div className="flex flex-wrap items-center gap-3">
            <Label
              htmlFor="user-password"
              className="w-28 shrink-0 text-left after:ml-1 after:content-[':']"
            >
              {t("password")} {!editing && <RequiredMark />}
            </Label>
            <div className="min-w-48 flex-1 space-y-1">
              <Input
                id="user-password"
                type="password"
                autoComplete="new-password"
                value={form.password}
                onChange={(e) => patch({ password: e.target.value })}
                className="w-full"
              />
              <p className="text-xs text-muted-foreground">
                {editing ? t("resetPasswordHint") : t("newPasswordHint")}
              </p>
            </div>
          </div>
          <div className="flex items-center gap-3">
            <Label
              htmlFor="user-active"
              className="w-28 shrink-0 text-left after:ml-1 after:content-[':']"
            >
              {t("active")}
            </Label>
            <Switch
              id="user-active"
              checked={form.isActive}
              onCheckedChange={(checked) => patch({ isActive: checked })}
            />
            <p className="text-xs text-muted-foreground">{t("activeHint")}</p>
          </div>

          <div className="space-y-2 rounded-md border p-3">
            <div>
              <Label className="text-sm font-medium">{t("roles")}</Label>
              <p className="text-xs text-muted-foreground">{t("rolesHint")}</p>
            </div>
            <div className="flex flex-col gap-2">
              {roles.map((role) => (
                <label
                  key={role.id}
                  className="flex items-center gap-2 text-sm"
                >
                  <Checkbox
                    checked={form.roles.includes(role.name)}
                    onCheckedChange={(checked) =>
                      toggleRole(role.name, checked === true)
                    }
                  />
                  {role.name}
                </label>
              ))}
            </div>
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
