import { unwrapWithMeta, withAuth } from "@/lib/api-client";
import { approvalsRequestsIndex } from "@/lib/api/approval-request/approval-request";

export type ApprovalCandidate = {
  id: number;
  name: string;
  position?: string | null;
  department?: string | null;
};

export type ApprovalFlowView = {
  id: unknown;
  code: string;
  name: string;
  isActive: boolean;
};

export type ApprovalPreviewStep = {
  position: number;
  key: string;
  label: string;
  actionMode: "record" | "decide";
  allowedActions: string[];
  showOnPrint?: boolean;
  /** The flow's configured default responder for this decide step. */
  defaultAssigneeId?: number | null;
  candidates: ApprovalCandidate[] | null;
};

export type ApprovalPreview = {
  subjectType: string;
  subjectId: string | null;
  documentCode: string | null;
  /** Null while the document is not saved yet (no server amount yet). */
  amount: string | null;
  flow: ApprovalFlowView;
  /** Step position => user id list, restored from the saved approval draft. */
  assignees?: Record<string, number[]> | null;
  steps: ApprovalPreviewStep[];
};

export type ApprovalSigner = {
  id: number | null;
  name: string | null;
  position?: string | null;
  department?: string | null;
  /** Set once the signer has decided the step; null while pending. */
  actedAt: string | null;
};

export type ApprovalStepSnapshot = {
  position: number;
  key: string;
  label: string;
  actionMode: "record" | "decide";
  allowedActions: string[];
  /** Hidden steps still decide; only the official print sheet omits them. */
  showOnPrint: boolean;
  assigneeId: number | null;
  assigneeName: string | null;
  assigneePosition?: string | null;
  assigneeDepartment?: string | null;
  assigneeSignature?: string | null;
  signers?: ApprovalSigner[];
};

export type ApprovalCurrentStep = {
  position: number;
  key: string;
  label: string;
  assigneeId: number | null;
  assigneeName: string | null;
  assigneePosition?: string | null;
  assigneeDepartment?: string | null;
  assigneeSignature?: string | null;
  signers?: ApprovalSigner[];
};

export type ApprovalActionView = {
  id: string;
  stepPosition: number;
  stepKey: string;
  action: string;
  comment: string | null;
  actor: { id: number | null; name: string | null };
  actedAt: string | null;
};

export type ApprovalStatus =
  | "pending"
  | "approved"
  | "rejected"
  | "returned"
  | "cancelled";

export type ApprovalAction = "approve" | "reject" | "return";

/**
 * What the document looked like the moment this round was submitted —
 * frozen server-side, so a later round can show what changed after a return.
 *
 * Every subject snapshots its own fields, so the shape is a flat key →
 * display-text map after parsing: one generic diff serves every subject.
 */
export type ApprovalDocumentSnapshot = Record<string, string>;

export type ApprovalRequestView = {
  id: string;
  subjectType: string;
  subjectId: string;
  status: ApprovalStatus;
  documentCode: string | null;
  amountSnapshot: string;
  flow: ApprovalFlowView | null;
  currentStep: ApprovalCurrentStep | null;
  steps: ApprovalStepSnapshot[];
  submittedBy: string | null;
  submittedAt: string | null;
  decidedAt: string | null;
  createdById: number | null;
  document: ApprovalDocumentSnapshot | null;
  actions: ApprovalActionView[];
};

export const PURCHASE_REQUEST_SUBJECT = "purchase_request";

export const SUPPLIER_EVALUATION_SUBJECT = "supplier_evaluation";

type SubjectLabelKey = "purchase_request" | "supplier_evaluation";

type SubjectTranslator = (key: SubjectLabelKey) => string;

function subjectLabels(t: SubjectTranslator): Record<string, string> {
  return {
    purchase_request: t("purchase_request"),
    supplier_evaluation: t("supplier_evaluation"),
  };
}

