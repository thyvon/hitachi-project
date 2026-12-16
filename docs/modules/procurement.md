# Procurement module

Bounded context for procurement documents. Shipped: **Purchase Request (PR)** and **Supplier Evaluation** (price comparison for approval), both wired to the core approval engine.

## Status

- Scaffold enabled (`Modules/Procurement/`).
- Purchase Request: migrations, models, service, policy, API, print sheet, web screens, feature tests.
- Supplier Evaluation: shipped — 4 tables, models/factories, repository, service, policy, endpoints, print sheet (F-PM06-03-05), web screens, feature tests.
- Approval engine lives in **core** (`App\Services\ApprovalSubjectRegistry`); each document registers itself from `ProcurementServiceProvider`.

## Boundaries

- Business module under `Modules/` (not core).
- Single-tenant: no `entity_id`.
- Endpoint recipe: versioned `Route::apiResource` + FormRequest + policy + repository + `*Resource`.

## Permissions

Appended to core `PermissionSeeder::PERMISSIONS`:

- `purchase-requests.view` / `purchase-requests.manage`
- `supplier-evaluations.view` / `supplier-evaluations.manage`

Admin gets both of each pair; staff gets `view` only. Ownership rule: update/delete require `manage` **and** `created_by` = actor (mirrors petty-cash policy).

## Domain

### Purchase request

| Field | Notes |
| --- | --- |
| `code` | Server-only `PR-HEC001` sequence (unique; retry on race) |
| `status` | This phase: `draft` \| `cancelled`. Full vocabulary reserved for approval engine |
| `pr_date` | Required date |
| `vendor_type` | `sub_con` \| `general` |
| `project_name`, `delivery_date`, `delivery_place` | Optional |
| `department` | `manage` \| `service` \| `install` \| `sale` |
| `including_vat` | bool |
| `total_amount` | Server-computed Σ(qty × price_unit) |
| `remark` | Optional |
| `requested_by` / `created_by` / `updated_by` | Actor stamps; requestor name via relation |

Lines (`purchase_request_lines`): `position`, `code?`, `description`, `uom?`, `currency` (USD), `qty`, `price_unit`, `amount` (server). Full-replace on update (`forceDelete` + bulk insert).

### Lifecycle (purchase request)

- Create → `draft` with lines + total.
- Update only while `draft`.
- `PATCH .../status` accepts `cancelled` only from `draft`.
- Delete only `draft` (soft).

### Supplier evaluation

Source form: **F-PM06-03-05**, "Supplier Selection – PRICE COMPARISON for APPROVAL" — a landscape comparison matrix with one column block per supplier, a `Total Amount` and `Payment Terms` row per supplier, a shared `Remark` column, a `Noted:` recommendation line, and four signature boxes.

Four tables, mirroring the reference `procurement-system` layout minus `entity_id`:

**`supplier_evaluations`**

| Field | Notes |
| --- | --- |
| `code` | Server-only `SE-HEC001` sequence (unique; retry on race) |
| `subject` | The sheet's `Subject :` line (e.g. "All Side") |
| `evaluation_date` | The sheet's `Date:` |
| `note` | The `Noted: …` recommendation line |
| `status` | `draft` \| `in_review` \| `approved` \| `rejected` \| `returned` — driven by the approval engine via `SyncSupplierEvaluationApprovalStatus` |
| `recommended_quotation_id` | Nullable FK → the supplier that won the most item lines; derived from the per-item winners, never client-sent |
| `awarded_total` | Server-stamped Σ of every **winning** cell's `line_total` (split awards included); the approval registry's `amount_column` |
| `created_by` / `updated_by` | Actor stamps |

**`supplier_evaluation_quotations`** — one column block per supplier

| Field | Notes |
| --- | --- |
| `supplier_name` | Free text (no supplier entity in this system) |
| `payment_terms` | The `Payment Terms` row |
| `total_amount` | **Server-computed** Σ of that supplier's `line_total`s |
| `position` | Block order (left → right) |

**`supplier_evaluation_lines`** — one row per item, shared by every supplier

