# 15. Deploying on a CyberPanel VPS (`my.oathost.com`)

This is a production deployment procedure for a VPS that already runs CyberPanel (OpenLiteSpeed or LiteSpeed Enterprise) and will serve this Laravel portal at `https://my.oathost.com`. It is a runbook, not a claim that deployment has been performed. Menu names vary slightly between CyberPanel versions; verify the displayed paths/Document Root before changing files, and never delete existing content on a shared website.

CyberPanel notes:

- OpenLiteSpeed does **not** automatically honor `.htaccess` rewrite files unless rewrite/`autoLoadHtaccess` is enabled for that vhost/context.
- This deployment keeps the app at `/home/my.oathost.com/portal-app` and points the standalone vhost document root at its `public/` directory. Keep the existing `public_html` in place.

## 1. Decide the CyberPanel site shape

`my.oathost.com` is confirmed as a standalone website/vhost with its own document root, PHP settings, logs and SSL.

### Confirmed target VPS values

- The site is a standalone CyberPanel website at `my.oathost.com`; SSL has already been issued.
- OS: Ubuntu 24.04.5 LTS.
- Site user/group: `myoat9367:myoat9367`; site home: `/home/my.oathost.com`.
- Application root: `/home/my.oathost.com/portal-app`; keep it outside the web root.
- The website uses PHP 8.3.37 at `/usr/local/lsws/lsphp83/bin/php`, with `pdo_pgsql` and `redis` extensions. Use this same binary for CLI commands.
- Local Redis is active and returned `PONG` on `127.0.0.1:6379`.
- The operator confirms PostgreSQL is installed; do not install another PostgreSQL server. The supplied preflight showed no active default `postgresql` systemd unit, so identify the existing service/endpoint and verify it is reachable before running migrations. Set `DB_HOST`/`DB_PORT` to that endpoint.
- Configure the standalone website's OpenLiteSpeed `docRoot` as `/home/my.oathost.com/portal-app/public`. Keep the existing `/home/my.oathost.com/public_html` in place; do not remove or replace it.

Because the portal is a single Laravel app (not a static site), configure PHP, rewriting, document root and SSL on the standalone website's vHost.

## 2. Prerequisites and DNS

1. Create/confirm the DNS record for `my.oathost.com`:
   - `A my` → VPS IPv4 address; `AAAA my` → VPS IPv6 if the server is reachable over IPv6.
   - If DNS is hosted elsewhere, add the same record there; if CyberPanel DNS hosts the zone, add it under DNS → Add DNS Records.
   - If using a `CNAME` to another name, make sure it ultimately points to the VPS and does not conflict with `A`/`AAAA`.
   - Verify with `dig +short my.oathost.com A` (and `AAAA`) and wait for propagation before requesting SSL.
2. Ensure ports 80/443 are open to the internet. Restrict CyberPanel admin (`8090`) and any database/Redis ports with the firewall/VPN; do not expose PostgreSQL/Redis publicly.
3. Install/verify PHP **8.3+** in CyberPanel for the site. Required extensions: `ctype, curl, dom, fileinfo, filter, hash, intl, mbstring, openssl, pcntl (CLI), pdo, pdo_pgsql, redis, session, tokenizer, xml, zip` (plus common PHP defaults such as `json`). In the CyberPanel PHP/extensions UI (or OS package manager), install missing `pdo_pgsql`/`redis` extensions for the exact PHP build used by the site. Verify using the matching CLI binary, for example `/usr/local/lsws/lsphp83/bin/php -m` and `... -v`; do not assume the OS `php` is the vhost PHP.
4. Install Composer 2 and Git. Node 20.19+ or 22.12+ is needed **only to build frontend assets**; it does not need to run in production. `composer` may already be present on CyberPanel; if not, install it for the deploy user/system.
5. For support attachments, configure the site's PHP/FPM settings (CyberPanel PHP settings or vhost PHP config): `upload_max_filesize=2M`, `post_max_size=16M`, `max_file_uploads=3` (plus reasonable `memory_limit`, e.g. 256M). WHMCS also enforces its own attachment policy.
6. PostgreSQL is confirmed installed; verify its endpoint and credentials. Redis is required for queue/cache/sessions and is already active locally on this VPS.