/**
 * Human label for an approval subject type — `approvals.subjects.*`, passed
 * as `useTranslations("approvals.subjects")`. Unknown types fall back to the
 * raw value so nothing renders blank.
 */
export function subjectLabel(
  t: SubjectTranslator,
  subjectType: string
): string {
  if (!subjectType) return "";
  return subjectLabels(t)[subjectType] ?? subjectType;
}

/** Every subject type the tray filter offers (mirrors subjectLabels). */
export const SUBJECT_FILTER_VALUES: string[] = [
  "purchase_request",
  "supplier_evaluation",
];

/**
 * Every approval round ever submitted for a document, newest first —
 * the shared queryFn behind ["approvals","requests","subject",type,id],
 * so return/reject/resubmit cycles stay visible as one audit trail.
 */
export async function fetchApprovalRounds(
  subjectType: string,
  subjectId: string
): Promise<ApprovalRequestView[]> {
  const envelope = unwrapWithMeta<unknown>(
    await approvalsRequestsIndex(
      { subject_type: subjectType, subject_id: subjectId, per_page: 100 },
      withAuth()
    )
  );
  const rows = (envelope.data ?? []) as unknown[];
  return rows.map((row) => parseApprovalRequest(row));
}

function toNumber(value: unknown): number {
  return Number(value ?? 0);
}

function toNullableNumber(value: unknown): number | null {
  if (value === null || value === undefined || value === "") return null;
  const parsed = Number(value);
  return Number.isFinite(parsed) ? parsed : null;
}

function scalarText(value: unknown): string | null {
  if (typeof value === "string") return value;
  if (typeof value === "number" || typeof value === "boolean") {
    return String(value);
  }
  return null;
}

/**
 * Snapshot values are per-subject; flatten them to display text so one diff
 * serves every subject: scalars as-is, primitive arrays joined, structured
 * line entries as their scalar fields in reading order.
 */
function snapshotText(value: unknown): string | null {
  const scalar = scalarText(value);
  if (scalar !== null) return scalar;

  if (Array.isArray(value)) {
    const parts = value
      .map((item) => {
        const direct = scalarText(item);
        if (direct !== null) return direct;
        if (item !== null && typeof item === "object") {
          return Object.values(item)
            .map(scalarText)
            .filter((field): field is string => field !== null)
            .join(" · ");
        }
        return "";
      })
      .filter((part) => part !== "");
    return parts.length > 0 ? parts.join(" | ") : null;
  }

  return null;
}

function parseDocument(raw: unknown): ApprovalDocumentSnapshot | null {
  if (raw === null || typeof raw !== "object" || Array.isArray(raw)) {
    return null;
  }

  const snapshot: ApprovalDocumentSnapshot = {};
  for (const [key, value] of Object.entries(raw)) {
    const text = snapshotText(value);
    if (text !== null) {
      snapshot[key] = text;
    }
  }
  return snapshot;
}

function parseSigners(raw: unknown): ApprovalSigner[] {
  if (!Array.isArray(raw)) return [];
  return raw.map((entry) => {
    const signer = (entry ?? {}) as Record<string, unknown>;
    return {
      id: toNullableNumber(signer.id),
      name: (signer.name as string | null) ?? null,
      position: (signer.position as string | null) ?? null,
      department: (signer.department as string | null) ?? null,
      actedAt: (signer.actedAt as string | null) ?? null,
    };
  });
}

/**
 * Whether the given user still owes a decision on this step: one of its
 * unacted signers. Co-signed steps list several; snapshots predating
 * signers fall back to the single frozen assigneeId.
 */
export function isPendingAssignee(
  step: ApprovalCurrentStep | null | undefined,
  userId: number | null
): boolean {
  if (!step || userId == null) return false;
  const signers = step.signers ?? [];
  if (signers.length > 0) {
    return signers.some(
      (signer) => signer.id === userId && signer.actedAt == null
    );
  }
  return step.assigneeId != null && step.assigneeId === userId;
}

