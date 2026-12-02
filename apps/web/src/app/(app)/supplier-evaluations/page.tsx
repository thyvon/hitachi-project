import { SupplierEvaluationsPage } from "@/features/supplier-evaluations/supplier-evaluations-page"

// (app)/layout drops this segment behind AppPreloader during SSR;
// opt out of instant-navigation validation for the auth-gated shell.
export const instant = false

export default function Page() {
  return <SupplierEvaluationsPage />
}
