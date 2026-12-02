"use client";

import { useRouter } from "next/navigation";
import { useTranslations } from "next-intl";
import { ArrowLeft } from "lucide-react";
import { Button } from "@/components/ui/button";
import { FlowsTab } from "./components/flows-tab";

export function ApprovalSettingsPage() {
  const t = useTranslations("approvals.settings");
  const router = useRouter();

  return (
    <div className="flex min-h-0 flex-1 flex-col space-y-6">
      <div className="flex shrink-0 items-center gap-3">
        <Button
          variant="outline"
          size="icon"
          onClick={() => router.push("/approvals")}
          aria-label={t("back")}
        >
          <ArrowLeft />
        </Button>
        <div>
          <h1 className="text-xl font-semibold tracking-tight">{t("title")}</h1>
          <p className="text-sm text-muted-foreground">{t("description")}</p>
        </div>
      </div>

      <FlowsTab />
    </div>
  );
}