### Read-only CyberPanel host discovery (run as root)

Use this read-only check when the VPS environment changes. Do not send passwords, `.env` contents or API secrets in the output.

```sh
find /home -maxdepth 5 -type d \( -name public_html -o -name my.oathost.com \) -exec stat -c '%U:%G %n' {} \;

for php in /usr/local/lsws/lsphp*/bin/php /usr/bin/php; do
    [ -x "$php" ] || continue
    "$php" -r 'echo PHP_BINARY, " => PHP ", PHP_VERSION, PHP_EOL;'
    "$php" -m | grep -E '^(pdo_pgsql|redis)$' || true
done

for service in lsws postgresql redis redis-server; do
    printf '%-14s' "$service"
    systemctl is-active "$service" 2>/dev/null || true
done

sudo -u postgres pg_isready 2>/dev/null || true
redis-cli -h 127.0.0.1 ping 2>&1 || true
```

`PONG` means local Redis accepts unauthenticated ping; `NOAUTH` means Redis is running but requires credentials. `pg_isready` reports local PostgreSQL readiness. A service may be remote instead; confirm its private host/port with the VPS administrator, and never expose either service publicly.

### PostgreSQL and Redis

Create a dedicated database and least-privilege user for the portal (replace passwords):

```sh
sudo -u postgres psql
CREATE ROLE oathost_portal LOGIN PASSWORD 'use-a-long-random-password';
CREATE DATABASE oathost_portal OWNER oathost_portal;
\q
```

Do not use the `_test` database in production. Keep PostgreSQL listening only on localhost/private interface or require TLS.

Redis:

- The preflight returned `PONG` on loopback without a password. Keep Redis bound to localhost/private network; if it remains unauthenticated, keep `REDIS_PASSWORD=null`. If you enable `requirepass`, set the matching secret in `.env`.
- Use separate logical DBs for queue/cache/session, e.g. queue DB 0, cache DB 1, session DB 2, and a unique `REDIS_PREFIX` per environment (for example `oathost_prod_`). `CACHE_PREFIX` must also be unique.
- Configure `maxmemory-policy noeviction` (at least for the queue DB) so queued jobs are not evicted, enable Redis persistence (AOF/RDB as appropriate) and monitor disk/memory. Keep `REDIS_QUEUE_RETRY_AFTER=240` above the worker timeout.
- Verify `redis-cli -h 127.0.0.1 ping` returns `PONG`.

### Prepare and upload the deployment ZIP

Run these commands on the development machine from the Oathost portal checkout:

```sh
python3 exportProject.py --dry-run
python3 exportProject.py --yes
```

The verified archive is written outside the checkout to `../Deploy/oathost-deploy/oathost-portal-prod.zip`. The exporter also copies `deployProject.py` next to the ZIP. Upload both files into `/home/my.oathost.com/deploy/`. The archive packages the current working tree, `.env.example`, Composer/npm lockfiles and the already-built `public/build` assets. It excludes `.env` files, `vendor/`, `node_modules/`, local Laravel caches/logs/uploads, tests and both operational scripts. The export manifest records whether the source checkout has uncommitted changes. Composer dependencies are installed on the VPS; Node is not needed there because the built assets are included.

Run the deployer's read-only preflight and then the confirmed deployment as root from its VPS directory:

```sh
cd /home/my.oathost.com/deploy
python3 deployProject.py --dry-run
python3 deployProject.py
```

The real run asks you to type `DEPLOY`. It refuses to modify the app unless it can create and verify a protected `pg_dump` backup first (the PostgreSQL client tools must be present). It copies `.env` to a mode-`600` backup but never replaces the live `.env`; `storage/`, uploads, and `public/storage` are not synchronized or removed. It stores a code backup, updates files from the new package, and removes stale files only when their hashes still match the prior export manifest. It installs Composer dependencies in staging as `myoat9367`, runs forward migrations, and signals the queue worker. It does not restart OpenLiteSpeed or alter the vhost, so other hosted websites are not restarted. If a failure happens after migrations start, it leaves the portal in maintenance mode and keeps the backups; it never runs a destructive migration rollback.

Upload the archive using CyberPanel's file manager or SCP, substituting the actual SSH account, host and upload directory:

