# Project rules — hitachi-project

Hitachi single-tenant business system: **Laravel 13** (PHP 8.4+) · **PostgreSQL 17** · **Next.js 16**.

These rules are binding for every code change. When rules conflict, resolve in this order:

1. Security and data integrity  
2. This file (principles + conventions)  
3. Nearest existing sibling pattern in code  
4. Performance at scale  
5. Style (Pint / ESLint own formatting)

---

## 0. Non-negotiables (memorize)

| Rule | Detail |
| --- | --- |
| **API-first** | Logic, validation, authz, codes, state transitions live in `apps/api`. Web only renders and calls the API. |
| **Mimic the sibling** | Before creating anything, open the nearest file that does the same work and copy structure/naming **exactly**. Never invent a second way. |
| **ULID domain keys** | Domain entities: `HasUlids` + `SoftDeletes` + `#[Fillable]`. User FKs stay `bigint`. Do not ask — just use ULID. |
| **No `entity_id`** | Single-tenant. Authz = Spatie Roles + Policies only. |
| **Scope** | Never build a feature ahead of an approved plan. |
| **Todo list** | Maintain it for any multi-step task; keep status current. |
| **Performance** | Enterprise default: lean lists, no N+1, transactions for multi-model writes, proper indexes. Scale-ready from day one. |
| **Server owns truth** | Codes, totals, amounts, positions, status defaults are generated/stamped server-side only. |

---

## 1. Principles

### 1.1 API-first

- Client checks are UX-only hints. API response (`422`/`403`/… with `message`) is the source of truth.
- Surface API messages: wrap every orval call with `unwrap()` **inside** `mutationFn`/`queryFn` — never in `onSuccess`.
- orval clients under `apps/web/src/lib/api/**` are the contract. Regenerate on API change; never hand-edit.
- After mutations: invalidate exact query keys and re-read server state. Do not derive state locally.
- Toast text comes from the API `message` when available.

### 1.2 Consistency: mimic the sibling

- Before any endpoint, file, component, or test: open the **nearest sibling** doing the same kind of work and copy structure, naming, and patterns **exactly**.
- **One way only.** If two existing conventions conflict, follow the **majority**, apply it, mention the conflict — never invent a hybrid.
- Authority = existing code + this file. `docs/` may be stale — verify against code first.

### 1.3 Core vs modules

| Layer | Location | Contents |
| --- | --- | --- |
| **Core** | `apps/api/app/` | Auth, Users, Health, shared kernel (CorrelationId, error envelope, `BaseRepository`, `ApiResponse`). Never a nwidart module. |
| **Business** | `apps/api/Modules/<Name>/` | Bounded contexts only (Procurement, HR, …). Each module gets `docs/modules/<name>.md` **before** build. |

---

## 2. API conventions (`apps/api`)

### Structure

```
Modules/<Name>/
  Http/{Controllers,Requests,Resources}
  Models/  Policies/  Repositories/  Services/
  Providers/  Database/{Migrations,Factories}
  routes/api.php
  Tests/Feature/
```

No new top-level folders. Core stays in `app/`. Module root maps namespace (`app_folder` = `''`); migrations live in `Database/Migrations`.

### Endpoint recipe (always this order)

1. `Route::apiResource` inside `prefix('v1/...')` + `auth:sanctum`
2. `Store*` / `Update*` FormRequest — validation only; `authorize()` returns `true`
3. `$this->authorize()` with a Policy
4. Repository for reads; Service for multi-model / business writes
5. `*Resource` for output (camelCase only here)

Shared business logic → **one** Service, never copied across controllers.

### Response contract

- Success: `{data}` (201 for creates) via `ApiResponse::success` or implicit Resource wrap; list adds `{meta: {page, perPage, total}}`.
- Errors: always `{statusCode, message, error, correlationId[, errors]}` from central renderer — never hand-built 422s that omit `errors`.
- Request payloads: **snake_case**. Responses: **camelCase through Resources only** (never raw Eloquent). Exceptions: OAuth token, health probe.
- Codes/IDs/defaults (`PR-HEC001`, `short_code`, …) generated **server-side only**.

### Models & database

- Domain entities: `HasUlids` + `SoftDeletes` + `#[Fillable]`; stamp `created_by` / `updated_by`. **No `entity_id`.**
- PostgreSQL 17 (`pgsql`). Native `jsonb`; `tsvector` + `pg_trgm` for search. **No** Meilisearch/Scout — `SCOUT_*` / `MEILISEARCH_*` must not exist.
- Index for every filter/sort column you ship; unique constraints on business codes.

### Performance (enterprise bar)