/**
 * All responsible users of a step, comma-joined — co-signed steps list
 * several; snapshots predating signers fall back to the single frozen name.
 */
export function stepSignerNames(
  step:
    | Pick<ApprovalStepSnapshot, "signers" | "assigneeName">
    | null
    | undefined
): string | null {
  if (!step) return null;
  const names = (step.signers ?? [])
    .map((signer) => signer.name)
    .filter((name): name is string => Boolean(name));
  if (names.length > 0) return names.join(", ");
  return step.assigneeName;
}

export function parseApprovalRequest(raw: unknown): ApprovalRequestView {
  const record = (raw ?? {}) as Record<string, unknown>;
  const steps = Array.isArray(record.steps) ? record.steps : [];
  const actions = Array.isArray(record.actions) ? record.actions : [];
  const currentStep = record.currentStep as Record<string, unknown> | null;

  return {
    id: String(record.id ?? ""),
    subjectType: String(record.subjectType ?? ""),
    subjectId: String(record.subjectId ?? ""),
    status: (record.status ?? "pending") as ApprovalStatus,
    documentCode: (record.documentCode as string | null) ?? null,
    amountSnapshot: String(record.amountSnapshot ?? "0"),
    flow: (record.flow as ApprovalFlowView | null) ?? null,
    currentStep: currentStep
      ? {
          position: toNumber(currentStep.position),
          key: String(currentStep.key ?? ""),
          label: String(currentStep.label ?? ""),
          assigneeId: toNullableNumber(currentStep.assigneeId),
          assigneeName: (currentStep.assigneeName as string | null) ?? null,
          assigneePosition:
            (currentStep.assigneePosition as string | null) ?? null,
          assigneeDepartment:
            (currentStep.assigneeDepartment as string | null) ?? null,
          assigneeSignature:
            (currentStep.assigneeSignature as string | null) ?? null,
          signers: parseSigners(currentStep.signers),
        }
      : null,
    steps: steps.map((step) => {
      const snapshot = step as Record<string, unknown>;
      return {
        position: toNumber(snapshot.position),
        key: String(snapshot.key ?? ""),
        label: String(snapshot.label ?? ""),
        actionMode: (snapshot.actionMode === "record" ? "record" : "decide") as
          | "record"
          | "decide",
        allowedActions: Array.isArray(snapshot.allowedActions)
          ? (snapshot.allowedActions as string[])
          : [],
        // Snapshots predating the flag print every step.
        showOnPrint: snapshot.showOnPrint !== false,
        assigneeId: toNullableNumber(snapshot.assigneeId),
        assigneeName: (snapshot.assigneeName as string | null) ?? null,
        assigneePosition:
          (snapshot.assigneePosition as string | null) ?? null,
        assigneeDepartment:
          (snapshot.assigneeDepartment as string | null) ?? null,
        assigneeSignature:
          (snapshot.assigneeSignature as string | null) ?? null,
        signers: parseSigners(snapshot.signers),
      };
    }),
    submittedBy: (record.submittedBy as string | null) ?? null,
    submittedAt: (record.submittedAt as string | null) ?? null,
    decidedAt: (record.decidedAt as string | null) ?? null,
    createdById: toNullableNumber(record.createdById),
    document: parseDocument(record.document),
    actions: actions.map((action) => {
      const entry = action as Record<string, unknown>;
      const actor = (entry.actor ?? {}) as Record<string, unknown>;
      return {
        id: String(entry.id ?? ""),
        stepPosition: toNumber(entry.stepPosition),
        stepKey: String(entry.stepKey ?? ""),
        action: String(entry.action ?? ""),
        comment: (entry.comment as string | null) ?? null,
        actor: {
          id: toNullableNumber(actor.id),
          name: (actor.name as string | null) ?? null,
        },
        actedAt: (entry.actedAt as string | null) ?? null,
      };
    }),
  };
}
