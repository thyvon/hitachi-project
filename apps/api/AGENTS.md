# API app guidelines

**Project rules live in the root [`AGENTS.md`](../../AGENTS.md)** — follow those first (API-first, mimic sibling, ULID, endpoint recipe, envelope, performance bar, gates).

This file only holds Laravel Boost bootstrap notes. It is not a second rulebook.

## Prerequisites

```sh
php -v
composer -V
```

If missing, install PHP 8.4+ / Composer for the OS, then ask the user to restart the terminal before continuing.

## Laravel Boost

Already installed in this repo (`laravel/boost` in `composer.json`). Do **not** re-run `boost:install` interactively — it hangs. Rely on root `AGENTS.md` for conventions.

## Gotchas specific to this API

- Test DB is **PostgreSQL** `hitachi_test` (see `phpunit.xml`). Never switch tests to SQLite.
- Module migrations load from `Modules/<Name>/Database/Migrations` (`config/modules.php` → `app_folder` = `''`).
- After changing module layout or paths, run `composer dump-autoload -o`.
- Redis may be unreachable from the host shell — use `CACHE_STORE=array` (and `DB_URL=` if needed) for one-off artisan migrate/seed outside Docker.
