# Hrm module

Bounded context for HR records. Phase 1: **Employee Profile** — a version-history profile of extra employee detail, linked to a core `User`.

## Status

- Scaffold enabled (`Modules/Hrm/`).
- Employee profile: migration, model, factory, repository, version-history service, policy, API, feature tests.
- Web: profile dialog opened from the Users list.

## Boundaries

- Business module under `Modules/` (not core). Core owns `User`; HRM references it by **bigint FK only** (User ids stay `bigint`).
- Single-tenant: **no `entity_id`** (adapted from the reference `EmployeeProfiles` module, which was multi-tenant).
- No Organization tree in this phase: no campus/division/department FKs — `department` is free text.
- Endpoint recipe: versioned `Route::apiResource` + FormRequest + policy + repository + `*Resource`.

## Permissions

Appended to core `PermissionSeeder::PERMISSIONS`:

- `employee-profiles.view`
- `employee-profiles.manage`

Admin gets both; staff gets `view` only.

## Domain

### Employee profile (version history)

| Field | Notes |
| --- | --- |
| `user_id` | Required FK → `users` (bigint), cascade delete. **The link to the login account.** |
| `employee_no` | Optional, unique among *current* rows (validation rule — history rows keep their copies) |
| `position` | Optional free text |
| `department` | Optional free text (no org module yet) |
| `phone` | Optional |
| `gender` | `male` \| `female` \| `other`, optional |
| `date_of_birth`, `hire_date` | Optional dates |
| `address` | Optional string |
| `effective_from` | Version start date (defaults to today) |
| `effective_to` | Set when a newer version supersedes the row |
| `is_current` | Exactly one current row per user (enforced in the service transaction) |
| `created_by` / `updated_by` | Actor stamps |

History semantics (port of reference `EmployeeProfileService::record`, org fields dropped):

- `POST` = **record a version**: supplied keys change, omitted keys inherit from the current row.
- No-op when nothing changed — returns the current row, no duplicate version.
- Otherwise close the current row (`is_current=false`, `effective_to` = new version's `effective_from`) and insert the new current row — one `DB::transaction`.
- **No PATCH/DELETE**: history is append-only; a correction is a new version.

## HTTP API

Base: `/api/v1/hrm` (`auth:sanctum`).

| Method | Path | Notes |
| --- | --- | --- |
| GET | `/employee-profiles?user_id=` | Paginated history for one user, newest first (`page`, `per_page` ≤ 100) |
| POST | `/employee-profiles` | 201; records the current version (partial payload inherits the rest) |
| GET | `/employee-profiles/{employee_profile}` | Single version |

Envelope: `{data}` / `{data, meta}`; errors `{statusCode, message, error, correlationId, errors}`.

Authorization: `employee-profiles.view` for reads (`viewAny`/`view`), `employee-profiles.manage` for `create`. No update/delete abilities — append-only.

## Performance (scale readiness)

- Index `(user_id, is_current)`; history lists select profile columns + `user` `id,name` only.
- Close + insert is one transaction; no N+1 (user eager-loaded once).

## Structure

```
Modules/Hrm/
  Database/{Migrations,Factories,Seeders}
  Http/{Controllers,Requests,Resources}
  Models/EmployeeProfile
  Policies/EmployeeProfilePolicy
  Providers/{HrmServiceProvider,RouteServiceProvider}
  Repositories/{EmployeeProfileRepository,Interface}
  Services/EmployeeProfileService.php
  routes/api.php
  Tests/Feature/EmployeeProfileTest.php
  module.json
```

## Frontend

- `src/features/employees/` — dialog opened from the Users list row action ("Employee profile").
- Shows the current version (or an empty form), an edit mode that `POST`s a new version, and the version history list.
- Query key `["employeeProfiles", userId]`; mutation invalidates that key; API errors surface via the global `MutationCache` toast.

## Deferred

- Org fields (campus/division/department ids) — needs an Organization module.
- Photo upload, emergency contact, export/print.
- Role/permission hooks beyond the two permission names (e.g. self-view of own profile).
