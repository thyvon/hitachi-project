# hitachi-project

Hitachi single-tenant business system — Laravel 13 (PHP 8.4) + PostgreSQL 17 + Next.js 16.

Foundation copied from `procurement-system`, adapted for **PostgreSQL** (native FTS) and **single-tenancy** (no entity scoping).

## Layout

```
hitachi-project/
├── apps/
│   ├── api/          # Laravel 13 — core system + business modules
│   └── web/          # Next.js 16 — thin UI shell
├── packages/         # Shared TS types (web only)
├── docker/           # php + web Dockerfiles
├── docs/             # foundation, setup, modules/, adr/
└── .github/workflows # CI (api + web)
```

**Core vs modules:** Auth, Users, Health, and the shared kernel live in `apps/api/app/`. `Modules/` is reserved for business domains only (Procurement, HR, Finance, …).

## Quick start

```bash
docker compose up -d postgres redis   # infra (MinIO optional: --profile minio)
pnpm dev:api                          # starts api (+ postgres/redis) in Docker
pnpm dev:web                          # Next.js on :3000
# one-time inside the api container:
docker compose exec api composer install
docker compose exec api php artisan key:generate
docker compose exec api php artisan migrate --seed
```

- API: http://localhost:8000 (health: `/api/health`, docs: `/docs/api`)
- Web: http://localhost:3000
- Object storage: MinIO is **optional** (profile `minio`); core uses `FILESYSTEM_DISK=local`.

## Production

Production runs from `docker-compose.prod.yml` (php-fpm + baked-in code, no
source mounts) behind the host's Cloudflare tunnel, following the same pattern
as the other sites on this server:

```
Cloudflare edge → cloudflared (host service) → 127.0.0.1:8091 (nginx container)
  → /        web:3000   Next.js
  → /api     api:9000   Laravel php-fpm
  → /storage volume      public-disk uploads
```

```bash
cp .env.production.example .env.production   # then fill in APP_KEY, DB_PASSWORD, SEED_ADMIN_PASSWORD
make prod          # build + start
make migrate       # php artisan migrate --force
make seed          # first deploy only — creates admin@hitachi.local
make optimize      # config/route/view caches
```

The Cloudflare side: add a public hostname `hitachi.systemsolution.online` →
`http://localhost:8091` to the tunnel in the Zero Trust dashboard (this also
creates the DNS record). Day-to-day ops: `make status`, `make prod-logs`,
`make migrate`, `make optimize` — see `make help`.

## Quality gates

```bash
# API (apps/api)
vendor/bin/pint --test
vendor/bin/phpstan analyse
vendor/bin/deptrac
php artisan test

# Web (apps/web)
pnpm lint && pnpm typecheck
```

## License

MIT — see [LICENSE](LICENSE).
