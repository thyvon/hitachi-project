# Procurement module

Bounded context for procurement documents. Phase 1: **Purchase Request (PR)** CRUD only — approval engine deferred.

## Status

- Scaffold enabled (`Modules/Procurement/`).
- Purchase Request: migrations, models, service, policy, API, feature tests.

## Boundaries

- Business module under `Modules/` (not core).
- Single-tenant: no `entity_id`.
- Endpoint recipe: versioned `Route::apiResource` + FormRequest + policy + repository + `*Resource`.

## Permissions

Appended to core `PermissionSeeder::PERMISSIONS`:

- `purchase-requests.view`
- `purchase-requests.manage`

Admin gets both; staff gets `view` only. Ownership rule: update/delete require `manage` **and** `created_by` = actor (mirrors petty-cash policy).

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

### Lifecycle

- Create → `draft` with lines + total.
- Update only while `draft`.
- `PATCH .../status` accepts `cancelled` only from `draft`.
- Delete only `draft` (soft).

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

Envelope: `{data}` / `{data, meta}`; errors `{statusCode, message, error, correlationId, errors}`.

## Print sheet

`PurchaseRequestPrintService` renders `procurement::print.purchase-request` — the
F-PM06-01-02 form: letterhead/brand/titles all from `config/print.php` (env
`PRINT_*`, nothing in Blade), 11-row padded line grid, four signature boxes
(Requestor filled from the document, the rest blank ruled slots) in the
approval-era column shape — the approval engine later swaps one line
(`PrintSignatureService::forSubject('purchase_request', $id)`). Web side: the
detail page's print button → `usePrintPreview` dialog → `fetchPrintPdf`.

## Performance (scale readiness)

- Index list: selected columns only, `requester`/`creator` `id,name`, **no lines** — O(page).
- Detail: single query + ordered lines + requester.
- Writes: one transaction; line rewrite is one bulk `insert`.
- `code` unique + short retry on `UniqueConstraintViolationException`.
- Indexes: unique `code`, `status`, `purchase_request_id,position`.
- Search: `code` / `project_name` / `delivery_place` / `remark` (`like`); add `pg_trgm` expression indexes when volume demands.

## Structure

```
Modules/Procurement/
  Database/{Migrations,Factories}
  Http/{Controllers,Requests,Resources}
  Models/{PurchaseRequest,PurchaseRequestLine}
  Policies/PurchaseRequestPolicy
  Providers/{ProcurementServiceProvider,RouteServiceProvider}
  Repositories/{PurchaseRequestRepository,Interface}
  Services/PurchaseRequestService.php
  routes/api.php
  Tests/Feature/PurchaseRequestTest.php
  module.json
```

## Frontend

Not started (API-only this phase).

## Deferred

- Approval engine (mirror reference `Approvals` module): submit → in_review → approved/rejected/returned; TOCA columns; print/signature.
- Web PR list/detail forms.
