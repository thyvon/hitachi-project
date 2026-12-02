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

/** Confirm step before `PATCH .../status { status: "cancelled" }`. */
export function CancelPurchaseRequestDialog({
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
  const t = useTranslations("purchaseRequests.table");

  return (
    <Dialog open={open} onOpenChange={(next) => !next && onOpenChange(false)}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>
            {t.rich("cancelDocumentDescription", {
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
            {pending ? t("cancelling") : t("confirmCancelDocument")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
