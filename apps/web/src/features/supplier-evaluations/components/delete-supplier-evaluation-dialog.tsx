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

/** Confirm step before `DELETE .../supplier-evaluations/{id}` (draft only). */
export function DeleteSupplierEvaluationDialog({
  open,
  code,
  title,
  pending,
  onOpenChange,
  onConfirm,
}: {
  open: boolean;
  code: string | null;
  title: string;
  pending: boolean;
  onOpenChange: (open: boolean) => void;
  onConfirm: () => void;
}) {
  const t = useTranslations("supplierEvaluations.table");

  return (
    <Dialog open={open} onOpenChange={(next) => !next && onOpenChange(false)}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>
            {t.rich("deleteDocumentDescription", {
              name: code ?? "",
              strong: (chunks) => <strong>{chunks}</strong>,
            })}
          </DialogDescription>
        </DialogHeader>
        <DialogFooter>
          <Button
            variant="outline"
            onClick={() => onOpenChange(false)}
            disabled={pending}
          >
            {t("cancel")}
          </Button>
          <Button onClick={onConfirm} disabled={pending}>
            {pending ? t("deleting") : t("confirmDeleteDocument")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
