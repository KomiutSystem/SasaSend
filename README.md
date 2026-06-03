# SasaSend V1 — Multi-Tenant Delivery Platform API

SasaSend is a **multi-tenant SaaS platform** that delivery providers (matatu SACCOs, courier
startups, boda networks) onboard onto and pay a monthly subscription to use. SasaSend is **not**
a courier — it does not employ riders, hold parcels, or touch delivery/COD money. It is the
software each provider uses to run their own deliveries: managing pickup points, riders,
parcels, chain-of-custody tracking, and recipient-confirmed handovers, with SMS notifications.

- **Tenancy:** isolated silos — single database, row-level scoping by `provider_id` via a
  `BelongsToProvider` global scope. Platform super-admins (`provider_id = null`) bypass the scope.
- **Auth:** Laravel Sanctum API tokens. Roles via spatie/laravel-permission
  (`super-admin`, `provider-admin`, `agent`, `rider`).
- **Recipient confirmation:** SMS OTP read to the agent/rider, who enters it to close delivery.
  `delivered` is reachable **only** after a valid OTP.
- **Country-agnostic:** country (ISO-3166) and currency (ISO-4217) are per-provider data; money
  is stored in integer minor units; phone numbers normalized to E.164.
- **SMS:** Advanta / QuickSMS behind a swappable `SmsGateway` contract; sends are queued and
  logged to `sms_messages`; delivery receipts (DLR) are polled on a schedule.

This is the Laravel 13 REST API backend (PHP 8.3). The web dashboard is a separate later
sub-project.

## Architecture at a glance

- **Laravel 13** stateless REST API, token-authenticated.
- **MySQL 8** primary store, **Redis** for queue + cache + session — both via Docker.
- Feature modules are vertical slices; each registers its routes in `routes/modules/*.php`
  (globbed by `routes/api.php`). All routes are under the `/api` prefix.

## Requirements

- PHP 8.3 with Composer (both on PATH)
- Docker (for MySQL 8 + Redis)
- The `predis` PHP Redis client is used (`REDIS_CLIENT=predis`) — no PHP extension needed.

## Docker: database & Redis

MySQL 8 and Redis run via `docker-compose.yml`:

```bash
docker compose up -d        # start MySQL 8 + Redis (detached)
docker compose ps           # check both are healthy
docker compose down         # stop (add -v to also drop the data volumes)
```

Defaults (override via `.env`):

| Service | Host | Port | Credentials |
|---|---|---|---|
| MySQL 8 | 127.0.0.1 | 3306 | db `laravel`, user `laravel`, password `secret` |
| Redis 7 | 127.0.0.1 | 6379 | no password |

The `.env` is pre-configured: `DB_CONNECTION=mysql`, cache/queue/session on Redis,
`REDIS_CLIENT=predis`. An application key is already set.

## Install, migrate, seed

```bash
composer install                       # install PHP dependencies
cp .env.example .env                   # if you don't already have a .env
php artisan key:generate               # only if APP_KEY is not set
docker compose up -d                   # ensure MySQL + Redis are up

php artisan migrate:fresh --seed       # build the schema and seed roles + demo data
```

`migrate:fresh --seed` runs `RoleSeeder` (the four V1 roles) and `DemoSeeder`, which creates a
runnable demo tenant:

| Item | Value |
|---|---|
| Provider | `Demo Courier Co` (slug `demo-courier`, country KE, currency KES) |
| Plan | `Demo Starter` |
| Provider-admin | `admin@demo.test` / `password` |
| Agent | `agent@demo.test` / `password` |
| Pickup point | `Demo CBD Hub` |

Both seeders are idempotent, so `php artisan db:seed` can be re-run safely.

## Running

```bash
php artisan serve                      # serve the API at http://localhost:8000
php artisan queue:work                 # process queued SMS jobs (Redis)
php artisan schedule:work              # run scheduled tasks locally
```

Scheduled tasks (see `routes/console.php`):

- `sms:poll-dlr` — every 10 minutes, polls the SMS gateway for delivery receipts.
- `billing:generate-invoices` — monthly (1st @ 02:00), rolls usage into provider invoices.

You can also run these on demand:

```bash
php artisan sms:poll-dlr
php artisan billing:generate-invoices --period=2026-05
```

## Tests

The suite runs on Pest against an in-memory SQLite database (configured in `phpunit.xml`),
so it does not touch your MySQL/Redis containers and is parallel-safe.

```bash
php artisan test                       # run the full suite
php artisan test --filter EndToEnd     # just the end-to-end delivery flow
```

The end-to-end test (`tests/Feature/EndToEndDeliveryTest.php`) proves the whole flow wired
together: login → create parcel → receive → handover → arrive → ready → issue OTP (SMS faked)
→ confirm with the right code → `delivered`, with a complete tracking-event timeline, plus the
headline tenant-isolation guarantee (Provider A cannot read Provider B's parcels).

## API reference

See **[docs/api.md](docs/api.md)** for the full endpoint reference. The design spec lives at
`docs/superpowers/specs/2026-06-04-sasasend-v1-api-design.md`.

Quick map of the surface (all under `/api`, JSON, Sanctum):

- `POST /auth/login`, `POST /auth/logout`, `GET /me`
- super-admin: `/admin/providers`, `/admin/plans`, `/admin/subscriptions`
- provider-scoped: `/pickup-points`, `/riders`, `/parcels`, `/users`
- parcel actions: `POST /parcels/{code}/receive|handover|arrive|ready|dispatch`,
  `POST /parcels/{code}/otp` (issue), `POST /parcels/{code}/confirm` (verify),
  `GET /parcels/{code}/events`, `GET /parcels/{code}/legs`
- billing: `GET /billing/usage`, `GET /billing/invoices`
- public (no auth): `GET /track/{code}`
