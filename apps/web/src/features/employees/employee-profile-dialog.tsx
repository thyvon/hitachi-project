"use client";

import { useState, type ReactNode } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useTranslations } from "next-intl";
import { toast } from "sonner";
import { Pencil, Plus } from "lucide-react";
import { unwrap, withAuth } from "@/lib/api-client";
import {
  hrmEmployeeProfilesIndex,
  hrmEmployeeProfilesStore,
} from "@/lib/api/employee-profile/employee-profile";
import type {
  EmployeeProfileResource,
  StoreEmployeeProfileRequest,
  StoreEmployeeProfileRequestGender,
  UserResource,
} from "@/lib/api/model";
import { Button } from "@/components/ui/button";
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
import { Textarea } from "@/components/ui/textarea";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { DatePicker } from "@/components/ui/date-picker";
import { useMe } from "@/hooks/use-me";

type ProfileForm = {
  employeeNo: string;
  position: string;
  department: string;
  phone: string;
  gender: "" | "male" | "female" | "other";
  dateOfBirth: Date | undefined;
  hireDate: Date | undefined;
  address: string;
  effectiveFrom: Date | undefined;
};

type ProfileRow = {
  id: string;
  employeeNo: string | null;
  position: string | null;
  department: string | null;
  phone: string | null;
  gender: string | null;
  dateOfBirth: string | null;
  hireDate: string | null;
  address: string | null;
  effectiveFrom: string | null;
  effectiveTo: string | null;
  isCurrent: boolean;
};

/** Generated resource types under-declare nullability — normalize once. */
function toRow(resource: EmployeeProfileResource): ProfileRow {
  return {
    id: resource.id,
    employeeNo: resource.employeeNo ?? null,
    position: resource.position ?? null,
    department: resource.department ?? null,
    phone: resource.phone ?? null,
    gender: resource.gender ?? null,
    dateOfBirth: resource.dateOfBirth ?? null,
    hireDate: resource.hireDate ?? null,
    address: resource.address ?? null,
    effectiveFrom: resource.effectiveFrom ?? null,
    effectiveTo: resource.effectiveTo ?? null,
    isCurrent: (resource.isCurrent as unknown as boolean) === true,
  };
}

function toDate(value: string | null | undefined): Date | undefined {
  if (!value) return undefined;
  const [year, month, day] = value.split("-").map(Number);
  if (!year || !month || !day) return undefined;
  return new Date(year, month - 1, day);
}

function toDateInput(date: Date | undefined): string | null {
  if (!date) return null;
  const year = date.getFullYear();
  const month = `${date.getMonth() + 1}`.padStart(2, "0");
  const day = `${date.getDate()}`.padStart(2, "0");
  return `${year}-${month}-${day}`;
}

const EMPTY_FORM: ProfileForm = {
  employeeNo: "",
  position: "",
  department: "",
  phone: "",
  gender: "",
  dateOfBirth: undefined,
  hireDate: undefined,
  address: "",
  effectiveFrom: undefined,
};

function toForm(row: ProfileRow | null): ProfileForm {
  return {
    employeeNo: row?.employeeNo ?? "",
    position: row?.position ?? "",
    department: row?.department ?? "",
    phone: row?.phone ?? "",
    gender: (row?.gender as ProfileForm["gender"]) ?? "",
    dateOfBirth: toDate(row?.dateOfBirth),
    hireDate: toDate(row?.hireDate),
    address: row?.address ?? "",
    effectiveFrom: toDate(row?.effectiveFrom),
  };
}

function Field({
  label,
  children,
  className = "",
}: {
  label: string;
  children: ReactNode;
  className?: string;
}) {
  return (
    <div className={className}>
      <Label className="text-xs text-muted-foreground">{label}</Label>
      <div className="mt-1 text-sm">{children}</div>
    </div>
  );
}

