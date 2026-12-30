# Development and deployment

## Local setup and commands

See `README.md`. PostgreSQL and Redis must be running before migrations or tests. `composer dev` runs the server, a queue listener and Vite.

## Tests

`composer test`. Tests use real PostgreSQL and Redis (databases 13 to 15, prefix `oathost_test_`). Cache, session and queue use in-memory/sync drivers.

## Queues

```sh
php artisan queue:work redis --tries=5 --timeout=180
php artisan queue:failed
php artisan queue:retry all   # or a specific ID
php artisan queue:restart     # after every deployment
```

Keep worker timeouts below `REDIS_QUEUE_RETRY_AFTER` (default 240 seconds). WHMCS reconciliation jobs make several bounded API reads; jobs use unique keys, retries and backoff. Jobs dispatched inside a database transaction are queued after commit. Monitor `failed_jobs`, `whmcs_events.status`, and `whmcs_sync_states` for recovery work.

## Troubleshooting

| Symptom | Fix |
|---|---|
| `could not find driver` | Install/enable `pdo_pgsql` |
| `Class "Redis" not found` | Install/enable the `redis` PHP extension |
| `Vite manifest not found` | `npm run build` |
| Config changes ignored, or tests refuse to run | `php artisan optimize:clear` |
| Login/Livewire 419 over local HTTP | `SESSION_SECURE_COOKIE=false` |
| `/up` returns 503 | Check `storage/logs` for the cause |
| WHMCS hook returns 503 | Check that `WHMCS_HOOK_SECRET` matches the WHMCS `OATHOST_PORTAL_HOOK_SECRET`, that queue/Redis is healthy, and that the event appears in `whmcs_events` |
| WHMCS ticket creation has missing/wrong departments | Leave `WHMCS_SUPPORT_DEPARTMENT_IDS` blank to use all WHMCS departments, or set customer-facing department IDs |

## Deployment (not yet performed)

For a step-by-step CyberPanel VPS runbook targeting `my.oathost.com`, see `docs/15-deploy-cyberpanel-vps.md`. The baseline requirements below remain valid.

**Server:** Linux, PHP 8.3+ (FPM/OpenLiteSpeed PHP), Composer 2, PostgreSQL, Redis, Node (build time only), Nginx, Apache or OpenLiteSpeed.

**PHP extensions:** ctype, curl, dom, fileinfo, filter, hash, intl, mbstring, openssl, pcntl (CLI), pdo, pdo_pgsql, redis, session, tokenizer, xml, zip.

For ticket file submissions, set PHP upload limits to support the portal's three 2 MB files plus API encoding overhead (for example `upload_max_filesize=2M`, `post_max_size=16M`, and `max_file_uploads=3`). WHMCS also applies its own allowed attachment type/size policy.

**Web root:** the `public/` directory only.

**Nginx example:** point the document root at the application `public/` directory, serve PHP through PHP-FPM, deny dotfiles, and redirect HTTP to HTTPS. Do not expose the repository root or `.env`.

```nginx
server {
    listen 443 ssl http2;
    server_name my.oathost.com;
    root /var/www/oathost-portal/public;
    index index.php;
    client_max_body_size 20m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

**Permissions:** the web and worker user needs write access to `storage/` and `bootstrap/cache/`; nothing else. Restrict `.env` (for example `chmod 640`).

**Environment:** `APP_ENV=production` or `staging`, `APP_DEBUG=false`, real `APP_URL`, `SESSION_SECURE_COOKIE=true`, `LOG_STACK=json`, `LOG_LEVEL=info`, distinct `REDIS_PREFIX`, `CACHE_PREFIX`, database and `APP_KEY` per environment. Staging does not get the production-only safeguards in `AppServiceProvider`. Back up `APP_KEY` securely.

Set `CONTENT_SECURITY_POLICY_ENABLED=true` in production (and staging after checking its external hosts). The policy uses a per-response nonce for Vite/Livewire inline bootstrap scripts; Alpine requires `unsafe-eval`, while inline scripts without the nonce remain blocked. Set `TRUSTED_PROXIES` only to known proxy IPs/CIDRs. Keep the application session cookie host-only and use HTTPS end-to-end.

Configure WHMCS only after creating a least-privilege API role and verifying its actions. Configure the API URL/identifier/secret and `WHMCS_HOOK_SECRET`; `WHMCS_SUPPORT_DEPARTMENT_IDS` is optional unless departments need restricting. Install `integrations/whmcs/oathost-portal-hook.php` in WHMCS only after defining matching `OATHOST_PORTAL_HOOK_URL` and `OATHOST_PORTAL_HOOK_SECRET` constants. Hook URLs must use HTTPS; local HTTP development may opt in with `OATHOST_PORTAL_HOOK_ALLOW_HTTP` set to `true` in WHMCS `configuration.php` only. Enable `WHMCS_SYNC_ENABLED=true` only after Redis workers and the Laravel scheduler are running. Configure `DNS_PROVIDER` only after selecting and validating a real adapter. Set `PORTAL_EMAIL_NOTIFICATIONS=true` only with a tested production mailer.

**Release steps:**

```sh
composer install --no-dev --optimize-autoloader
npm ci --ignore-scripts && npm run build
composer audit
php artisan migrate --force
php artisan optimize
php artisan queue:restart
```

Generate `APP_KEY` once, on first deployment only.

**Queue worker:** keep `queue:work` alive with systemd or Supervisor.

**Scheduler:** cron, `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`

**Redis:** require a password if not bound to localhost, enable persistence so queued jobs survive restarts, and use a `noeviction` memory policy. Queue `retry_after` must exceed worker `--timeout`; cache/session databases may be ephemeral but must not share the queue database.

**Backups and recovery:** take encrypted PostgreSQL backups (or PITR snapshots) on a defined schedule, retain them off-host, and rehearse a restore before production. WHMCS remains authoritative for commercial data. Redis holds queue jobs and ephemeral cache/session state; enable persistence for the queue. Monitor `/up`, queue worker health, failed jobs, structured Laravel logs, and non-processed WHMCS event/sync rows. No production deployment or server changes have been performed by this project work.
