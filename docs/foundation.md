# hitachi-project — Foundation (Laravel + PostgreSQL)

**Version:** 3.0 (hitachi adaptation)
**Status:** Active. Adapted from `procurement-system/docs/foundation.md` v2.0 for:
1. **PostgreSQL 17** as the database (native `jsonb`, `tsvector`, `pg_trgm` — no external search service).
2. **Single-tenancy** — one business, no `entity_id` / EntityScope / cross-entity isolation.
3. **Core vs modules** — Auth, Users, Health, and the shared kernel live in `app/` (central system). `Modules/` is reserved for business domains only (Procurement, HR, Finance, …).
**Relationship to prior documents:** Single source of truth for hitachi product design and stack. Business-module design docs land in `docs/modules/` as each module is built.

---

## 0. What changes and what doesn't

| Area | Original (NestJS baseline) | This proposal |
|---|---|---|
| Backend framework | NestJS 11 (TypeScript) | **Laravel 13** (PHP 8.4, minimum 8.3) — current major, released March 2026; bug fixes until Q3 2027, security fixes until Q1 2028 |
| ORM | Prisma 7 | Eloquent (ships with the framework — no separate version to track) |
| Database | PostgreSQL 17 (original baseline) / MariaDB 12.3 (procurement-system) | **PostgreSQL 17** — back to the original baseline: native `jsonb`, `tsvector`, `pg_trgm`; single-tenant so no multi-entity concerns |
| Frontend | Next.js 16 / React 19 | **Unchanged in kind** — Next.js 16.3 (Active LTS, ≥ 16.3.3 for the August 2026 security release), React 19.2.x pinned ≥ 19.2.4 (React2Shell CVE-2025-55182 fix), Node.js 22 LTS |
| Approval engine logic, data model shape, roadmap phases, business risks, glossary | — | **Unchanged in substance** — only the implementation vocabulary changes (Eloquent instead of Prisma, migrations instead of `.prisma` files) |

Everything below either replaces or extends the corresponding section number in the original NestJS/Postgres baseline.

---

## 1. Product Overview

No change. See the original NestJS baseline §1. The design principles in §1.1 (configuration over code, immutable history, one engine many documents, modular boundaries, contract-first, localization from day one) all hold under Laravel/MySQL — none of them are Postgres- or Nest-specific.

---

## 2. Tech Stack

### 2.1 Backend

| Layer | Original | Proposed | Notes |
|---|---|---|---|
| Runtime | Node.js 22 | **PHP 8.4** (minimum 8.3) | Laravel 13 supports PHP 8.3–8.5. Target **8.4** — mature, security-supported, and every package below declares `^8.3` compatibility. PHP 8.5 works but offers no package-level advantage here; don't chase it in year one |
| Framework | NestJS 11 | **Laravel 13** (`^13.0`) | Released 2026-03-17. Note: Laravel no longer ships LTS releases (Laravel 6 was the last). Each major gets ~18 months of bug fixes + 2 years of security fixes; plan an annual upgrade cadence, see §2.4 |
| ORM | Prisma 7 | **Eloquent** | Ships with Laravel. Workflow shifts from a shared `.prisma` schema file to migration files as the source of truth (§4) |
| Database | PostgreSQL 17 | **PostgreSQL 17** | See §2.5 — native FTS (`tsvector` + `pg_trgm`) replaces Scout/Meilisearch |
| Cache / queue store | Redis 7.4 | **Redis 7.4+** (Redis 8.x compatible) | Laravel's `predis`/phpredis clients work with both. Pin whichever the ops team standardizes on; nothing in this design is version-sensitive |
| Job queue | BullMQ | **Laravel Queue (Redis driver) + Horizon ^5** | Horizon is Laravel's queue dashboard — direct equivalent of Bull Board |
| Auth | Passport + JWT | **Laravel Sanctum** (bundled) + custom refresh-token rotation table | Decision made (was Q10): Sanctum personal access tokens for API clients, plus a first-party `refresh_tokens` table implementing rotating refresh tokens — avoids the third-party `tymon/jwt-auth` dependency whose maintenance cadence lags framework majors. See §12 |
| Authorization | CASL | **Laravel Policies/Gates + `spatie/laravel-permission` ^7** | v6 is EOL-track; v7 is current and explicitly supported by Scramble's test matrix. Policies answer "what may this user do to this record"; the permission package answers "what role does this user hold" |
| Validation / DTOs | class-validator + class-transformer | **Form Requests** (native) + **`spatie/laravel-data` ^4** for typed DTOs | Form Requests replace per-endpoint DTO validation; laravel-data gives typed, validated data objects where a plain array isn't enough. Scramble has first-class laravel-data support |
| API contract | `@nestjs/swagger` | **`dedoc/scramble` ^0.13.42** | Infers OpenAPI 3.1 from PHP types and Form Requests. Supports `illuminate ^13`. **Pin ≥ 0.13.22**: CVE-2026-44262 (code injection via spec generation) affects 0.13.2–0.13.21. `knuckles/scribe` remains the fallback if inference gaps require manual annotation |
| Events | `@nestjs/event-emitter` | **Native Laravel Events & Listeners** | No package needed |
| Scheduling | `@nestjs/schedule` | **Laravel Task Scheduling** (native) | `routes/console.php`, driven by a single cron entry or `schedule:work`; add a scheduler-heartbeat health probe, §10 |
| Config | `@nestjs/config` + Zod | **`.env` + config files** + a boot-time validation check | Laravel doesn't validate `.env` by default; add an `AppServiceProvider::boot()` check (or `spatie/laravel-settings` for admin-editable runtime settings) so misconfiguration fails fast, matching the original intent |
| Health checks | `@nestjs/terminus` | **`spatie/laravel-health` ^1.40** (latest 1.40.2 — no 2.x exists; verified on Packagist) | Direct equivalent — DB, Redis, storage, queue-worker heartbeat, scheduler heartbeat, `/health` endpoint |
| Rate limiting | `@nestjs/throttler` | **Laravel's built-in `throttle` middleware** | No package needed |
| Decimal math | `decimal.js` | **`brick/math`** | Eloquent's `decimal` cast already returns strings (never floats) by default, which avoids the JS-float trap this row exists to prevent; `brick/math` handles arithmetic on those strings |

