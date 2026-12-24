"use client";

import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";

/** Confirm step before `DELETE .../users/{id}` — the API deactivates, never erases. */
export function DeactivateUserDialog({
  open,
  name,
  pending,
  onOpenChange,
  onConfirm,
}: {
  open: boolean;
  name: string | null;
  pending: boolean;
  onOpenChange: (open: boolean) => void;
  onConfirm: () => void;
}) {
  const t = useTranslations("users.table");

  return (
    <Dialog open={open} onOpenChange={(next) => !next && onOpenChange(false)}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t("deactivateTitle")}</DialogTitle>
          <DialogDescription>
            {t("deactivateDescription", { name: name ?? "" })}
          </DialogDescription>
        </DialogHeader>
        <DialogFooter>
          <Button
            variant="outline"
            onClick={() => onOpenChange(false)}
            disabled={pending}
          >
            {t("cancelAction")}
          </Button>
          <Button onClick={onConfirm} disabled={pending}>
            {pending ? t("deactivating") : t("confirmDeactivate")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