```sh
scp ../Deploy/oathost-deploy/oathost-portal-prod.zip <SSH_USER>@<VPS_HOST>:<UPLOAD_DIR>/
```

Keep the ZIP outside the website document root. Extract it into the new, empty `/home/my.oathost.com/portal-app` as the site user; do not extract the application into `public_html`.

## 3. Place the application outside the web root

The confirmed site user/app path are `myoat9367` and `/home/my.oathost.com/portal-app`. As root, copy the uploaded ZIP to a temporary path readable by the site user, then extract as the site user. Replace `<ZIP_SOURCE>` with the path where you uploaded the archive:

```sh
SITE_USER=myoat9367
APP_ROOT=/home/my.oathost.com/portal-app
ZIP_SOURCE="/replace/with/actual/upload/path/oathost-portal-prod.zip"

install -d -o "$SITE_USER" -g "$SITE_USER" -m 0750 "$APP_ROOT"
install -o "$SITE_USER" -g "$SITE_USER" -m 0600 "$ZIP_SOURCE" /tmp/oathost-portal-prod.zip
runuser -u "$SITE_USER" -- unzip -t /tmp/oathost-portal-prod.zip
runuser -u "$SITE_USER" -- unzip -q /tmp/oathost-portal-prod.zip -d "$APP_ROOT"
```

Use a new empty app directory for the first upload. The ZIP does not contain `.env`, `vendor/` or `node_modules/`. Run Composer/Artisan as `myoat9367`, never as root. The operator confirms PostgreSQL is installed; the supplied status check did not show an active default PostgreSQL unit. Do not install a duplicate server. Verify the existing database service/endpoint is reachable before running migrations.

Use root only for ZIP copying and directory ownership changes, then run Composer/Artisan as `myoat9367`. Never run the web app or its worker as root.

The repository root/`.env` must not be inside any web-accessible document root. The configured web root is `/home/my.oathost.com/portal-app/public`.

## 4. Configure production environment

Create `.env` from `.env.example` (never commit it; `chmod 600` or `640` as appropriate):

```sh
cd /home/my.oathost.com/portal-app
cp .env.example .env
chmod 640 .env
nano .env   # edit as the site user (or use a root/site-user editor)
```

Set at least:

```dotenv
APP_NAME="Oathost Portal"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://my.oathost.com
# Explicit; production also forces CSP/secure settings in AppServiceProvider
CONTENT_SECURITY_POLICY_ENABLED=true
APP_TIMEZONE=UTC
APP_LOCALE=en

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1   # change if the existing PostgreSQL listener uses another private host
DB_PORT=5432
DB_DATABASE=oathost_portal
DB_USERNAME=oathost_portal
DB_PASSWORD=<long-random-password>
DB_SSLMODE=prefer   # use verify-full if PostgreSQL is remote/requires TLS

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=null  # current local Redis returned PONG without authentication
REDIS_DB=0
REDIS_CACHE_DB=1
REDIS_SESSION_DB=2
REDIS_PREFIX=oathost_prod_
QUEUE_CONNECTION=redis
REDIS_QUEUE_RETRY_AFTER=240
CACHE_STORE=redis
CACHE_PREFIX=oathost_prod_cache_
SESSION_DRIVER=redis
SESSION_ENCRYPT=true
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

LOG_CHANNEL=stack
LOG_STACK=json
LOG_LEVEL=info

# Leave blank unless a trusted reverse proxy is actually in front of OLS
TRUSTED_PROXIES=

# Mail (configure before enabling email notifications)
MAIL_MAILER=smtp
MAIL_HOST=<smtp-host>
MAIL_PORT=587
MAIL_USERNAME=<smtp-user>
MAIL_PASSWORD=<smtp-password>
MAIL_SCHEME=null
MAIL_FROM_ADDRESS="no-reply@my.oathost.com"
MAIL_FROM_NAME="${APP_NAME}"
PORTAL_EMAIL_NOTIFICATIONS=false

GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=

WHMCS_URL=
WHMCS_API_IDENTIFIER=
WHMCS_API_SECRET=
WHMCS_API_ACCESS_KEY=
WHMCS_HOOK_SECRET=
WHMCS_CONNECT_TIMEOUT=5
WHMCS_TIMEOUT=15
WHMCS_STORE_CACHE_SECONDS=300
WHMCS_SYNC_ENABLED=false
WHMCS_SYNC_RECONCILE_INTERVAL_HOURS=24
WHMCS_SYNC_RECONCILE_BATCH_SIZE=100
WHMCS_HOOK_TIME_TOLERANCE_SECONDS=300
WHMCS_PENDING_EVENT_RETRY_MINUTES=10
WHMCS_HOOK_EVENT_RETENTION_DAYS=90
WHMCS_SUPPORT_DEPARTMENT_IDS=

PAYMENT_ADAPTER_URL=
PAYMENT_ADAPTER_SECRET=
PAYMENT_ADAPTER_ALLOW_HTTP=false
PAYMENT_ADAPTER_CONNECT_TIMEOUT=5
PAYMENT_ADAPTER_TIMEOUT=15
PAYMENT_RETURN_PATH=/payments/return
PAYMENT_CANCEL_PATH=/payments/cancel
DNS_PROVIDER=
```