| Field | Notes |
| --- | --- |
| `description` | The `Description` column |
| `qty` | The `Qty` column |
| `remark` | The single shared `Remark` column |
| `position` | Row order |

**`supplier_evaluation_prices`** — the item × supplier cell

| Field | Notes |
| --- | --- |
| `supplier_evaluation_quotation_id` + `supplier_evaluation_line_id` | Unique together |
| `unit_price` | The only user-entered number per cell |
| `line_total` | **Server-computed** `qty × unit_price` |
| `expression` | Nullable (500) — the sheet's wide cell, typed by hand like the paper form; blank → derived at read time |
| `is_winner` | The per-item choice: at most one cell per line (enforced by the FormRequest) — drives `awarded_total` and `recommended_quotation_id` |

**Server-owned, never client-sent:** `code`, every `line_total`, every quotation `total_amount`, `awarded_total`, `recommended_quotation_id`, `status` defaults.

Currency is **USD only** — the form prints `$` throughout, so the subject registers without `currency_column` and the raw amount flows to the approval bands.

**Lifecycle:** create → `draft` (full child rewrite in one transaction, bulk insert for children). Update only while `draft`. Delete only `draft` (soft). Submit/approve/reject/return/cancel are owned by the approval engine; this module only mirrors them through the listener.

## HTTP API

Base: `/api/v1/procurement` (`auth:sanctum`).

| Method | Path | Notes |
| --- | --- | --- |
| GET | `/purchase-requests` | Paginated; lean (no `lines`); `search`, `status`, `page`, `per_page` |
| POST | `/purchase-requests` | 201; loads lines + requestor |
| GET | `/purchase-requests/{purchase_request}` | Lines + requestor |
| PATCH | `/purchase-requests/{purchase_request}` | Draft only; full line replace |
| DELETE | `/purchase-requests/{purchase_request}` | Draft only |
| PATCH | `/purchase-requests/{purchase_request}/status` | `{status: "cancelled"}` from draft |
| GET | `/purchase-requests/{purchase_request}/print` | A4 portrait requisition-form PDF (Gotenberg); gated by `purchase-requests.view` only |
| GET | `/supplier-evaluations` | Paginated; lean (no children); `search`, `status`, `page`, `per_page` |
| POST | `/supplier-evaluations` | 201; loads quotations + lines |
| GET | `/supplier-evaluations/{supplier_evaluation}` | Quotations (with prices) + lines |
| PATCH | `/supplier-evaluations/{supplier_evaluation}` | Draft only; full child replace |
| DELETE | `/supplier-evaluations/{supplier_evaluation}` | Draft only |
| GET | `/supplier-evaluations/{supplier_evaluation}/print` | **A4 landscape** comparison PDF; gated by `supplier-evaluations.view` only |

Envelope: `{data}` / `{data, meta}`; errors `{statusCode, message, error, correlationId, errors}`.

Submission, action and cancellation go through the existing core approval endpoints (`/v1/approvals/...`) — no second approval API in this module.

## Print sheet

### Purchase request (unchanged)

`PurchaseRequestPrintService` renders `procurement::print.purchase-request` — the F-PM06-01-02 form: letterhead/brand/titles from `config/print.php`, 11-row padded line grid, four signature boxes in the approval-era column shape. Web side: detail page's print button → `usePrintPreview` → `fetchPrintPdf`.

### Supplier evaluation (new)

`SupplierEvaluationPrintService` renders `procurement::print.supplier-evaluation` — **A4 landscape**, matching F-PM06-03-05:

1. **Header** — company letterhead left, centered title `Supplier Selection - PRICE COMPARISON for APPROVAL`, `Subject : {subject}` left and `Date: {evaluation_date}` right beneath.
2. **Matrix** — `No · Description · Qty` then one **3-column block per supplier** (`Supplier Name` wide + `Price` + `Line Total`) then `Remark`.
   - Wide cell renders the cell's `expression` — whatever was typed, otherwise the server-derived formula in full: `(1 Unit {unit_price}$) {qty} Unit *{unit_price}$={line_total}$`.
   - `Price` prints the unit price, `Line Total` the derived `line_total`.
   - The **winning** cell's three tds are tinted `bg-green-600/10`, so the award reads per item without a second table.
   - A blank spacer row closes the item list.
