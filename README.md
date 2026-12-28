# Oathost Customer Portal

A standalone Laravel application that will become the Oathost customer portal (provisionally `my.oathost.com`).
It is independent of the public Next.js website: no shared code, sessions or database. WHMCS stays the business engine.

**Status:** Phases 1–13 are implemented with production/live validation pending. WHMCS and mail credentials, a DNS provider, hook installation, and deployment configuration are environment-specific. See `PHASE_STATUS.md` for details.

## Stack

PHP 8.3+, Laravel 13, Blade, Livewire 4 (includes Alpine), Tailwind CSS 4, Vite 8, PostgreSQL, Redis.

## Install

Needs PHP 8.3+ with `pdo_pgsql` and `redis` extensions, Composer 2, Node 20.19+ or 22.12+, PostgreSQL and Redis.

```sh
composer install
cp .env.example .env
php artisan key:generate
# Create the databases, then set DB_PASSWORD (and APP_DEBUG=true for local work) in .env
createuser -P oathost
createdb -O oathost oathost_portal
createdb -O oathost oathost_portal_test
php artisan migrate
npm ci --ignore-scripts
npm run build
```

On Linux, run the `createuser`/`createdb` commands as the `postgres` user.

## Commands

| Task | Command |
|---|---|
| Server, queue worker and Vite together | `composer dev` |
| Server only | `php artisan serve` |
| Queue worker | `php artisan queue:work redis --tries=5 --timeout=180` |
| Scheduler (local) | `php artisan schedule:work` |
| Migrations | `php artisan migrate` |
| Tests | `composer test` |
| Code style | `vendor/bin/pint` |
| Frontend build | `npm run build` |

## Configuration

- Database: `DB_*` variables. See `docs/DATABASE.md`.
- Redis: `REDIS_*`. Queue, cache and sessions use databases 0, 1 and 2. Give each environment its own `REDIS_PREFIX` if a server is shared.
- Health check: `GET /up` returns 200, or 503 if PostgreSQL or Redis fails.

## Documentation

Start with `docs/README.md` for the numbered implementation guides and the CyberPanel deployment runbook (`docs/15-deploy-cyberpanel-vps.md`). Also see `docs/ARCHITECTURE.md`, `docs/DATABASE.md`, `docs/DEVELOPMENT.md` (local setup, tests, operations), `docs/INTEGRATIONS.md`, `docs/IMPLEMENTATION_ROADMAP.md`, and `PHASE_STATUS.md`.