Notes:

- Generate `APP_KEY` **once**, on first deployment only, with `/usr/local/lsws/lsphp83/bin/php artisan key:generate --force`. Back up the key securely/offline; changing it invalidates sessions and makes encrypted data (including 2FA secrets) unreadable.
- Use the exact WHMCS REST/legacy API credential setup described in `docs/INTEGRATIONS.md`; create a least-privilege WHMCS API role and test it before enabling sync. `WHMCS_URL` must be a clean scheme/host(/path) URL without query/fragment/userinfo.
- Leave `WHMCS_SYNC_ENABLED=false` and `PORTAL_EMAIL_NOTIFICATIONS=false` until queue/scheduler, API credentials and mail are tested. Leave `DNS_PROVIDER` blank until a real adapter exists.
- For the first deployment, keep Google OAuth fields, WHMCS API/hook credentials, `PAYMENT_ADAPTER_URL` and `PAYMENT_ADAPTER_SECRET` blank. Keep `WHMCS_SYNC_ENABLED=false` until credentials and worker/scheduler are verified.
- Replace the SMTP placeholders with tested mail credentials before accepting registrations or relying on email verification/password resets.
- Google OAuth authorized redirect URI must exactly match `https://my.oathost.com/auth/google/callback`.
- If TLS terminates at a reverse proxy/CDN, configure `TRUSTED_PROXIES` to those exact IP/CIDR ranges and ensure the proxy forwards `X-Forwarded-Proto https`; otherwise leave blank for direct OpenLiteSpeed.
- For a staging environment (`APP_ENV=staging`), use distinct DB/Redis/prefix/APP_KEY/domain settings. Staging does not automatically receive every production-only safeguard, so set CSP secure settings explicitly and do not point staging at production WHMCS credentials.

## 5. Install, verify assets and migrate

Run as `myoat9367` in `/home/my.oathost.com/portal-app`. The ZIP already contains `public/build`, so Node is not required on the VPS:

```sh
cd /home/my.oathost.com/portal-app
export PATH="/usr/local/lsws/lsphp83/bin:$PATH"
composer install --no-dev --optimize-autoloader --no-interaction
composer audit

test -f public/build/manifest.json

# First deployment only; preserve an existing APP_KEY:
if ! grep -q '^APP_KEY=.' .env; then
    /usr/local/lsws/lsphp83/bin/php artisan key:generate --force
fi

# Verify PostgreSQL is reachable before migrating. Use the actual host/port
# configured in .env; never run destructive reset/fresh commands in production.
/usr/local/lsws/lsphp83/bin/php artisan migrate:status
/usr/local/lsws/lsphp83/bin/php artisan migrate --force
/usr/local/lsws/lsphp83/bin/php artisan optimize
```

Use `/usr/local/lsws/lsphp83/bin/php` for every Artisan command and ensure CyberPanel's website PHP handler is also set to 8.3. If `.env` already contains an `APP_KEY`, do not regenerate it. The ZIP is built from the current source checkout; to refresh frontend assets before a later export, run `npm ci --ignore-scripts && npm run build` on the development machine, then re-export.