3. **`Total Amount`** row — one cell per supplier block = that quotation's server `total_amount`.
4. **`Payment Terms`** row — one cell per supplier block.
5. **`Noted:`** line — the `note`.
6. **Signature block** — `<x-print.signatures :columns="$columns" />`, **identical to the PR sheet**: bilingual header strip, signature/pending slot, name and position, bottom `Date:` strip.
   - With an approval round: columns from `PrintSignatureService::forSubject('supplier_evaluation', $id)` — no fallback needed.
   - Without: four blank boxes from `config/print.php` → `documents.supplier_evaluation.signature_roles` (Prepare / Check / Certify / Approve, with the form's positions pre-filled). Rendered through the same `blankColumn` shape `PurchaseRequestPrintService` uses; names stay empty — nothing invented.
7. **Form number** bottom-right: `F-PM06-03-05`.

Titles, form number and signature roles all live in `config/print.php` under `documents.supplier_evaluation` — env-editable, nothing user-facing in Blade.

**`form_number` becomes per-document.** `config/print.php` gains `documents.purchase_request.form_number` (keeps `F-PM06-01-02`); the existing top-level `form_number` stays as the fallback so no other sheet changes behaviour.

## Approval integration

Mirrors the purchase request exactly — registration inversion, core never imports the module:

1. `ApprovalSubjectRegistry::register('supplier_evaluation', …)` from `ProcurementServiceProvider` — `amount_column => 'awarded_total'`, `code_column => 'code'`, `permission => 'supplier-evaluations.manage'`, `submittable_statuses => [draft, returned]`, `label => 'Supplier Evaluation'`, plus a `snapshot` (code, subject, date, note, per-supplier totals, recommended supplier).
2. `SyncSupplierEvaluationApprovalStatus` listener on `ApprovalStatusChanged` — `pending → in_review`, `approved → approved`, `rejected → rejected`, `returned|cancelled → draft`. The engine never writes subject tables; this is the single bridge, synchronous inside the approval transaction.
3. `SupplierEvaluationPolicy` — `viewAny/view` on `supplier-evaluations.view`; `create/update/delete` on `supplier-evaluations.manage` (+ ownership for update/delete).

Admin configures a flow whose steps are labelled `Prepare by` / `Check by` / `Certify by` / `Approve by`; the print block then renders whatever steps exist, one column each.

## Frontend

Mirrors `features/purchase-requests/`:

```
src/app/(app)/supplier-evaluations/{page.tsx,new/page.tsx,[id]/page.tsx,[id]/edit/page.tsx}
src/features/supplier-evaluations/
  supplier-evaluations-page.tsx      # list: search + status filter + pagination
  supplier-evaluation-detail.tsx     # matrix + print button (embeds in approvals)
  supplier-evaluation-form.tsx       # create/edit: lines grid × supplier blocks
  supplier-evaluation-{detail,form}-page.tsx
  supplier-evaluation-helpers.ts
  components/{supplier-evaluation-status-badge,delete-supplier-evaluation-dialog,*-skeleton}.tsx
```

- One orval key → one `queryFn` → one type; `unwrap()` inside `queryFn`/`mutationFn`; invalidate literal `["supplierEvaluations"]`.
- `useMutation` for writes, no per-mutation `onError` (global `MutationCache`).
- Print: `usePrintPreview` → `GET …/print`.
- Approvals: registered in `features/approvals/approval-subjects.ts`, `approval-types.ts` (`SUPPLIER_EVALUATION_SUBJECT`, labels, tray filter) and `subject-detail-slot.tsx`.
- Route registered in `components/layout` navigation + `breadcrumbs.ts`.
- i18n: all new copy in `messages/{en,km}.json` under `supplierEvaluations.*` — no hardcoded English.

## Performance (scale readiness)

- Index list: selected columns only, **no children** — O(page).
- Detail: one query + ordered children (quotations → prices, lines).
- Writes: one `DB::transaction`; children rewritten with one bulk `insert` each (never N×`create`).
- `code` unique + short retry on `UniqueConstraintViolationException`.
- Indexes: unique `code`, `status`, `(supplier_evaluation_id, position)` on quotations and lines, unique `(quotation_id, line_id)` on prices.
- Search: `code` / `subject` / `note` / `supplier_name` (`like`); add `pg_trgm` expression indexes when volume demands.

## Structure

```
Modules/Procurement/
  Database/{Migrations,Factories}
  Http/{Controllers,Requests,Resources}
  Models/{PurchaseRequest,PurchaseRequestLine,
          SupplierEvaluation,SupplierEvaluationQuotation,
          SupplierEvaluationLine,SupplierEvaluationPrice}
  Policies/{PurchaseRequestPolicy,SupplierEvaluationPolicy}
  Listeners/{SyncPurchaseRequestApprovalStatus,SyncSupplierEvaluationApprovalStatus}
  Providers/{ProcurementServiceProvider,RouteServiceProvider}
  Repositories/{PurchaseRequest,SupplierEvaluation}Repository{,Interface}
  Services/{PurchaseRequestService,SupplierEvaluationService,
            PurchaseRequestPrintService,SupplierEvaluationPrintService}.php
  resources/views/print/{purchase-request,supplier-evaluation}.blade.php
  routes/api.php
  Tests/Feature/{PurchaseRequest,PurchaseRequestPrint,
                 SupplierEvaluation,SupplierEvaluationPrint,
                 SupplierEvaluationApproval}Test.php
  module.json
```

## Test plan

Pest, envelope assertions, factories over raw `create`, real PostgreSQL `hitachi_test`:

- **`SupplierEvaluationTest`** — 201 on store with quotations/lines/prices; server computes `line_total`, quotation `total_amount`, and derives `awarded_total` + `recommended_quotation_id` from the per-item winners (split award sums both cells, no winner ⇒ `0`/`null`); rejects two winners on one line; rejects client-sent totals; index is lean (no children); update/delete blocked outside `draft`; policy denies `view` without permission; `code` sequence is unique.
- **`SupplierEvaluationPrintTest`** — landscape A4; renders subject, date, every line, the cell's expression in the wide cell (typed verbatim when present), `Price`/`Line Total` columns, both supplier totals, payment terms, `Noted:`, and the `bg-green-600/10` tint on a winning cell only; four signature boxes through `x-print.signatures` (one `Date:` strip each) with blank columns when no approval round exists; `F-PM06-03-05` footer.
- **`SupplierEvaluationApprovalTest`** — a four-box flow (`Prepare/Check/Certify/Approve`) seeded for `supplier_evaluation`: submit moves `draft → in_review`, every decide step signing ends at `approved`, reject ends at `rejected`; a non-draft and a second pending round are refused.

## Assumptions (flagged for review)

1. **The screenshot's values are sample data only** — nothing about them is a requirement. Only the *structure* is: columns, rows, labels, the four signature boxes, the form number. Totals are server-computed from the entered quantities and unit prices, so they always reconcile regardless of what a user types.
2. **USD only** — the form prints `$`; no `currency` column.
3. **Expression always full** — a qty-1 row prints `(1 Unit 6.21$) 1 Unit *6.21$=6.21$`, one rule with no special case, rather than the sample's shorter `1 Unit 6.21$`.
4. **Winners decide the award** — one `is_winner` checkbox per item line (radio behaviour in the client) replaces the old supplier-level recommendation: `awarded_total` is Σ of the winning cells' `line_total` (a split award is representable), and `recommended_quotation_id` is the supplier with the most winning lines (tie → the earlier block, no winner → `null`). The printed sheet tints the winning cells `bg-green-600/10`; the `Noted:` line stays the free-text `note`.
5. **Signature block reuses the PR component** — `<x-print.signatures>` (header strip + signature slot + name/position + `Date:` strip) rather than a bespoke layout matching the screenshot. The four role *titles and positions* still come from this form, via `config/print.php` → `documents.supplier_evaluation.signature_roles`, shaped exactly like `PurchaseRequestPrintService::blankColumn`.

## Deferred

- Web purchase-request edit flow refinements.
- `pg_trgm` search indexes (until volume demands).
- Supplier master data — revisit only if supplier details must be reused across documents.
