export type PeriodKey = "month" | "quarter" | "year";

export type KpiSummary = {
  totalSpendUsd: number;
  spendDelta: string;
  pendingApprovalsCount: number;
  pendingApprovalsUsd: number;
  urgentApprovalsCount: number;
  activeDocumentsCount: number;
  openPrsCount: number;
  openEvaluationsCount: number;
  approvedRequestsCount: number;
  approvedRequestsUsd: number;
  inReviewCount: number;
};

export type MonthlySpendPoint = {
  monthKey: "jun" | "jul" | "aug" | "sep" | "oct" | "nov";
  purchaseRequestsUsd: number;
  evaluationsUsd: number;
};

export type SpendBreakdownItem = {
  key: "approved" | "inReview" | "draft" | "evaluations";
  amountUsd: number;
  sharePercent: number;
  documentsCount: number;
  barClass: string;
  dotClass: string;
};

export type PendingApprovalRow = {
  id: string;
  code: string;
  docTypeKey: "purchaseRequest" | "evaluation";
  title: string;
  department: string;
  requestor: string;
  currentStep: string;
  submittedBy: string;
  submittedDate: string;
  amountUsd: number;
  href: string;
};

export type RecentDocumentRow = {
  id: string;
  code: string;
  docTypeKey: "purchaseRequest" | "evaluation";
  CounterpartyOrRequester: string;
  department: string;
  date: string;
  amountUsd: number;
  status: "approved" | "in_review" | "returned" | "rejected";
  href: string;
};

export const KPI_BY_PERIOD: Record<PeriodKey, KpiSummary> = {
  month: {
    totalSpendUsd: 96_450,
    spendDelta: "+8.6%",
    pendingApprovalsCount: 8,
    pendingApprovalsUsd: 41_300,
    urgentApprovalsCount: 3,
    activeDocumentsCount: 21,
    openPrsCount: 14,
    openEvaluationsCount: 7,
    approvedRequestsCount: 11,
    approvedRequestsUsd: 52_750,
    inReviewCount: 6,
  },
  quarter: {
    totalSpendUsd: 284_900,
    spendDelta: "+6.2%",
    pendingApprovalsCount: 8,
    pendingApprovalsUsd: 41_300,
    urgentApprovalsCount: 3,
    activeDocumentsCount: 58,
    openPrsCount: 41,
    openEvaluationsCount: 17,
    approvedRequestsCount: 34,
    approvedRequestsUsd: 168_400,
    inReviewCount: 6,
  },
  year: {
    totalSpendUsd: 1_142_600,
    spendDelta: "+11.4%",
    pendingApprovalsCount: 8,
    pendingApprovalsUsd: 41_300,
    urgentApprovalsCount: 3,
    activeDocumentsCount: 196,
    openPrsCount: 138,
    openEvaluationsCount: 58,
    approvedRequestsCount: 127,
    approvedRequestsUsd: 731_900,
    inReviewCount: 6,
  },
};

export const MONTHLY_SPEND_TREND: MonthlySpendPoint[] = [
  {
    monthKey: "jun",
    purchaseRequestsUsd: 58_400,
    evaluationsUsd: 12_300,
  },
  {
    monthKey: "jul",
    purchaseRequestsUsd: 64_900,
    evaluationsUsd: 14_100,
  },
  {
    monthKey: "aug",
    purchaseRequestsUsd: 52_700,
    evaluationsUsd: 11_800,
  },
  {
    monthKey: "sep",
    purchaseRequestsUsd: 78_250,
    evaluationsUsd: 16_400,
  },
  {
    monthKey: "oct",
    purchaseRequestsUsd: 71_600,
    evaluationsUsd: 15_200,
  },
  {
    monthKey: "nov",
    purchaseRequestsUsd: 84_300,
    evaluationsUsd: 18_650,
  },
];

export const SPEND_BREAKDOWN: SpendBreakdownItem[] = [
  {
    key: "approved",
    amountUsd: 52_750,
    sharePercent: 55,
    documentsCount: 11,
    barClass: "bg-chart-1",
    dotClass: "bg-chart-1",
  },
  {
    key: "inReview",
    amountUsd: 18_900,
    sharePercent: 20,
    documentsCount: 6,
    barClass: "bg-chart-2",
    dotClass: "bg-chart-2",
  },
  {
    key: "draft",
    amountUsd: 12_450,
    sharePercent: 13,
    documentsCount: 8,
    barClass: "bg-chart-3",
    dotClass: "bg-chart-3",
  },
  {
    key: "evaluations",
    amountUsd: 12_350,
    sharePercent: 12,
    documentsCount: 7,
    barClass: "bg-chart-4",
    dotClass: "bg-chart-4",
  },
];