Permissions: the site/PHP user and queue/cron user need write access to `storage/` and `bootstrap/cache/`; all other app files can be read-only to the web user. Ensure ownership is `myoat9367:myoat9367` and avoid world-writable `777`:

```sh
find storage bootstrap/cache -type d -exec chmod 775 {} \;
find storage bootstrap/cache -type f -exec chmod 664 {} \;
```

Typical files use 644 and directories 755, adjusted for the actual web/PHP user. Protect `.env` (`600`/`640`) and `storage/logs`.

## 6. Point OpenLiteSpeed at `public/` and enable Laravel rewrites

Target document root: `/home/my.oathost.com/portal-app/public` (never the repository root).

- In CyberPanel → Websites → List Websites → Manage → vHost Conf, change the standalone vhost's `docRoot` to `/home/my.oathost.com/portal-app/public`, then restart LiteSpeed (`systemctl restart lsws` or CyberPanel restart).
- Leave `/home/my.oathost.com/public_html` intact; do not replace or delete it.

Laravel routing on OpenLiteSpeed:

- Ensure rewrite is enabled for the vhost and that the rules point to `index.php`; the repository's `public/.htaccess` contains the Laravel front-controller rules (static files served directly; everything else to `index.php`; Authorization/XSRF headers forwarded). On OpenLiteSpeed, `.htaccess` may be ignored unless vhost auto-loading is enabled. Either enable `rewrite { enable 1; autoLoadHtaccess 1 }` (in addition to allowing overrides as required) or paste the Laravel rules into the standalone vHost Rewrite Rules box.
- Minimal front-controller rule used with a public docroot:

  ```
  RewriteEngine On
  RewriteCond %{REQUEST_FILENAME} !-d
  RewriteCond %{REQUEST_FILENAME} !-f
  RewriteRule ^ index.php [L]
  ```

  Keep the Authorization/XSRF header rules from `public/.htaccess` if needed by Livewire/API calls. Restart LiteSpeed after saving vhost/rewrite changes. Enable symlinks only if needed by your docroot/storage setup.
- HTTPS redirect: enforce HTTP→HTTPS at the vhost/SSL rewrite or CyberPanel SSL settings. Do not rely solely on Laravel `forceScheme`; TLS must terminate correctly at OLS. Verify HTTPS works and the certificate chain is valid.

If a proxy/CDN is used, ensure it forwards Host and `X-Forwarded-Proto` and set `TRUSTED_PROXIES`; configure TLS/SSL at the proxy and CyberPanel origin appropriately.

## 7. Verify existing SSL

SSL has already been issued for `my.oathost.com`. Confirm it is valid, auto-renewal is enabled, and the certificate remains attached to the standalone vhost after changing `docRoot`:

```sh
curl -Iv https://my.oathost.com/ 2>&1 | head -40
```