| Scenario | Required pattern |
| --- | --- |
| Index/list | Select needed columns only; eager-load minimal relations (`id,name`); **do not** load full child grids |
| Detail | One query + ordered children + relations |
| Multi-model write | Single `DB::transaction` |
| Bulk children | One bulk `insert` (not N×`create`) when rewriting lists |
| Code generation | Unique constraint + short retry on race |
| N+1 | Forbidden — eager load or aggregate in the query |

---

## 3. Frontend conventions (`apps/web`)

| Area | Rule |
| --- | --- |
| **Structure** | `src/app` = thin shells (5–7 lines) → `src/features/<name>/`. Shared `unwrap`/`withAuth` in `src/lib/api-client.ts`. Kebab-case `*-page\|tab\|dialog.tsx` + `components/`. No barrel files. |
| **Data fetching** | Only orval functions. `unwrap()` inside `queryFn`/`mutationFn` + `withAuth()`. One key → one `queryFn` → one type. |
| **Query keys** | Plural string literals: `["users"]`. Never template-build (`${entity}s`). Never reuse a key with a different shape. |
| **Errors** | No per-mutation `onError` toasts — global `MutationCache` in `providers.tsx` shows API `message`. Opt out with `meta: { silent: true }` only when the form shows the error inline. All mutations use `useMutation` — no manual `saving` + try/catch. |
| **Mutations** | Invalidate the exact literal keys in `onSuccess`. |
| **UI** | shadcn `components/ui` + Tailwind tokens only. One `cn`. One Toaster (sonner). No raw palette / inline gradients. `"use client"` only when hooks/browser APIs are needed. |
| **Forms** | UX-only hints allowed; API response is authoritative. |

---

## 4. Coding consistency

| Topic | Pattern |
| --- | --- |
| **Filenames** | Kebab-case files; PascalCase classes; `StoreXRequest`, `XResource`, `XService`, `XRepository`, `XPolicy`. |
| **When → Service** | Logic spans multiple models, or is reused by more than one controller → extract to **one** `Services/XService.php`. |
| **When → Repository** | Read/filter/pagination queries live in Repository. Writes that are single-model may stay on the model/service. |
| **Validation** | Always FormRequest for endpoint payloads. No inline `validate()` in controllers for business endpoints. |
| **Comments** | Only for **why** / non-obvious constraints. Never narrate what the code obviously does. |
| **Tests** | Pest `it('does X', fn () => …)`; assert envelope (`data.*`, `statusCode`). Prefer factories over raw `Model::create`. |
| **i18n** | No hardcoded user-facing English in new UI — use `messages/{en,km}.json` keys. |
| **Naming in APIs** | Route params snake_case (`purchase_request`); JSON keys camelCase (via Resource). |

---

## 5. Verification (run before finishing)

### API

```sh
vendor/bin/pint --dirty --format agent
vendor/bin/deptrac
php artisan test --compact Modules/<X>/Tests/Feature/<File>.php   # or tests/Feature/<File>.php
```

- PHP 8.4+. Tests use real PostgreSQL `hitachi_test` — **never SQLite**.
- Contract change: API on `:8000` → `pnpm generate-client` in `apps/web` → diff `src/lib/api/**`.
- Husky pre-commit: `pint --test`, `deptrac`, web `eslint` + `tsc`.
- `vendor/bin/phpstan` skipped (larastan vs Laravel 13) — re-enable when fixed.

### Web (`apps/web`)

```sh
pnpm exec tsc --noEmit
pnpm exec eslint src
```

If errors point at `.next/types/validator.ts`: delete `.next/types` (stale, gitignored) and rerun.

---

## 6. Testing

- Feature tests: Pest `it('...', fn () => ...)`. Assert the envelope.
- **Never delete a failing test** — update it when the contract intentionally changes.
- New entity → factory (+ seeder). Prefer factories in tests.
- Core: `tests/Feature/`. Modules: `Modules/<X>/Tests/Feature/`.

---

## 7. Known inconsistencies (do not copy — fix when already in the area)

- MinIO optional (compose profile `minio`); core uses `FILESYSTEM_DISK=local`.
- `artisan serve` strips non-whitelisted env; api container runs `php -S` from `public/` so compose `DB_HOST`/`REDIS_HOST` reach the app.
- Avoid procurement-system debt: inline validation without FormRequest, 422 without `errors`, raw snake_case model returns, client-only filters, two `cn` sources, hardcoded English.

---

## Quick reference (cheat sheet)

```
ULID + SoftDeletes + #[Fillable]     → domain models
Has no entity_id                      → single-tenant
Route::apiResource + v1 + sanctum     → endpoints
FormRequest → authorize → Policy      → write path
Repository (reads) + Service (writes) → persistence
*Resource camelCase / snake_case body → casing
ApiResponse::success / central errors → envelope
Mimic nearest sibling                 → consistency
Lean list · transaction · bulk insert  → performance
pint → deptrac → test                 → done
```
