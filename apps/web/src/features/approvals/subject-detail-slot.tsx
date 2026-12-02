import type { ComponentType } from "react";
import { useTranslations } from "next-intl";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { PurchaseRequestDetail } from "@/features/purchase-requests/purchase-request-detail";

type SubjectDetailProps = {
  subjectId: string;
  embedded: boolean;
};

function PurchaseRequestSubjectDetail({
  subjectId,
  embedded,
}: SubjectDetailProps) {
  return (
    <PurchaseRequestDetail purchaseRequestId={subjectId} embedded={embedded} />
  );
}

function DocumentPlaceholder() {
  const t = useTranslations("approvals.detail");

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t("document")}</CardTitle>
      </CardHeader>
      <CardContent className="text-sm text-muted-foreground">
        {t("noDocumentPreview")}
      </CardContent>
    </Card>
  );
}

/** One entry per ApprovalSubjectRegistry type: subjectType → its detail view. */
const SUBJECT_DETAILS: Record<string, ComponentType<SubjectDetailProps>> = {
  purchase_request: PurchaseRequestSubjectDetail,
};

export function SubjectDetailSlot({
  subjectType,
  subjectId,
}: {
  subjectType: string;
  subjectId: string;
}) {
  const Detail = subjectId ? SUBJECT_DETAILS[subjectType] : undefined;

  if (!Detail) {
    return <DocumentPlaceholder />;
  }

  return <Detail subjectId={subjectId} embedded />;
}