export const PENDING_APPROVALS: PendingApprovalRow[] = [
  {
    id: "apr-1",
    code: "PR-HEC012",
    docTypeKey: "purchaseRequest",
    title: "HVAC Spare Parts & Refrigerant Reorder",
    department: "Manage",
    requestor: "Dara Vann",
    currentStep: "Department Leader",
    submittedBy: "Sokha Chan",
    submittedDate: "2026-11-09",
    amountUsd: 18_450,
    href: "/approvals",
  },
  {
    id: "apr-2",
    code: "SE-HEC009",
    docTypeKey: "evaluation",
    title: "Transformer Oil & Insulation Supplies (3 Quotations)",
    department: "Service",
    requestor: "Bopha Meas",
    currentStep: "Procurement Dept.",
    submittedBy: "Bopha Meas",
    submittedDate: "2026-11-09",
    amountUsd: 6_780,
    href: "/approvals",
  },
  {
    id: "apr-3",
    code: "PR-HEC011",
    docTypeKey: "purchaseRequest",
    title: "Data Center UPS Battery Replacement",
    department: "Install",
    requestor: "Rithy Kem",
    currentStep: "Department Leader",
    submittedBy: "Rithy Kem",
    submittedDate: "2026-11-08",
    amountUsd: 4_500,
    href: "/approvals",
  },
  {
    id: "apr-4",
    code: "SE-HEC008",
    docTypeKey: "evaluation",
    title: "Copper Cable & Conductor Supply Comparison",
    department: "Manage",
    requestor: "Nary Pich",
    currentStep: "Procurement Dept.",
    submittedBy: "Nary Pich",
    submittedDate: "2026-11-08",
    amountUsd: 7_920,
    href: "/approvals",
  },
  {
    id: "apr-5",
    code: "PR-HEC010",
    docTypeKey: "purchaseRequest",
    title: "Office Furniture Refit — Phnom Penh Office",
    department: "Sale",
    requestor: "Vireak Lim",
    currentStep: "Department Leader",
    submittedBy: "Vireak Lim",
    submittedDate: "2026-11-07",
    amountUsd: 1_960,
    href: "/approvals",
  },
  {
    id: "apr-6",
    code: "PR-HEC009",
    docTypeKey: "purchaseRequest",
    title: "Emergency Generator Service Kit",
    department: "Install",
    requestor: "Sokha Chan",
    currentStep: "Procurement Dept.",
    submittedBy: "Sokha Chan",
    submittedDate: "2026-11-10",
    amountUsd: 485,
    href: "/approvals",
  },
];

export const RECENT_DOCUMENTS: RecentDocumentRow[] = [
  {
    id: "doc-1",
    code: "PR-HEC011",
    docTypeKey: "purchaseRequest",
    CounterpartyOrRequester: "Dara Vann",
    department: "Manage",
    date: "2026-11-10",
    amountUsd: 12_600,
    status: "approved",
    href: "/purchase-requests",
  },
  {
    id: "doc-2",
    code: "PR-HEC010",
    docTypeKey: "purchaseRequest",
    CounterpartyOrRequester: "Sovannarith Keo",
    department: "Service",
    date: "2026-11-10",
    amountUsd: 840,
    status: "in_review",
    href: "/purchase-requests",
  },
  {
    id: "doc-3",
    code: "SE-HEC008",
    docTypeKey: "evaluation",
    CounterpartyOrRequester: "3 Quotations Compared",
    department: "Install",
    date: "2026-11-09",
    amountUsd: 2_310,
    status: "approved",
    href: "/supplier-evaluations",
  },
  {
    id: "doc-4",
    code: "PR-HEC009",
    docTypeKey: "purchaseRequest",
    CounterpartyOrRequester: "Channary Ouk",
    department: "Sale",
    date: "2026-11-08",
    amountUsd: 9_450,
    status: "returned",
    href: "/purchase-requests",
  },
  {
    id: "doc-5",
    code: "SE-HEC007",
    docTypeKey: "evaluation",
    CounterpartyOrRequester: "Mekong Steel Supplier",
    department: "Manage",
    date: "2026-11-07",
    amountUsd: 3_150,
    status: "approved",
    href: "/supplier-evaluations",
  },
  {
    id: "doc-6",
    code: "PR-HEC008",
    docTypeKey: "purchaseRequest",
    CounterpartyOrRequester: "Piseth Hong",
    department: "Service",
    date: "2026-11-06",
    amountUsd: 320,
    status: "rejected",
    href: "/purchase-requests",
  },
];
