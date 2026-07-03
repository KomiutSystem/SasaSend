# Deploying SasaSend to Railway

One Railway **project** ("SasaSend") holds four services:

| Service | Source | What it is |
|---|---|---|
| **api** | repo root — `Dockerfile` | Laravel API (nginx + php-fpm) |
| **web** | `web/Dockerfile` (root context) | Next.js white-label frontend |
| **MySQL** | Railway plugin | primary database |
| **Redis** | Railway plugin | cache / queue |

The frontend serves every tenant; a courier's domain (e.g. `niccomoversparcels.co.ke`)
is pointed at **web**, and the host→tenant middleware maps it to that tenant's
landing + login. "SasaSend" itself stays unlaunched until its own domain is bought —
nothing points at the bare platform.

---

## 1. Project + databases (already created via CLI)

```
railway init --name SasaSend --workspace "Tony's Projects"
railway add --database mysql
railway add --database redis
```

## 2. The `api` service

Root directory: **`/`** (repo root). Builder: **Dockerfile** (via `railway.json`).

**Variables** (Railway → api → Variables). Reference the DB plugins so they stay in sync:

```
APP_NAME=SasaSend
APP_ENV=production
APP_KEY=            # set to `php artisan key:generate --show` output (secret; not committed)
APP_DEBUG=false
APP_URL=https://${{api.RAILWAY_PUBLIC_DOMAIN}}

LOG_CHANNEL=stderr

DB_CONNECTION=mysql
DB_HOST=${{MySQL.MYSQLHOST}}
DB_PORT=${{MySQL.MYSQLPORT}}
DB_DATABASE=${{MySQL.MYSQLDATABASE}}
DB_USERNAME=${{MySQL.MYSQLUSER}}
DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}

REDIS_HOST=${{Redis.REDISHOST}}
REDIS_PORT=${{Redis.REDISPORT}}
REDIS_PASSWORD=${{Redis.REDISPASSWORD}}

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

PLATFORM_DOMAIN=sasasend.app

# SMS (per-provider creds live on the Provider row; this is only the gateway base)
ADVANTA_SMS_BASE_URL=https://sms.tenasms.com

# M-Pesa Daraja — fill from the customer's app before taking live payments
MPESA_ENV=sandbox
MPESA_CONSUMER_KEY=
MPESA_CONSUMER_SECRET=
MPESA_SHORTCODE=
MPESA_PASSKEY=
MPESA_CALLBACK_URL=https://${{api.RAILWAY_PUBLIC_DOMAIN}}/api/payments/mpesa/callback
MPESA_C2B_CONFIRMATION_URL=https://${{api.RAILWAY_PUBLIC_DOMAIN}}/api/payments/mpesa/c2b/confirmation
MPESA_C2B_VALIDATION_URL=https://${{api.RAILWAY_PUBLIC_DOMAIN}}/api/payments/mpesa/c2b/validation
```

`start.sh` runs `migrate --force` on every boot, so the schema is applied automatically.
**Seed once** after the first deploy (Railway → api → Shell, or `railway run`):

```
php artisan db:seed --class=RoleSeeder
php artisan db:seed --class=PlatformAdminSeeder     # creates admin@sasasend.app
php artisan db:seed --class=NiccoMoversSeeder        # onboards the first customer
php artisan db:seed --class=BranchNetworkSeeder      # branches, managers, tills
```

### Queue worker (SMS delivery)

Add a second **api**-image service (or a Railway "cron"/worker) with the start command:

```
php artisan queue:work --tries=3 --sleep=3
```

Without a worker, SMS jobs queue but never send.

## 3. The `web` service

> **Monorepo build (how it's wired):** there are **no `railway.json` files** — a
> root one would hijack every `railway up` (which always uploads the git root)
> and build the Laravel image for whatever service it targets. Instead each
> service names its own Dockerfile with the **`RAILWAY_DOCKERFILE_PATH`** variable,
> and both build from the git-root context:
>
> - `api` → `RAILWAY_DOCKERFILE_PATH=Dockerfile`
> - `web` → `RAILWAY_DOCKERFILE_PATH=web/Dockerfile`
>
> `web/Dockerfile` is multi-stage (build `next build --output=standalone`, then a
> minimal `node server.js` runtime) and copies `web/*` with paths relative to the
> repo root. This needs no dashboard settings, so `railway up --service web` from
> the repo root Just Works.

**Variables:**

```
RAILWAY_DOCKERFILE_PATH=web/Dockerfile
NEXT_PUBLIC_API_URL=https://${{api.RAILWAY_PUBLIC_DOMAIN}}   # baked in at build time
NEXT_PUBLIC_PLATFORM_DOMAIN=sasasend.app
DEFAULT_TENANT=nicco    # bare *.up.railway.app preview URL serves this tenant; unset → platform
```

`NEXT_PUBLIC_*` are compiled into the bundle, so they must be present at **build**
time — the Dockerfile declares them as `ARG`s and Railway passes service variables
into the build automatically.

## 4. Point the customer's domain at `web`

1. Railway → **web** → Settings → Networking → **Custom Domain** → `niccomoversparcels.co.ke`.
2. At the registrar, add the CNAME Railway shows (root domains: use the registrar's
   ALIAS/ANAME, or a `www` CNAME + redirect).
3. Mark the domain verified on the tenant so the API resolves it:
   ```
   php artisan tinker --execute="\App\Models\Provider::where('slug','nicco-movers')->update(['custom_domain'=>'niccomoversparcels.co.ke','custom_domain_verified_at'=>now()]);"
   ```
4. Visit `https://niccomoversparcels.co.ke` → their branded landing + tracker;
   `…/login` → their staff door.

## 5. Deploy

- **GitHub (recommended):** connect the repo to each service; Railway auto-deploys on push to `main`.
- **CLI (from the repo):** `railway up --service api` and `cd web && railway up --service web`.

---

### Notes
- Never commit `APP_KEY` or gateway secrets — set them only in Railway → Variables.
- CORS is open (`*`) because tenant domains can't be enumerated; safe under stateless bearer-token auth (no cookies). See `config/cors.php`.
- The M-Pesa C2B callback path must not contain the word "mpesa" for Safaricom to accept it in production — rename the route before going live with real C2B (tracked separately).