No HTTP content should be served without redirect; no certificate errors. Because production forces secure cookies and HTTPS URLs, SSL must be working before testing logins (otherwise cookies won't be sent over HTTP).

## 8. Queue worker and scheduler

### Queue worker

Run a persistent worker as `myoat9367` using systemd (recommended) or Supervisor. Create `/etc/systemd/system/oathost-portal-queue.service`:

```ini
[Unit]
Description=Oathost portal queue worker
After=network.target redis-server.service

[Service]
User=myoat9367
Group=myoat9367
WorkingDirectory=/home/my.oathost.com/portal-app
ExecStart=/usr/local/lsws/lsphp83/bin/php artisan queue:work redis --sleep=3 --tries=5 --timeout=180
Restart=always
RestartSec=5
StopSignal=SIGTERM
KillSignal=SIGTERM
TimeoutStopSec=200

[Install]
WantedBy=multi-user.target
```

```sh
sudo systemctl daemon-reload
sudo systemctl enable --now oathost-portal-queue
sudo systemctl status oathost-portal-queue
```

Keep `--timeout` (180) below `REDIS_QUEUE_RETRY_AFTER` (240). After every deployment run `/usr/local/lsws/lsphp83/bin/php artisan queue:restart` as `myoat9367` and confirm the worker restarts cleanly. Without a worker, customer provisioning, dashboard refresh, WHMCS events and reconciliation will sit queued.

### Scheduler

Add a cron entry for `myoat9367` (not root) that runs every minute:

```cron
* * * * * cd /home/my.oathost.com/portal-app && /usr/local/lsws/lsphp83/bin/php artisan schedule:run >> /dev/null 2>&1
```

Verify `/usr/local/lsws/lsphp83/bin/php artisan schedule:list` shows the queue pruning and WHMCS schedules. Scheduler tasks use cache locks/`onOneServer`; run one scheduler for this environment and ensure Redis locks work. Pending WHMCS event redispatch runs when `WHMCS_HOOK_SECRET` is set; reconciliation runs only when `WHMCS_SYNC_ENABLED=true`.

## 9. Configure WHMCS, Google and mail

For the detailed WHMCS API-role action matrix, first customer import, product/TLD configuration, and Google OAuth walkthrough, see [First deployment: WHMCS, customers, products and Google sign-in](16-first-deployment-whmcs-google-oauth.md).

For detailed payment-adapter/gateway setup and the `PAYMENT_ADAPTER_*`/`WHMCS_*` values, see [Payment gateway setup: WHMCS and the portal](17-payment-gateway-whmcs-portal-setup.md).

1. **WHMCS API:** set base URL and least-privilege API credentials in `.env`, then run `/usr/local/lsws/lsphp83/bin/php artisan config:cache`/`optimize`. Test with staging/fake first where possible; do not issue live API calls until credentials are verified. Optionally set `WHMCS_SUPPORT_DEPARTMENT_IDS` to restrict ticket creation to customer-facing department IDs; when blank, all WHMCS departments are available. Keep `WHMCS_SYNC_ENABLED=false` initially.
   - The optional existing-customer portal import requires the WHMCS API role's `GetClients` action and working SMTP. After the customer list is verified, run `/usr/local/lsws/lsphp83/bin/php artisan portal:users:import-whmcs --dry-run`, review the counts, then intentionally send with `/usr/local/lsws/lsphp83/bin/php artisan portal:users:import-whmcs --send-invitations --yes`. It imports active clients only, skips invalid/duplicate email addresses, and does not create WHMCS clients. `WHMCS_SYNC_ENABLED` can remain false.
2. **WHMCS hook:** copy `integrations/whmcs/oathost-portal-hook.php` to WHMCS `/includes/hooks/oathost_portal.php`. In WHMCS `configuration.php`, define `OATHOST_PORTAL_HOOK_URL` = `https://my.oathost.com/hooks/whmcs` and `OATHOST_PORTAL_HOOK_SECRET` equal to portal `WHMCS_HOOK_SECRET`. HTTPS is required; do not enable `OATHOST_PORTAL_HOOK_ALLOW_HTTP` in production. Test a non-destructive WHMCS event and check portal `whmcs_events`/logs; confirm the queue worker processes it. Rotate the secret on both sides together if needed.
3. **Google OAuth:** add `https://my.oathost.com/auth/google/callback` to the Google OAuth client's authorized redirect URIs and put client ID/secret in `.env`. Google sign-in is disabled when credentials are blank.
4. **Mail:** configure SMTP, send a test (for example password reset) and confirm deliverability/SPF/DKIM/DMARC for the sending domain. Only then set `PORTAL_EMAIL_NOTIFICATIONS=true` if email notifications are desired. Portal in-app notifications work without mail.
5. **Enable sync:** only after explicit approval and verification of workers, scheduler, Redis and WHMCS API, set `WHMCS_SYNC_ENABLED=true`, run `/usr/local/lsws/lsphp83/bin/php artisan config:cache` and monitor the first batches. Leave it false for the first deployment.
6. **WHMCS payment adapter (optional until payment handoff is enabled):** copy `integrations/whmcs/oathost_payment_adapter/` to WHMCS `/modules/addons/oathost_payment_adapter/` and activate it in WHMCS administration. In WHMCS `configuration.php`, set `OATHOST_PAYMENT_ADAPTER_SECRET` to the same value as portal `PAYMENT_ADAPTER_SECRET`, set `OATHOST_PAYMENT_CALLBACK_BASE_URL` to the public HTTPS WHMCS base and keep `OATHOST_PAYMENT_ALLOW_HTTP` false. Keep `PAYMENT_ADAPTER_ALLOW_HTTP=false` in production. Restrict `api.php` to the portal server IP where possible. The bundled `banktransfer` adapter works with an active WHMCS Bank Transfer module and optional `instructions`; the Paystack adapter uses hosted checkout and the existing WHMCS Paystack credentials. Provider callbacks go directly to WHMCS. Complete provider tests, sandbox checkout and public HTTPS callback verification before enabling Paystack for customers or changing a live webhook target. See `integrations/whmcs/oathost_payment_adapter/README.md`.
7. **DNS provider:** leave `DNS_PROVIDER` unset until a concrete `DnsProvider` adapter is implemented and tested; DNS management UI remains unavailable until configured.

## 10. Post-deploy verification

Run these from the VPS/client, substituting the real hostname:

```sh
curl -fsS -o /dev/null -w '%{http_code}\n' https://my.oathost.com/up          # expect 200
curl -fsS -o /dev/null -w '%{http_code}\n' https://my.oathost.com/login       # expect 200
curl -s -o /dev/null -w '%{http_code}\n' https://my.oathost.com/does-not-exist # expect 404 (Laravel, not OLS)
curl -s -o /dev/null -w '%{http_code}\n' https://my.oathost.com/.env           # expect 403/404, never 200
curl -sI https://my.oathost.com/login | grep -Ei 'strict-transport|content-security|x-frame|x-content-type'
```

Verify `/up` returns 503 with a clear (server-side) log reason if PostgreSQL/Redis is down. Check static/font assets load (Vite manifest built), theme toggle works in a private window, Livewire form interactions work with CSP, and registration/login/password-reset flows behave after SMTP is configured. Google/WHMCS/payment features remain disabled until their credentials are added. Confirm the queue worker is consuming jobs and the scheduler ran (`/usr/local/lsws/lsphp83/bin/php artisan schedule:list`; logs/`failed_jobs`). Check `storage/logs` and CyberPanel site error logs for 500s, CSP violations and permission errors.

## 11. Backups, upgrades and rollback

- Schedule encrypted PostgreSQL backups (`pg_dump`/PITR depending on scale) off-host and rehearse restore. Back up `.env` and `APP_KEY` offline/encrypted; losing the key breaks encrypted columns and 2FA secrets. Back up CyberPanel vhost/DNS/SSL configuration. WHMCS owns and backs up commercial data separately. Redis holds sessions/cache and queue jobs; persistence helps queued work survive restarts.
- Deployment/upgrade sequence (brief maintenance if needed):
  1. Back up DB and record current release.
  2. Export a fresh ZIP on the development machine with `python3 exportProject.py --yes` and upload it.
  3. Extract the ZIP as `myoat9367` into the app/release directory; built Vite assets are already included.
  4. Run `PATH=/usr/local/lsws/lsphp83/bin:$PATH composer install --no-dev --optimize-autoloader --no-interaction`, then `/usr/local/lsws/lsphp83/bin/php artisan migrate --force` and `/usr/local/lsws/lsphp83/bin/php artisan optimize`.
  5. Run `/usr/local/lsws/lsphp83/bin/php artisan queue:restart`; restart OLS/PHP if config changed.
  6. Re-run smoke checks; keep previous release for rollback.
- Rollback code via switching release/symlink or redeploying the previous commit. Do not blindly run destructive migration rollbacks in production; prefer forward fixes and restore from backup only for confirmed data loss. Never use `migrate:fresh`/`db:wipe` in production (blocked by `DB::prohibitDestructiveCommands`).
- Maintenance mode: `/usr/local/lsws/lsphp83/bin/php artisan down --retry=60`, then `/usr/local/lsws/lsphp83/bin/php artisan up` as `myoat9367` (monitoring `/up` remains reachable). For zero-downtime preference, use atomic releases and keep workers restarted appropriately.

## 12. CyberPanel/OpenLiteSpeed troubleshooting

| Symptom | Likely cause and fix |
|---|---|
| `/` shows CyberPanel default page or old site | Set the standalone vhost docRoot to `/home/my.oathost.com/portal-app/public` and restart LiteSpeed. Do not delete the existing `public_html` contents. |
| `/up` works but `/login` or `/dashboard` gives OLS 404 | Rewrite not enabled/loaded (OpenLiteSpeed ignored `.htaccess`). Add Laravel rules in the standalone vhost, enable rewrite/auto-load, restart OLS. |
| 500 or blank page | Check `storage/logs/laravel.log` and CyberPanel error log. Usually storage/bootstrap cache permissions, missing `APP_KEY`, missing PHP extension (`pdo_pgsql`, `redis`), or compiled config stale—fix ownership/env and run `/usr/local/lsws/lsphp83/bin/php artisan optimize:clear`/`optimize` as `myoat9367`. |
| Vite manifest not found / missing CSS/JS | Rebuild `public/build` on the development machine with `npm ci --ignore-scripts && npm run build`, export a fresh ZIP, and re-upload it. Confirm `/home/my.oathost.com/portal-app/public/build/manifest.json` exists. |
| 419 on POST/login | Secure cookies over HTTP, wrong/missing `APP_URL`, wrong session domain, Redis/session issue, or missing trusted proxy configuration behind TLS termination. Use HTTPS, `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN=null`, correct `TRUSTED_PROXIES`. |
| `/up` 503 | PostgreSQL or Redis failure/config; verify credentials, service status, firewall binding and TLS. `/up` intentionally works without session/Redis while reporting dependency failure. |
| Setup/dashboard stuck on loading; WHMCS events pending | Queue worker not running/crashed, Redis unreachable or `REDIS_QUEUE_RETRY_AFTER <= timeout`; check `systemctl status oathost-portal-queue`, `failed_jobs`, `whmcs_events`, logs; restart queue after deploys. |
| Scheduler jobs never run | Missing/wrong cron user, wrong PHP path, permissions or scheduler not running; test `/usr/local/lsws/lsphp83/bin/php artisan schedule:list` and manual `/usr/local/lsws/lsphp83/bin/php artisan schedule:run` as `myoat9367`. |
| WHMCS hook 401/503 | Secret mismatch, timestamp skew beyond tolerance, wrong URL/HTTPS, body too large or event/resource not allowlisted. Check portal logs/`whmcs_events` and WHMCS activity log (no secrets in logs). |
| WHMCS works but provisioning fails | Verify least-privilege API permissions/legacy API access, timeouts and queue; inspect failed job/error class safely; do not create duplicate customers. |
| Login/Google OAuth fails | Redirect URI must exactly match `https://my.oathost.com/auth/google/callback`; check credentials, HTTPS, session/Redis, and logs. Google errors avoid revealing account details in UI. |
| Support/attachment upload fails | Increase PHP `upload_max_filesize`/`post_max_size`/`max_file_uploads` for the site PHP under OLS, restart PHP; also check WHMCS limits and CSRF/session. |
| CSP errors/blank interactive UI | Confirm build manifest, nonce present on inline bootstrap scripts, no new external/remote assets or inline handlers; check browser console for blocked sources. |
| SSL renewal/issuance fails | DNS for `my.oathost.com` must resolve to the VPS. Confirm the existing certificate is still attached to the standalone vhost after changing docRoot. Check firewall 80/443 and OLS logs. |

## 13. Security hardening checklist

- Restrict SSH (keys, no root password login recommended) and CyberPanel admin port (`8090`) to trusted IPs/VPN; keep CyberPanel/LiteSpeed/PHP/PostgreSQL/Redis patched.
- Run web/PHP, queue and scheduler as the website/site user; never run workers as root. No `777` permissions.
- Keep `.env` outside docroot with restrictive permissions; never expose `storage`, logs, `.git`, composer files or backups over HTTP.
- Use strong unique DB/Redis/APP_KEY/WHMCS hook secrets; rotate any exposed secret immediately. Separate staging/production credentials and Redis prefixes.
- Keep `APP_DEBUG=false`, `LOG_LEVEL=info`, CSP enabled and HTTPS/HSTS working. Review logs for failed logins/queue/webhooks without logging PII or payloads.
- Monitor disk space (logs/Redis/PostgreSQL), backups/restore tests, `/up`, queue failed jobs, `whmcs_events`/`whmcs_sync_states` and certificate expiry. Apply `composer audit`/security updates on a tested schedule.
