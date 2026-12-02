# Approval engine (core)

System-wide approval workflow engine — shared kernel, **not** a nwidart module.
Any business document (Purchase Request today; PO, payments, … later) submits
into it. Lives under `apps/api/app/` because it is cross-cutting: core never
imports a module (`deptrac` `App: []`), so subject modules **register**
themselves into the engine instead of the engine importing them.

Design ported from the sibling `procurement-system` `Modules/Approvals`
(single-tenant deltas: no `entity_id`, consolidated migration, no Telegram /
notifications this phase, **no TOCA** — see Assignees). Storage follows
`docs/foundation.md` §5: ULID keys, `DB::transaction` + `lockForUpdate`.

## Status

- Core feature under `app/` (Services, Models, Http, Policies, Repositories,
  Events) + `routes/api.php` (`v1/approvals`), `database/migrations`,
  `database/seeders`, `tests/Feature`.
- First subject: **Purchase Request** (`Modules/Procurement`).

## Permissions

Appended to core `PermissionSeeder::PERMISSIONS`:

- `approvals.view` — list/show/inbox/act reads
- `approvals.manage` — submit, configure flows/authority

Admin gets both; staff gets `view` only (the seeder grants every `*.view` —
any user may hold inbox tasks; acting still requires being an assignee).

## Domain

| Table | Purpose |
| --- | --- |
| `approval_settings` | Per subject type: name, active flag (unique per subject) |
| `approval_flows` | Named workflow per setting, active flag (**one active flow per subject type** — no amount bands) |
| `approval_steps` | Ordered steps of a flow: `key`, `label`, `label_kh`, `action_mode` (`decide` \| `record`), `allowed_actions`, `show_on_print`, `default_user_id` (default responder) |
| `approval_requests` | One round per submission: subject, frozen flow + `snapshot`, `amount_snapshot`, status, `current_position`, `current_assignee_id`, `decided_at` |
| `approval_request_step_assignees` | Frozen signers per step position for the round (co-sign steps hold several) |
| `approval_actions` | Audit of every act: step position/key, `action`, `comment`, `acted_by`, `acted_at` |
| `approval_drafts` | Saved assignee picks per subject, restored on the next submit preview |

### Round statuses

`pending` → `approved` \| `rejected` \| `returned` \| `cancelled`.

### Actions

- `approve` — step done; advance to next decide step, or close round `approved`
- `reject` — closes the round `rejected` (any decide step)
- `return` — closes the round `returned` (submitter may resubmit)
- `cancel` — **submitter only**, while `pending` (withdraw round)

### Step modes

- `decide` — needs an assignee; the assignee acts
- `record` — auto-recorded at submit from the frozen submitter identity
  (name/position/department/signature) — the form's Requestor box

### Assignees (no TOCA)

Authority **is the assignment** — there is no authority matrix:

- Each decide step may carry a **default responder** (`default_user_id`),
  configured in the flow editor; the submit panel pre-fills it.
- The submitter **selects** the responder from **all active users** and may
  override any default; a decide step always requires one user.
- At act time, only an assigned pending user (or the frozen current assignee)
  may act — no permission re-check.

### Flow resolution

On submit: the subject type's **active flow**. There are no amount bands —
`ApprovalFlowService` keeps at most one sibling active per setting, so the
pick can never be ambiguous. Workflow definition is snapshotted onto the
round — later flow edits never touch open or past rounds.

## Subject registration (inversion — core imports no module)

`App\Services\ApprovalSubjectRegistry` is a keyed store with **zero** module
imports. A subject module registers its definition in its service provider:

```php
ApprovalSubjectRegistry::register('purchase_request', [
    'model' => PurchaseRequest::class,
    'amount_column' => 'total_amount',
    'code_column' => 'code',
    'permission' => 'purchase-requests.manage',
    'submittable_statuses' => ['draft', 'returned'],
    'snapshot' => fn (PurchaseRequest $pr): array => [...],
]);
```

Definition keys: `model`, `amount_column`, `code_column`, `permission`,
`snapshot` (closure), optional `submittable_statuses`, `currency_column` +
`exchange_rate_column`, `type_value`. Registry helpers: `find`, `amount`
(USD-normalised when currency columns exist), `code`, `ensureSubmittable`.

## Status sync (subject side)

Engine emits `App\Events\ApprovalStatusChanged` (subject type/id, status,
acted by, comment). Each subject module registers its own listener; Purchase
Request maps `pending→in_review`, `approved→approved`, `rejected→rejected`,
`returned/cancelled→draft`, onto `purchase_requests.status`. The subject's
manual status endpoint shrinks to **cancel-only** — the engine owns approval
transitions.

## Print seam

`App\Services\PrintSignatureService::forSubject($subjectType, $subjectId)`
returns the signature columns of the subject's newest round (print-visible
steps; record steps frozen from the submitter; signed once the step carries a
decision; `pending` flag for open unsigned steps). `PurchaseRequestPrintService`
swaps its static columns for this call, **falling back to the official static
four boxes when no round exists** — the printed form always keeps its shape.

## HTTP API

Base: `/api/v1/approvals` (`auth:sanctum`).

| Method | Path | Notes |
| --- | --- | --- |
| GET | `/preview` | Resolve flow + per-step defaults and candidates (all active users) for a subject |
| PUT | `/drafts` | Save assignee picks for a subject |
| GET | `/inbox` | Rounds where the actor is a pending assignee |
| GET | `/inbox/count` | Badge count |
| GET | `/outbox` | Rounds the actor submitted |
| GET | `/requests` | Paginated list (filters: status, subject_type) |
| POST | `/requests` | Submit a subject into a flow (201) |
| GET | `/requests/{approval}` | Round detail + steps + actions |
| POST | `/requests/{approval}/actions` | `approve` \| `reject` \| `return` |
| POST | `/requests/{approval}/cancel` | Submitter withdraws |
| GET/POST/GET/PATCH/DELETE | `/settings`, `/flows` | Configuration (manage) |

## Seed

`ApprovalsSeeder`: `approval_settings` for `purchase_request`, default flow
`pr-standard` with the four form boxes (admin set as default responder on the
decide steps):

| # | key | label / labelKh | mode |
| --- | --- | --- | --- |
| 1 | `requestor` | Requestor / អ្នកសុំ | `record` (show on print) |
| 2 | `department_leader` | Department Leader / ប្រធានផ្នែក | `decide` |
| 3 | `procurement` | Procurement Dept. / នាយកដ្ឋានផ្គត់ផ្គង់ | `decide` |
| 4 | `approval` | Approval / យល់ព្រម | `decide` |

## Tests

`tests/Feature/Approval*.php` (core) + Procurement status-sync and print-seam
coverage. Contract highlights: envelope (`data.*`, `statusCode`), submit→act
state machine, cancel rules (submitter only), single-active flow resolution,
default-responder pre-fill, record-step freezing, status-sync listener, print
fallback.