### 2.1.1 Backend dev-quality toolchain (pinned)

| Tool | Version | Role |
|---|---|---|
| Pest | `^4.7` | Test runner (PHPUnit 12 underneath). Pest v5 just released; adopt only after the full plugin matrix (`pest-plugin-laravel`, Scramble's dev deps, orchestra/testbench) declares support — today they cap at Pest 4.x |
| Larastan | `^3.10` | Static analysis (PHPStan 2.x for Laravel); level 6 target per setup doc |
| Laravel Pint | `^1` | Code style (official PHP-CS-Fixer wrapper) |
| `nwidart/laravel-modules` | `^13` | Module boundaries — v13 is the Laravel-13-compatible line (v12 targets L12, v11 targets L11 — match majors exactly) |
| deptrac | `deptrac/deptrac` | Boundary linting in CI — note the canonical package is now `deptrac/deptrac` (the old `qossmic/deptrac-shim` name is abandoned) |
| spatie/laravel-model-states | `^2` | Document state machines |
| spatie/laravel-health | `^2` | `/health` probes |

### 2.2 Frontend

**Same architecture as the original, versions pinned (August 2026):** Next.js **16.3.x Active LTS — pin ≥ 16.3.3**, which carries the August 2026 security release fixing two critical RCE vulnerabilities; React **19.2.x pinned ≥ 19.2.4** (`react` and `react-dom` exact-pinned, no caret — required for the React2Shell CVE-2025-55182 fix); Node.js 22 LTS; Tailwind 4; shadcn/ui; TanStack Query v5; React Hook Form + Zod v4; Orval; next-intl v4; TanStack Table v8; **`@xyflow/react` v12** (the `reactflow` npm package is deprecated/renamed — do not install `reactflow`); lucide-react. Orval simply points at whatever OpenAPI document Scramble generates instead of what Nest's Swagger module generated; the frontend does not know or care which backend produced the spec.

Two frontend rules added by this revision:
- **Pin `next`, `react`, `react-dom` exactly** (no `^`) — patch releases of this trio have carried critical security fixes in 2026; let Renovate open the PRs instead of floating.
- **Turbopack is the default build/dev engine** on Next.js 16.3 — no webpack fallback config; if a library breaks under Turbopack, replace the library rather than re-enabling webpack.

### 2.3 Infrastructure & tooling

| Concern | Original | Proposed |
|---|---|---|
| Containers | Docker + Docker Compose | Unchanged |
| Reverse proxy | NGINX / NGINX Proxy Manager | Unchanged |
| Object storage | MinIO | Optional (compose profile `minio`; core uses `FILESYSTEM_DISK=local`). Laravel's `Storage` facade has a native S3-compatible driver for when object storage is needed — presigned URLs via `Storage::disk('minio')->temporaryUrl(...)` |
| CI/CD | GitHub Actions | Unchanged |
| Monorepo tool | pnpm workspaces | **pnpm workspaces for `apps/web` only**; Laravel is not a Node project and doesn't join a pnpm workspace. See §4 for the resulting repo layout |
| Lint / format | ESLint + Prettier + Husky + lint-staged | **Laravel Pint** (PHP-CS-Fixer wrapper, official) + **Larastan** (PHPStan for Laravel) on the backend; ESLint/Prettier unchanged on the frontend; Husky stays at the repo root and simply also runs `composer pint --test` and `composer stan` |
| API tests | Jest + Supertest | **Pest** (or PHPUnit) using Laravel's built-in `Illuminate\Foundation\Testing` HTTP helpers (`postJson`, `getJson`, …) | No Supertest equivalent needed — this tooling ships with the framework |
| E2E tests | Playwright | Unchanged — the frontend is still a separate app, so Playwright still drives it end to end |
| Dependency updates | Renovate/Dependabot | Unchanged — both understand `composer.json` as well as `package.json` |
| Error tracking | Sentry | Unchanged — official first-party Laravel SDK |

### 2.4 Version policy

Laravel no longer has LTS releases — every major gets ~18 months of bug fixes and 2 years of security fixes, on an annual cadence (Laravel 13: security until March 2028). The policy therefore becomes **annual upgrade discipline** instead of "sit on an LTS":

- Pin `laravel/framework` and all first-party packages (`sanctum`, `horizon`) to exact majors in `composer.json`; commit both lockfiles.
- CI/production installs with `composer install --no-dev --prefer-dist`, gated by a frozen-lockfile check; frontend mirrors this with `pnpm install --frozen-lockfile`.
- Each Q1 when a new Laravel major lands: run the upgrade on a branch within the quarter, while the previous major still receives security fixes — never accumulate skipped majors ("skipped-version upgrades are where the pain hides").
- Same discipline for Next.js: its Active LTS line moves continuously (16.x today); track patch releases immediately via Renovate since critical fixes ship as patches.

### 2.5 PostgreSQL — the decision

**Database: PostgreSQL 17.** hitachi-project returns to the original NestJS baseline's database. Rationale:

- **Search stays in the database (decision D3‴):** multi-script search (Khmer, Thai, Lao, Japanese, Chinese) uses Postgres native **`tsvector` + `pg_trgm`** — no Meilisearch, no Scout, no Mroonga, no external search service. One fewer Compose service, one fewer failure mode; `pg_trgm` GIN indexes handle substring/fuzzy matching, `to_tsvector` handles tokenized full-text (with `simple` configuration for non-space-delimited scripts, plus trigram as the practical path for Khmer/Thai).
- **`jsonb` is first-class** — no `JSON`-as-`LONGTEXT` caveats, indexable expressions, `@>` containment operators for config/snapshot lookups.
- **Single-tenant** — no multi-entity partitioning concerns; one database, one business.
- **Ops:** `pg_dump` for backups, `pg_isready` healthchecks, official `postgres:17` image.

Laravel's `pgsql` driver is first-party and stable. Do **not** install `laravel/scout` or `meilisearch/*` packages.

---

## 3. Design Patterns

### 3.1 Architecture-level

#### Modular Monolith
Still one deployable artifact, still strict internal boundaries — enforced differently. Laravel doesn't have Nest's compile-time module system, so use **`nwidart/laravel-modules` ^13** (v13 is the Laravel-13 line; match package major to framework major exactly): each business module gets its own service provider, routes file, config, migrations, and namespace. A module may only be consumed through the classes it explicitly binds in its service provider (its "public API"); reaching into another module's `Models` or `Repositories` namespace directly is the equivalent violation of Nest's "only import the public barrel" rule. Enforce it with a Larastan custom rule or **`deptrac/deptrac`** in CI — note the canonical package name is now `deptrac/deptrac` (the old `qossmic/*` names are abandoned). The ruleset direction: *every other layer is forbidden from depending on a module's internal layer; only the module itself may see its own internals.*

#### Domain-Driven Design (light)
Unchanged. Same ubiquitous language (`PurchaseRequisition`, `GoodsReceiptNote`, `ApprovalStage`), same glossary (§14 of the original NestJS baseline), now expressed as Eloquent model class names instead of Prisma model names.

#### Event-Driven Architecture
- In-process: native Laravel **Events + Listeners** (`Event::listen`, or attribute-based listener discovery) for immediate side effects like audit logging.
- Deferred: **Laravel Queue** (Redis driver) for anything slow or retryable — notifications, PDF rendering, escalation sweeps — with **Horizon** for visibility, retries, and metrics, replacing BullMQ + Bull Board one-for-one.
- Event naming: unchanged — `<aggregate>.<past-tense-verb>`, e.g. `requisition.submitted`. Implement as Laravel event class names (`RequisitionSubmitted`) with that string exposed as a constant for anything that needs the wire-format name (webhooks, audit rows).

#### Contract-First API
The intent survives, the mechanism inverts slightly. Nest generates the OpenAPI spec *from* decorators the developer writes deliberately. Laravel + Scramble instead **infers** the spec from Form Request rules and PHP return types the developer would write anyway — arguably less ceremony, same outcome: **the frontend client is always generated, never hand-written.** Wire the Orval codegen step into CI in Phase 0, exactly as the original warns — "if it's a manual step, it will be abandoned by week six" applies regardless of backend language.

#### Layered Architecture (within each module)
```
Controller  →  Service  →  Repository  →  Eloquent
   HTTP        business       data          DB
  concerns      logic        access
```
Structurally identical to the original. Controllers hold no business logic, services hold no raw Eloquent query chains beyond what the repository exposes, repositories hold no business rules. The one Laravel-specific temptation to resist: Eloquent makes it easy to call `Model::where(...)` directly from a controller or service. Don't — route all reads and writes for a module through that module's repository, same discipline as the original, for the same reason (one place to optimize a query, natural home for scoping).

### 3.2 Code-level

| Pattern | Where it is used | Laravel implementation |
|---|---|---|
| **Repository** | Every module | Plain PHP class wrapping Eloquent queries, bound to an interface in the module's service provider |
| **Dependency Injection** | Framework-wide | Laravel's service container; interface bindings in `register()` for anything with a plausible second implementation (`StorageServiceInterface`, `NotificationChannelInterface`) |
| **DTO** | Every endpoint | Form Requests for input; **API Resources** (`JsonResource`) for output — Resources are Laravel's direct answer to "never expose a model directly," shaping the response and preventing column leakage the same way the original's response DTOs did |
| **Strategy** | Approval condition evaluators, assignee resolvers, quorum evaluators, notification channels | Plain classes implementing a small interface, resolved from the container by a key stored in configuration data — identical in spirit to the original |
| **Specification** | Approval condition trees | Same JSON structure (§5.5), same recursive evaluator — the pattern doesn't touch the database, so nothing changes here |
| **Chain of Responsibility** | Approval stage progression | Unchanged in design |
| **State Machine** | Document lifecycles | **`spatie/laravel-model-states`** — a maintained, Laravel-idiomatic finite-state-machine package — or a hand-rolled `TransitionGuard` base class if the team prefers no dependency here, matching the original's own base class |
| **Polymorphic Association** | Approvals, attachments, audit, comments | **Native Eloquent polymorphic relations** (`morphTo` / `morphMany`) — this is arguably a strict improvement over the original, since Prisma has no first-class polymorphic-association support and the original design already had to work around that; Eloquent supports it out of the box |
| **Snapshot / Memento** | Approval workflow versioning | JSON column, same as original |
| **Observer / Pub-Sub** | Audit log, notifications | **Eloquent Model Observers** for model-lifecycle events, plus the Events/Listeners above for domain events — subscribers still know about events, domain modules still don't know about subscribers |
| **Unit of Work** | Multi-table writes | `DB::transaction()` wraps number assignment + state change + audit write, replacing `prisma.$transaction()` |
| **Guard + Policy** | Route authorization | Roles via `spatie/laravel-permission` say who you are; **Laravel Policies** say what you may do to which record — this is a closer native fit than the original's CASL-on-Nest-Guards combination, since Policies are a first-class Laravel concept |
| **Scoping** | ~~Entity scoping~~ **N/A (single-tenant)** | No `BelongsToEntity` / `EntityScope` / `entity_id`. Authorization = Roles (Spatie) + Laravel Policies only |
| **Interceptor** | Cross-cutting concerns | **Laravel Middleware** — response shaping, correlation IDs, timing all move here; Laravel doesn't distinguish interceptors from middleware the way Nest does, so this collapses into one concept |

#### Document state machines

Unchanged — see §3.2 of the original NestJS baseline. The state lists for Purchase Requisition, RFQ, Purchase Order, and Goods Receipt Note don't reference the framework or database at all.

### 3.3 Cross-cutting guarantees (added in revision 2.0)

These are framework-level rules enforced once in the shared kernel so no module has to remember them:

1. **N+1 prevention:** `Model::preventLazyLoading(! app()->isProduction())` is called in `AppServiceProvider::boot()`. Lazy-loading in dev/test throws immediately instead of shipping silent per-row queries to production. Larastan and Pint will not catch this class of bug — only this runtime rule does.
2. **Audit immutability:** the `audits` table is append-only by construction — the audit surface exposes *no* update/delete repository methods, and a Pest test asserts that attempting `update()`/`delete()` on an audit row throws. Database-level defense-in-depth: grant only `SELECT`/`INSERT` on `audits` to the application DB user.
3. **Timezone policy (D11):** all timestamps stored in **UTC** (`created_at`, `updated_at`, approval deadlines, SLA clocks); a single IANA timezone setting is used only for *display* and for computing local-date boundaries in escalation sweeps. Escalation jobs always evaluate against UTC instants.
4. **CORS + CSRF:** Sanctum's SPA mode requires explicit configuration from day one — `config/cors.php` allows only the web app's origins with `supports_credentials: true`; `SANCTUM_STATEFUL_DOMAINS` lists the web origin; cookie-based auth for the first-party SPA, bearer tokens for mobile. Both configs live in `.env.example` from Phase 0.
5. **Scheduler heartbeat:** escalation sweeps and SLA dashboards depend on the scheduler being alive; `spatie/laravel-health` gets a scheduled-task heartbeat check alongside the queue-worker probe so a dead `schedule:work` fails `/health` instead of failing silently.
6. **Single-tenant (hitachi):** no entity scoping, no `EntityScope` middleware, no `BelongsToEntity` trait, no `entity_id` columns. Authorization is Roles/Policies only (Spatie permission + Laravel Policies).

---

## 4. Repository Structure

```
hitachi-project/
├── apps/
│   ├── api/                        # Laravel 13 — standalone PHP project, own composer.json
│   │   ├── app/                    # CORE SYSTEM (not modules)
│   │   │   ├── Console/
│   │   │   ├── Exceptions/
│   │   │   ├── Http/
│   │   │   │   ├── Middleware/      # CorrelationId (no EntityScope — single-tenant)
│   │   │   │   └── Controllers/     # Health, Auth, Users (core)
│   │   │   ├── Models/             # User (kernel model)
│   │   │   ├── Providers/
│   │   │   └── Support/            # BaseRepository, ApiResponse, PaginatedResource
│   │   ├── Modules/                 # BUSINESS DOMAINS ONLY (Procurement, HR, Finance, …)
│   │   │   └── (empty in Phase 0 — Example used only as scaffold proof)
│   │   ├── database/               # Framework-level migrations (users, cache, jobs, permissions, health, tokens)
│   │   ├── config/
│   │   ├── routes/
│   │   │   ├── api.php              # Core routes: /health (unversioned), v1/auth, v1/users
│   │   │   └── console.php
│   │   ├── tests/
│   │   ├── composer.json
│   │   └── artisan
│   └── web/                        # Next.js 16.3
├── packages/
│   └── shared-types/
├── docker/
├── docs/
│   ├── foundation.md               # THIS FILE
│   ├── project-setup-and-architecture.md
│   ├── modules/                    # one doc per BUSINESS module, added as built
│   └── adr/
├── .github/workflows/ci.yml
├── pnpm-workspace.yaml
└── README.md
```

**Core vs modules rule:** Auth, Users, Health, and the shared kernel are **core** (`app/`) — every system needs them. `Modules/` is only for bounded business contexts (Procurement, HR, Finance, …).

The main structural difference from the original: **`apps/api` is its own PHP project root**, not a member of the pnpm workspace. It gets its own CI job (PHP toolchain, `composer install`, Pest, Pint, Larastan) running alongside — not inside — the Node-based job for `apps/web`.

### 4.1 Anatomy of a module

```
Modules/Catalog/
├── Http/
│   ├── Controllers/
│   │   ├── ItemController.php
│   │   └── CategoryController.php
│   ├── Requests/                    # was DTO — input validation
│   │   ├── CreateItemRequest.php
│   │   └── UpdateItemRequest.php
│   └── Resources/                   # was response DTO — output shaping
│       ├── ItemResource.php
│       └── ItemCollection.php
├── Models/
│   ├── Item.php
│   ├── Category.php
│   └── ItemPrice.php
├── Repositories/
│   ├── ItemRepositoryInterface.php
│   └── ItemRepository.php
├── Services/
│   └── ItemService.php
├── Policies/
│   └── ItemPolicy.php
├── Events/
│   └── ItemPriceChanged.php
├── Listeners/
├── Jobs/                            # queued work — was a BullMQ processor
├── database/
│   ├── migrations/
│   ├── factories/
│   └── seeders/
├── Providers/
│   └── CatalogServiceProvider.php   # binds interfaces, registers routes — the module's "index.ts"
├── routes/
│   └── api.php
└── module.json
```

Every module looks identical. No exceptions — same rule as the original, same reasoning.

---

## 5. Approval Engine

The engine's **design is entirely unchanged** — §5.1 through §5.5 and §5.9–§5.12 of the original NestJS baseline describe action types, stage configuration, quorum rules, assignee resolvers, the specification-pattern condition tree, guardrails, delegation/escalation, the API surface, and the UI requirements, and none of that depends on Nest or Postgres. Read those sections as-is. What follows covers only the parts that touch storage or transaction mechanics.

### 5.6 Data model — storage deltas

Same tables, same columns, same relationships as the original NestJS baseline §5.6, with these substitutions:

| Original (Postgres/Prisma) | hitachi (Postgres/Eloquent) |
|---|---|
| `jsonb` columns (`name`, `verb_past`, `definition`, `context`, `payload`, `workflow_snapshot`, `config`) | **`jsonb`** — unchanged, native, indexable |
| UUID v7 primary keys | **ULID** via Laravel's native `HasUlids` trait (`CHAR(26)` / `ulid()` column) — time-sortable, zero extra packages |
| `prisma.$transaction()` | `DB::transaction(function () { ... })` |
| `SELECT … FOR UPDATE` | `->lockForUpdate()` — identical row-locking semantics on Postgres |

Every table listed in the original NestJS baseline §5.6 (`approval_action_types` through `approval_delegations`) carries over unchanged in name, columns, and purpose — only expressed as Laravel migrations instead of `.prisma` model blocks, and as Eloquent models instead of Prisma Client types.

### 5.7 Runtime algorithm

Unchanged step-for-step from the original NestJS baseline §5.7, with the transaction and locking primitives swapped per the table above. Idempotency-key handling and concurrent-actor handling are storage-agnostic and need no changes.

### 5.8 Versioning and snapshots

Unchanged. "A workflow definition is never edited once it has been used" and the full-JSON-snapshot-per-instance rule are business rules, not database features.

---

## 6. Core Data Model

Table shapes are unchanged from the original NestJS baseline §6.1–§6.7 — same tables, same key columns, same relationships. Apply these substitutions uniformly wherever the original says `jsonb`, `Decimal`, or `UUID`:

| Original type | PostgreSQL type |
|---|---|
| `jsonb` (localized text, specs, addresses) | **`jsonb`** |
| `Decimal(18, 4)` (money) | `numeric(18,4)` — Eloquent's `decimal` cast returns a string, never a float |
| UUID primary key | ULID (`ulid()` column, `HasUlids`) — single PK convention repo-wide |
| Prisma enum (closed sets, e.g. document status) | PHP 8.1+ **native enum** backed by a `string` column via an Eloquent cast |

### 6.8 Modelling rules — deltas only

- **Money, localized text, soft delete, line numbers:** unchanged from the original — none of those rules are database-specific.
- **Indexes:** unchanged in intent (one on every FK, every filtered `status` column, `document_no`, and the search columns; composite index on `approval_tasks (assignee_id, status)` for the inbox query). Postgres indexes the same columns for the same reasons; Laravel's schema builder hides syntax differences (`$table->index(['assignee_id', 'status'])`).
- **Search columns:** this is the one place the storage engine choice materially changes the column design. See §7.3 below — it replaces the original's `search_vector tsvector` + `search_raw text` pair.

---

## 7. Conventions

### 7.1 General

| Original | Proposed |
|---|---|
| Database: `snake_case`, plural table names | **Unchanged** — this happens to be both Prisma's convention (via `@@map`) *and* Eloquent's native default, so nothing to configure |
| Prisma models: `PascalCase` singular, mapped via `@@map` | Eloquent models: `PascalCase` singular — same convention, no mapping annotation needed, it's the framework default |
| API routes: `kebab-case` plural | Unchanged — `/api/v1/purchase-requisitions` |
| TypeScript: `PascalCase` classes, `camelCase` variables | PHP: `PascalCase` classes, `camelCase` methods and variables (PSR-12) |
| Files: `kebab-case.role.ts` | PHP: `StudlyCase.php` matching the class name (PSR-4 / Laravel convention) — `ItemService.php`, `CreateItemRequest.php` |
| Events: `<aggregate>.<past-tense-verb>` | Unchanged as the wire-format string; the PHP class itself is `StudlyCase` (`RequisitionSubmitted`) |

**Every table still gets:** `id`, `created_at`, `updated_at`, `created_by`, `updated_by`, `deleted_at` where soft-deletable — Laravel's `$table->timestamps()` and `SoftDeletes` trait cover most of this with less boilerplate than the original required.

**API:** versioned under `/api/v1`, cursor pagination for large lists (Laravel's `cursorPaginate()` is native), offset pagination for small admin lists, consistent error envelope (`{ statusCode, message, error, correlationId }` — implement once in `App\Exceptions\Handler`), every endpoint typed so Scramble can infer it, mutating endpoints accept an idempotency key — all unchanged from the original.

**Git / commit conventions:** unchanged — `main` ← `develop` ← `feature/*`, PR + CI green required, Conventional Commits.

**Comments:** unchanged — explain *why*, never *what*.

### 7.2 Document numbering

Unchanged in design from the original NestJS baseline §7.2 — same `document_number_formats` table, same tokens, same rules (generated inside the transaction that changes document state, assigned on submit not on draft creation, immutable once assigned, indexed separately from the primary key). The concurrency test the original calls out — **generate 100 numbers in parallel, assert zero duplicates** — matters just as much here; write it against `DB::transaction()` + `lockForUpdate()` on the sequence row exactly as the original wrote it against Prisma's equivalents.

### 7.3 Search — PostgreSQL native FTS + trigram (decided, D3‴)

The multi-script requirement (Khmer, Thai, Lao, Japanese, Chinese — none space-delimited) is served **inside PostgreSQL**:

| Content | Method | Notes |
|---|---|---|
| Free text, every locale | `tsvector` generated column + GIN index; query with `to_tsvector`/`plainto_tsquery` (config `simple` for non-Latin scripts) | Store both a `search_vector` (tsvector) and the raw text |
| Substring / fuzzy / Khmer–Thai practical path | `pg_trgm` GIN index on the raw text column | Trigram matching works without word boundaries — the main path for scripts without spaces |
| Codes and identifiers (SKU, document numbers) | Plain indexed column + `LIKE 'prefix%'` / exact match | Typo tolerance not needed for identifiers |

Implementation rules:
- `CREATE EXTENSION IF NOT EXISTS pg_trgm;` in a migration (Compose: official `postgres:17` image includes it).
- Normalize input before indexing and querying: Unicode NFC, strip zero-width characters (`U+200B`), collapse whitespace.
- Validate with real Khmer/Thai/Lao data in Phase 1 before committing the schema (recall/precision spike).
- **Never install** `laravel/scout` or `meilisearch/*` — search is a repository concern with query-builder/`whereRaw` + parameter binding.

### 7.4 Definition of Done

Unchanged from the original NestJS baseline §7.4, with the tooling nouns swapped:

- [ ] Endpoint appears correctly in the generated OpenAPI spec (Scramble) with a typed response Resource
- [ ] Frontend client regenerated (Orval) and committed
- [ ] Input validated via a Form Request; invalid input returns 422 with a useful message (Laravel's default validation error shape — align the error envelope here with the rest of the API)
- [ ] Authorization enforced via a Policy — verified by attempting it as a lower-privileged role
- [ ] Errors handled centrally in `App\Exceptions\Handler`; no stack trace reaches the client outside local/debug mode
- [ ] Unit tests (Pest) on the service's business logic
- [ ] All user-facing strings present in every configured locale
- [ ] Loading, empty, and error states exist in the UI
- [ ] Works at phone width — approvers act from phones
- [ ] Audit event emitted if the action changes business data
- [ ] Manually tested against seed data that resembles reality

---

## 8. Feature Roadmap

Phase intent, ordering, and exit criteria are **unchanged** from the original NestJS baseline §8 — same four phases, same week estimates, same "one department completes a full month without falling back" exit criterion for Phase 2. Only the checklist items that name a specific tool change:

### 8.1 Phase 0 — Skeleton (weeks 1–2)

**Repository & tooling**
- [ ] Two-toolchain repo per §4 — pnpm workspace for `apps/web`, standalone Composer project for `apps/api`
- [ ] Laravel Pint + Larastan on the backend; ESLint + Prettier unchanged on the frontend; Husky at the repo root runs both
- [ ] GitHub Actions: two parallel jobs (PHP: lint → stan → Pest; Node: lint → typecheck → build) on every PR
- [ ] `README.md` with a working "clone to running in 3 commands" section covering both toolchains

**Environment**
- [ ] Docker Compose: **PostgreSQL 17**, Redis 7.4, MinIO (optional profile), api, web (no Meilisearch)
- [ ] `.env.example` with a boot-time config validation check — including CORS origins and `SANCTUM_STATEFUL_DOMAINS` from day one
- [ ] `pg_trgm` extension migration ready for search-bearing tables (added with first search feature)
- [ ] Seed: roles, units of measure, action types, one admin user (Laravel seeders)
- [ ] `php artisan migrate:fresh --seed` as the one-command reset, mirroring the original's `pnpm db:reset`

**Shared kernel**
- [ ] Laravel bootstrap with global Form Request validation conventions
- [ ] Base `Repository` interface/class — **no entity-context middleware / no BelongsToEntity (single-tenant)**
- [ ] `Model::preventLazyLoading()` enabled outside production (§3.3)
- [ ] Global exception handler producing the standard error envelope
- [ ] `spatie/laravel-health` `/health` endpoint with db, redis, storage, queue-worker **and scheduler-heartbeat** probes
- [ ] Scramble wired at `/docs`, explicitly configured to scan each module's `routes/api.php` (Scramble does not pick up nwidart module routes by default)
- [ ] `PaginatedResource`, `TransitionGuard` base
- [ ] `DocumentNumberService` (§7.2)
- [ ] MinIO disk (optional profile `minio`) via Laravel's native S3-compatible filesystem driver, presigned URLs via `temporaryUrl()`; core defaults to `FILESYSTEM_DISK=local`
- [ ] Horizon wired with one demo job

**Web skeleton**
- [ ] Unchanged from the original NestJS baseline §8.1 — Next.js 16, Tailwind 4 + shadcn/ui, app shell, next-intl, TanStack Query, Orval codegen against the Scramble-generated spec, reusable `DataTable`

**Exit criteria:** unchanged — `GET /health` callable from the web app through the generated client, running in Docker, reachable at a staging URL, all configured locales rendering correctly.

### 8.2–8.4

Unchanged in scope from the original NestJS baseline §8.2–§8.4 — swap only the named tools where they appear (e.g. "CASL ability factory" → "Policies + `spatie/laravel-permission` role setup"; "BullMQ escalation job" → "Laravel queued job + scheduler entry"). Every checkbox item's *business content* — auth, org structure, catalog, suppliers, the full approval engine build-out in weeks 9–13, requisitions, RFQ/PO/GRN/three-way-match in Phase 3 — is identical.

---

## 9. Testing Strategy

| Layer | Original | Proposed |
|---|---|---|
| Unit | Jest | **Pest ^4.7** — quorum evaluation, condition trees, resolver strategies, state transitions, UoM conversion, number generation, price resolution — same coverage targets |
| Integration | Jest + Supertest + real Postgres | **Pest + Laravel's built-in HTTP test helpers + real PostgreSQL in Docker** — no Supertest equivalent needed. Repository queries, transaction correctness, FTS/trigram search behaviour, concurrent number generation |
| E2E | Playwright | Unchanged — still Playwright against the Next.js app (Pest v4's browser plugin is noted as a future consolidation option once its ecosystem support is proven) |
| Manual | — | Unchanged — everything visual, plus non-Latin script rendering |

**Rules — unchanged from the original §9:** no coverage target, every bug gets a test before a fix, the approval engine gets the most tests in the system (same specific list: quorum boundaries, unreachable quorum, skipped stages, empty resolution, self-approval removal, concurrent actions on the same stage, amendment mid-approval, delegation chains). Additions specific to this stack:
- **Integration tests must run against real PostgreSQL in Docker, never SQLite** — full-text (`tsvector`/`pg_trgm`) and `jsonb` behaviour cannot be exercised on SQLite.
- ~~Every entity-scoped model gets a negative scoping test~~ — N/A single-tenant.
- **Audit immutability test:** update/delete attempts on audit rows must throw (§3.3).

---

## 10. Environments, Deployment & Backup

Structurally unchanged from the original NestJS baseline §10 — same three environments, same `develop`→staging / tag→production flow, same "migrations run as a separate step before the new API container starts" rule, same backwards-compatible-migration discipline (add columns before writing to them, drop a release after they stop being read).

Deltas:

- **Migrations:** `php artisan migrate` as the separate pre-boot step, replacing Prisma's migration step. Laravel migrations are PHP files, not a DSL compiled into SQL — review them in PR the same way the original expects `.prisma` diffs to be reviewed.
- **Backup:** `pg_dump` (or physical backup tooling for large databases), same retention policy — nightly retained 30 days, weekly retained 6 months, both copied off the server, restore tested before go-live and quarterly thereafter.
- **Monitoring:** `spatie/laravel-health`'s `/health` endpoint replaces Terminus — now including a **scheduler heartbeat probe** so escalation sweeps failing to run surfaces in monitoring rather than silently; Horizon's dashboard gives the queue-depth and failed-job visibility BullMQ's board gave; the "dashboard for stuck approvals — instances pending beyond SLA" requirement is unchanged and is a query against `approval_instance_stages`, not a framework feature either way.

---

## 11. Decisions & Open Questions

### 11.1 Decisions carried over, unchanged

D2 (modular monolith, not microservices), D4 (approval rules stored as data), D5 (workflow snapshot per instance), D6 (action types are a table, not an enum), D7 (in-app notifications first), D8 (documents cancelled, never deleted), D9 (prices append-only) — all framework- and database-independent, all still stand as written in the original NestJS baseline §11.1.

### 11.1 Decisions superseded by this proposal

| # | Original decision | hitachi decision | Rationale |
|---|---|---|---|
| D1 | PostgreSQL 17 → MariaDB 12.3 (procurement-system) | **D1‴ — PostgreSQL 17 restored** | §2.5 — native `jsonb`/`tsvector`/`pg_trgm`; single-tenant; no external search service |
| D3 | Search: tsvector → Scout/Meilisearch (procurement-system) | **D3‴ — Postgres native FTS + `pg_trgm`** | §7.3 — one less service; trigram covers non-space-delimited scripts |
| D10 | Contract-first API via `@nestjs/swagger` | **D10′ — API-spec-inferred via `dedoc/scramble` ^0.13.42**, frontend client still generated via Orval | See §3.1 |
| D13 | Entity scoping via global-scope trait | **Dropped — single-tenant** | No `entity_id`; Roles/Policies only |

*A superseded decision is still closed — this table exists so the reasoning is traceable, not so D1/D3/D10 get re-litigated line by line.*

### 11.2 Decisions closed in revision 2.0 (formerly open questions)

| # | Was open | Decision | Rationale |
|---|---|---|---|
| Q9 → closed | Search engine | **Postgres native FTS + pg_trgm** | §7.3 — no external service on single-tenant hitachi |
| Q10 → closed | Sanctum vs. `tymon/jwt-auth` | **Sanctum personal access tokens + first-party rotating refresh-token table** | Keeps auth on a first-party-maintained package; refresh rotation is ~50 lines of migration + service |
| Q11 → closed | ULID vs. UUID v7 | **ULID via Laravel's native `HasUlids` trait** | Zero extra packages, time-sortable, idiomatic Laravel default |

New decisions added with this revision:

| # | Decision | Rationale |
|---|---|---|
| D11 | All timestamps stored UTC; org-level IANA timezone for display/local-date boundaries; escalation jobs evaluate UTC instants | §3.3 — prevents double-fire/never-fire escalation bugs across server timezones |
| D12 | Audit rows append-only at application *and* database level | §3.3 — "immutable history" must be enforced, not aspirational |
| D13 | Entity scoping enforced by a shared global-scope trait, mandatory negative tests per scoped model | §3.3 — middleware alone leaks data on any forgotten `where` clause |
| D14 | `next`, `react`, `react-dom` exact-pinned; Renovate-managed patch bumps | §2.2 — 2026 shipped multiple critical fixes as patch releases for this trio |

### 11.3 Open questions — carried over unchanged

Q1 (document number templates), Q2 (initial locale set), Q3 (org entity levels), Q4 (initial approval policy), Q5 (multi-currency), Q6 (tax handling), Q7 (backup destination/retention), Q8 (who administers users/workflows) — all unchanged from the original baseline, all still open, all still needed by the same phases.

---

## 12. Security Baseline

Unchanged in substance from the original NestJS baseline §12 — every bullet point applies regardless of framework:

- Secrets never in Git; `.env` gitignored, `.env.example` holds dummies.
- HTTPS only, no plain HTTP path to the API.
- Passwords: bcrypt cost 12 (Laravel's default hasher, already bcrypt — just confirm the cost factor), never logged, never in a Resource.
- Tokens: **Sanctum personal access tokens + first-party rotating refresh tokens (Q10 closed)** — short-lived access, one-time-use refresh with reuse detection, Redis-backed revocation. Cookie-based Sanctum SPA auth for the web client; bearer tokens for mobile.
- CORS/CSRF: explicit allowlist of the web app's origins only (`supports_credentials: true`), `SANCTUM_STATEFUL_DOMAINS` pinned in `.env` — configured in Phase 0, per §3.3.
- Rate limiting on login and password reset at minimum — Laravel's `throttle` middleware.
- Input: every mutating endpoint goes through a Form Request; unexpected fields rejected, not silently ignored (`$request->validated()` only returns declared fields — the Laravel-native equivalent of the original's `whitelist: true, forbidNonWhitelisted: true`).
- SQL: Eloquent and the query builder parameterize by default; any raw query uses parameter binding (`DB::select($sql, $bindings)`), never string interpolation.
- File uploads: validate MIME type and size, generate storage keys server-side, never trust the client filename, serve via short-expiry presigned URLs — all native to Laravel's `Storage` facade and validation rules.
- Authorization tested negatively: for each role, confirm what it *cannot* do — write this as a Pest test per Policy.
- Audit rows append-only: no update/delete paths in code, restricted DB grants, immutability test in CI (D12).
- Approval integrity, audit trail coverage: unchanged — these are business rules on the approval engine and audit module, not framework features.
- Dependency scanning enabled on the repository — Renovate/Dependabot cover `composer.json` too; additionally run `composer audit` in CI (it would have caught e.g. CVE-2026-44262 in Scramble < 0.13.22).

---

## 13. Risks

All business risks from the original NestJS baseline §13 carry over unchanged (approval engine over/under-built, configuration complexity, scope creep, user adoption, data loss before backups exist, concurrency bugs). One risk is added, specific to this proposal:

| Risk | Impact | Mitigation |
|---|---|---|
| **Multi-script search via `tsvector`/`pg_trgm` is less battle-tested than external engines for this specific requirement** | Poor catalog usability for Khmer/Thai/Lao content, discovered late | Build a throwaway spike with real Khmer/Thai/Lao/Japanese/Chinese sample data in Phase 1 *before* committing the schema; prefer `pg_trgm` GIN for space-less scripts, validate recall/precision manually |
| **Annual Laravel major upgrades are now mandatory (no LTS exists)** | Falling two majors behind turns routine upgrades into migrations | §2.4 policy: upgrade branch opens within Q1 of each major release while security coverage on the previous major overlaps; Renovate keeps minors/patches flowing continuously |
| **Pest v5 is brand-new; ecosystem packages currently cap at Pest 4.x** | Premature adoption breaks CI resolution | Pin Pest `^4.7` until Scramble's dev deps and orchestra/testbench declare v5 support; revisit quarterly |

---

## 14. Glossary

Unchanged — see the original NestJS baseline §14 in full. The business vocabulary (Purchase Requisition, RFQ, Quotation, PO, GRN, Supplier Invoice, three-way match, Item, Category, UoM, Cost Center, Budget Line, Commitment, Workflow, Stage, Task, Action type, Quorum, Resolver, Delegation, Reassignment, Escalation) describes the product, not the implementation — it doesn't change with the stack.

---

## 16. Verified Stack & Compatibility Matrix (as of August 2026)

Every pairing below was verified against current release notes and package requirement ranges. This table is the checklist to re-run at each annual Laravel major.

| Component | Version | Verified compatible with | Source of truth |
|---|---|---|---|
| PHP | 8.4 (min 8.3, supports up to 8.5) | Laravel 13 declares `8.3–8.5` | laravel.com/docs/releases |
| Laravel | `^13.0` (13.x, released 2026-03-17) | bug fixes Q3 2027, security Q1 2028 | laravelversions.com |
| MariaDB | ~~12.3 LTS~~ → **PostgreSQL 17** (hitachi) | Laravel `pgsql` driver first-party | postgresql.org |
| Redis | 7.4+ (Redis 8.x works) | Laravel cache/session/queue drivers | — |
| Sanctum | bundled with framework | SPA cookie auth + PATs | laravel.com/docs |
| spatie/laravel-permission | `^7` (v6 EOL-track) | in Scramble's supported test matrix | Packagist |
| spatie/laravel-data | `^4` | first-class Scramble schema support | scramble.dedoc.co |
| dedoc/scramble | `^0.13.42` (pin ≥ 0.13.22 — CVE-2026-44262) | requires `illuminate ^10|^11|^12|^13`, PHP `^8.1` | Packagist |
| nwidart/laravel-modules | `^13` (match framework major exactly) | v13 = Laravel 13 line — **business modules only**; core is `app/` | GitHub releases |
| deptrac | `deptrac/deptrac` (new canonical name) | CI boundary linting | Packagist |
| ~~Laravel Scout / Meilisearch~~ | **NOT INSTALLED** | search is native Postgres FTS (§7.3) | — |
| Pest | `^4.7` (PHPUnit 12 underneath) — **not v5 yet** | Scramble dev deps + orchestra/testbench cap at Pest 4.x today | pestphp.com, Packagist |
| Larastan | `^3.10` (PHPStan 2.x) | Laravel 13 | GitHub releases |
| Horizon / model-states / health | `^5` / `^2` / `^1.40` | first-party + Spatie majors current for L13; laravel-health has no 2.x line | Packagist |
| Node.js | 22 LTS | Next.js 16 minimum is 20.9 | nextjs.org |
| Next.js | 16.3.x Active LTS, **exact-pin ≥ 16.3.3** (Aug 2026 critical RCE fixes) | React 19.2 required | nextjs.org/blog |
| React / ReactDOM | 19.2.x, **exact-pin ≥ 19.2.4** (React2Shell CVE-2025-55182) | Next.js 16 pairs with React 19.2 canary-stable APIs | react.dev advisories |
| Tailwind CSS | 4.x | shadcn/ui current templates target v4 | tailwindcss.com |
| TanStack Query / Table | v5 / v8 | React 19 compatible | tanstack.com |
| Zod | 4.x (+ `@hookform/resolvers` current) | React Hook Form integration | github.com |
| Flow diagrams | **`@xyflow/react` v12** — never install deprecated `reactflow` | React 19 compatible | xyflow.com |
| next-intl | 4.x | Next.js 16 App Router | next-intl.dev |
| Orval | latest | consumes Scramble's OpenAPI 3.1 output | orval.dev |
| PostgreSQL | 17 | Laravel `pgsql` driver; `pg_trgm` in official image | postgresql.org |

**Known non-pairings to avoid:** `reactflow` (deprecated) on React 19; Pest 5 before ecosystem support; `qossmic/deptrac-shim`; **`laravel/scout` + `meilisearch/*` (not used — native FTS)**; Scramble < 0.13.22 (CVE); MariaDB/MySQL drivers as default (use `pgsql`).

---

## 17. Change Log

| Version | Date | Change |
|---|---|---|
| 1.0 | — | Initial proposal: Laravel/MySQL-MariaDB stack, patterns, repository structure, approval-engine storage deltas, data-model deltas, conventions, search strategy, roadmap deltas, testing, deployment, security, risks. Frontend stack and all business-level design carried over unchanged from the NestJS baseline |
| 2.0 | 2026-08-26 | Stack revision: pinned every component to current stable versions with verified compatibility (§16); Laravel 13 + PHP 8.4 + MariaDB 12.3 LTS; Next.js 16.3 LTS ≥16.3.3 and React ≥19.2.4 exact-pinned; closed Q9 (Scout+Meilisearch as search engine), Q10 (Sanctum + rotating refresh tokens), Q11 (ULID); added §3.3 cross-cutting guarantees; version policy rewritten around Laravel's post-LTS annual cadence |
| 3.0 | 2026-11-18 | **hitachi-project adaptation:** PostgreSQL 17 restored (native `jsonb`/`tsvector`/`pg_trgm`, no Scout/Meilisearch); single-tenant (dropped D13 entity scoping, EntityScope, BelongsToEntity, entity_id); core (Auth/Users/Health) in `app/` — `Modules/` reserved for business domains only |
