/**
 * Frontend twin of the API's ApprovalSubjectRegistry: every subject type the
 * approval engine understands, and where its document lives. The shared
 * approval components (submit panel, action dialog, detail page, tray) read
 * this instead of assuming one subject — adding a module to approvals is one
 * entry here, mirroring the API registry entry.
 */
import { getProcurementPurchaseRequestsPrintUrl } from "@/lib/api/purchase-request/purchase-request";
import { getProcurementSupplierEvaluationsPrintUrl } from "@/lib/api/supplier-evaluation/supplier-evaluation";

type ApprovalSubjectConfig = {
  /**
   * The document's TanStack Query key prefix (plural literal, one key → one
   * queryFn). Approval mutations invalidate this so the subject's own list
   * and detail pages re-read server state after submit/decide.
   */
  documentQueryKey: string[];
  /** The subject's detail page — where a submitted document is viewed. */
  detailPath: (subjectId: string) => string;
  /**
   * Where a returned document is fixed and resubmitted: the edit form —
   * the submit panel lives there, never on the read-only detail page.
   */
  resubmitPath: (subjectId: string) => string;
  /**
   * The server-rendered PDF of the document — every print action in the app
   * opens this backend sheet, the same one the subject's detail page prints.
   */
  printUrl: (subjectId: string) => string;
};

const APPROVAL_SUBJECTS: Record<string, ApprovalSubjectConfig> = {
  purchase_request: {
    documentQueryKey: ["purchaseRequests"],
    detailPath: (id) => `/purchase-requests/${id}`,
    resubmitPath: (id) => `/purchase-requests/${id}/edit`,
    printUrl: getProcurementPurchaseRequestsPrintUrl,
  },
  supplier_evaluation: {
    documentQueryKey: ["supplierEvaluations"],
    detailPath: (id) => `/supplier-evaluations/${id}`,
    resubmitPath: (id) => `/supplier-evaluations/${id}/edit`,
    printUrl: getProcurementSupplierEvaluationsPrintUrl,
  },
};

/**
 * Unknown types resolve to undefined: callers fall back to approvals-only
 * invalidation and generic navigation, same fallback style as subjectLabel.
 */
export function approvalSubject(
  subjectType: string
): ApprovalSubjectConfig | undefined {
  return APPROVAL_SUBJECTS[subjectType];
}