export function EmployeeProfileDialog({
  open,
  user,
  onOpenChange,
}: {
  open: boolean;
  user: UserResource | null;
  onOpenChange: (open: boolean) => void;
}) {
  const t = useTranslations("employees.dialog");
  const qc = useQueryClient();
  const meQuery = useMe();
  const [mode, setMode] = useState<"view" | "edit">("view");
  const [form, setForm] = useState<ProfileForm>(EMPTY_FORM);

  // Reset view/form whenever the dialog reopens for a user (render-phase
  // adjustment — avoids a setState-in-effect cascade).
  const [resetKey, setResetKey] = useState("");
  const openKey = open ? String(user?.id ?? "") : "";
  if (openKey !== resetKey) {
    setResetKey(openKey);
    setMode("view");
    setForm(EMPTY_FORM);
  }

  const permissions = (meQuery.data?.permissions ?? []) as string[];
  const canManage = permissions.includes("employee-profiles.manage");

  const query = useQuery({
    queryKey: ["employeeProfiles", user?.id ?? null],
    queryFn: async (): Promise<EmployeeProfileResource[]> =>
      unwrap<EmployeeProfileResource[]>(
        await hrmEmployeeProfilesIndex(
          { user_id: user!.id, per_page: 100 },
          withAuth(),
        ),
      ),
    enabled: open && user != null,
    retry: false,
  });

  const rows = (query.data ?? []).map(toRow);
  const current = rows.find((row) => row.isCurrent) ?? null;

  const saveMutation = useMutation({
    mutationFn: async (payload: StoreEmployeeProfileRequest) =>
      unwrap(await hrmEmployeeProfilesStore(payload, withAuth())),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["employeeProfiles"] });
      setMode("view");
      toast.success(t("saved"));
    },
  });

  const startEdit = () => {
    setForm({
      ...toForm(current),
      effectiveFrom: toForm(current).effectiveFrom ?? new Date(),
    });
    setMode("edit");
  };

  const patch = (next: Partial<ProfileForm>) =>
    setForm((prev) => ({ ...prev, ...next }));

  const save = () => {
    if (!user) return;
    const payload: StoreEmployeeProfileRequest = {
      user_id: user.id,
      employee_no: form.employeeNo || null,
      position: form.position || null,
      department: form.department || null,
      phone: form.phone || null,
      gender: (form.gender || null) as StoreEmployeeProfileRequestGender,
      date_of_birth: toDateInput(form.dateOfBirth),
      hire_date: toDateInput(form.hireDate),
      address: form.address || null,
      effective_from:
        toDateInput(form.effectiveFrom) ?? toDateInput(new Date()),
    };
    saveMutation.mutate(payload);
  };

  const genderItems = [
    { value: "none", label: t("field.genderNone") },
    { value: "male", label: t("field.genderMale") },
    { value: "female", label: t("field.genderFemale") },
    { value: "other", label: t("field.genderOther") },
  ];

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{t("title")}</DialogTitle>
          <DialogDescription>
            {user ? `${user.name} · ${user.email}` : ""}
          </DialogDescription>
        </DialogHeader>

        {query.isPending ? (
          <p className="text-sm text-muted-foreground">…</p>
        ) : query.isError ? (
          <p className="text-sm text-destructive">{t("loadFailed")}</p>
        ) : mode === "edit" ? (
          <div className="grid grid-cols-2 gap-3">
            <div>
              <Label className="text-xs text-muted-foreground">
                {t("field.employeeNo")}
              </Label>
              <Input
                className="mt-1 h-9"
                value={form.employeeNo}
                onChange={(e) => patch({ employeeNo: e.target.value })}
              />
            </div>
            <div>
              <Label className="text-xs text-muted-foreground">
                {t("field.phone")}
              </Label>
              <Input
                className="mt-1 h-9"
                value={form.phone}
                onChange={(e) => patch({ phone: e.target.value })}
              />
            </div>
            <div className="col-span-2">
              <Label className="text-xs text-muted-foreground">
                {t("field.position")}
              </Label>
              <Input
                className="mt-1 h-9"
                value={form.position}
                onChange={(e) => patch({ position: e.target.value })}
              />
            </div>
            <div className="col-span-2">
              <Label className="text-xs text-muted-foreground">
                {t("field.department")}
              </Label>
              <Input
                className="mt-1 h-9"
                value={form.department}
                onChange={(e) => patch({ department: e.target.value })}
              />
            </div>
            <div>
              <Label className="text-xs text-muted-foreground">
                {t("field.gender")}
              </Label>
              <Select
                value={form.gender || "none"}
                items={genderItems}
                onValueChange={(value) =>
                  patch({ gender: value === "none" ? "" : (value as ProfileForm["gender"]) })
                }
              >
                <SelectTrigger className="mt-1 h-9 w-full" aria-label={t("field.gender")}>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {genderItems.map((item) => (
                    <SelectItem key={item.value} value={item.value}>
                      {item.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div>
              <Label className="text-xs text-muted-foreground">
                {t("field.effectiveFrom")}
              </Label>
              <DatePicker
                className="mt-1 h-9 w-full"
                value={form.effectiveFrom}
                onChange={(date) => patch({ effectiveFrom: date })}
                placeholder={t("field.effectiveFrom")}
              />
            </div>
            <div>
              <Label className="text-xs text-muted-foreground">
                {t("field.dateOfBirth")}
              </Label>
              <DatePicker
                className="mt-1 h-9 w-full"
                value={form.dateOfBirth}
                onChange={(date) => patch({ dateOfBirth: date })}
                placeholder={t("field.dateOfBirth")}
              />
            </div>
            <div>
              <Label className="text-xs text-muted-foreground">
                {t("field.hireDate")}
              </Label>
              <DatePicker
                className="mt-1 h-9 w-full"
                value={form.hireDate}
                onChange={(date) => patch({ hireDate: date })}
                placeholder={t("field.hireDate")}
              />
            </div>
            <div className="col-span-2">
              <Label className="text-xs text-muted-foreground">
                {t("field.address")}
              </Label>
              <Textarea
                className="mt-1 min-h-16"
                value={form.address}
                onChange={(e) => patch({ address: e.target.value })}
              />
            </div>
          </div>
        ) : current === null ? (
          <p className="text-sm text-muted-foreground">{t("empty")}</p>
        ) : (
          <div className="space-y-4">
            <div className="grid grid-cols-2 gap-x-4 gap-y-3">
              <Field label={t("field.employeeNo")}>
                {current.employeeNo || "—"}
              </Field>
              <Field label={t("field.phone")}>{current.phone || "—"}</Field>
              <Field label={t("field.position")}>
                {current.position || "—"}
              </Field>
              <Field label={t("field.department")}>
                {current.department || "—"}
              </Field>
              <Field label={t("field.gender")}>
                {current.gender === "male"
                  ? t("field.genderMale")
                  : current.gender === "female"
                    ? t("field.genderFemale")
                    : current.gender === "other"
                      ? t("field.genderOther")
                      : t("field.genderNone")}
              </Field>
              <Field label={t("field.effectiveFrom")}>
                {current.effectiveFrom || "—"}
              </Field>
              <Field label={t("field.dateOfBirth")}>
                {current.dateOfBirth || "—"}
              </Field>
              <Field label={t("field.hireDate")}>
                {current.hireDate || "—"}
              </Field>
              <Field label={t("field.address")} className="col-span-2">
                {current.address || "—"}
              </Field>
            </div>

            {rows.length > 1 ? (
              <div>
                <p className="mb-2 text-xs font-medium text-muted-foreground">
                  {t("history")}
                </p>
                <ul className="space-y-1.5">
                  {rows.map((row, index) => (
                    <li
                      key={row.id}
                      className="flex items-center justify-between gap-2 rounded-md border border-border px-2.5 py-1.5 text-xs"
                    >
                      <span className="text-muted-foreground">
                        {t("version", { n: rows.length - index })}
                      </span>
                      <span className="truncate">
                        {row.position || "—"}
                        {row.department ? ` · ${row.department}` : ""}
                      </span>
                      <span className="whitespace-nowrap text-muted-foreground">
                        {row.effectiveFrom ?? "—"} → {row.effectiveTo ?? "…"}
                      </span>
                      {row.isCurrent ? (
                        <span className="rounded-sm bg-muted px-1.5 py-0.5 text-[10px]">
                          {t("current")}
                        </span>
                      ) : null}
                    </li>
                  ))}
                </ul>
              </div>
            ) : null}
          </div>
        )}

        <DialogFooter>
          {mode === "edit" ? (
            <>
              <Button
                variant="outline"
                onClick={() => setMode("view")}
                disabled={saveMutation.isPending}
              >
                {t("cancel")}
              </Button>
              <Button onClick={save} disabled={saveMutation.isPending}>
                {saveMutation.isPending ? t("saving") : t("save")}
              </Button>
            </>
          ) : canManage ? (
              <Button
                variant={current === null ? "default" : "outline"}
                onClick={startEdit}
              >
              {current === null ? <Plus /> : <Pencil />}
              {current === null ? t("add") : t("edit")}
            </Button>
          ) : null}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
