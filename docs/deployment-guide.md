# MPP USIM Portal: deployment guide

This guide is for deploying the portal to a test (UAT) or production server.

- **Where the steps were checked:** every command and setting was checked on a disposable local staging server on 17 Nov 2026. See section 12; the results are in [release-readiness-2026-11-17.md](release-readiness-2026-11-17.md).
- **Who does what:** the people who run the server choose the hosting, domain, certificate and mail service. This guide does not.

> **Do not publish** the portal, or change a live service, without the project owner's explicit go-ahead.

## 1. Server

| Item | Requirement |
|---|---|
| PHP | 8.4.27 or newer in the 8.4 line, or 8.3.36+ / 8.5.12+. These include the critical fixes of 21 Oct 2026 (CVE-2026-109618/-109619). Avoid 8.2: support ends on 31 Dec 2026 |
| PHP extensions | `curl, fileinfo, mbstring, openssl, pdo_mysql, sodium, zip`, plus OPcache |
| Database | MariaDB 11.4 LTS (tested: 11.4.13; community support to May 2029). MySQL is not tested |
| Web server | Apache 2.4.71 or newer (or nginx) with HTTPS. PHP-FPM is recommended on Linux |
| Mail | An SMTP account that the MPP/USIM provides, and its sending address |
| Disk | Plenty above the 5 GB free-space floor. Each account may store up to 200 MB of files, so with a small disk (for example a 20 GB VM), lower `PORTAL_UPLOAD_QUOTA_KB` |

## 2. PHP settings (`php.ini`)

```ini
expose_php = Off
display_errors = Off
log_errors = On
memory_limit = 256M
upload_max_filesize = 10M     ; largest single file: a 10 MB proposal
post_max_size = 20M          ; largest request: E-Aduan, 3 x 5 MB
max_file_uploads = 5
session.upload_progress.enabled = 0   ; PHP advisory 21-23 Oct 2026
opcache.enable = 1
```

Restart PHP-FPM, or Apache when using mod_php, after changing `php.ini`.

## 3. Code and dependencies

```bash
cd /var/www
git clone --branch <release-tag> <repository> mpp
cd mpp/mpp-usim-portal
composer install --no-dev --optimize-autoloader
```

- **Web root:** the web server's document root is `mpp-usim-portal/public`, and only that folder. `.env`, `storage/` (private uploads and logs), `vendor/` and the source code sit one level up, so no URL can reach them.
- **Writable folders:** only `storage/` and `bootstrap/cache/` need to be writable by the web server and worker user.

## 4. Database and accounts

Create the database, then **two accounts**. Never run the portal as `root`.

```sql
CREATE DATABASE mpp_usim_portal CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Migration account: used only while deploying.
CREATE USER 'mpp_migrate'@'127.0.0.1' IDENTIFIED BY '<generated password>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES,
      CREATE TEMPORARY TABLES, LOCK TABLES ON mpp_usim_portal.* TO 'mpp_migrate'@'127.0.0.1';

-- Runtime account: what the website and the queue worker use.
CREATE USER 'mpp_app'@'127.0.0.1' IDENTIFIED BY '<generated password>';
```

Grant the runtime account its table-level rights **after** the first migration (step 6), with [`deploy/runtime-grants.sql`](../mpp-usim-portal/deploy/runtime-grants.sql). Replace `__DB__` and `__HOST__` first.

- **What the runtime account gets:** data access only.
- **History tables:** `audit_logs`, `proposal_reviews` and `attachments` are **SELECT/INSERT only**, so the web application cannot change or delete the history they hold.
- **New tables:** when a later migration adds a table, add its GRANT line to the file and run it again.

## 5. Environment file (`.env`)

Start from `.env.example`. The production values that matter:

| Setting | Value |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://<portal host>`. Exact: the portal accepts only this host (and its subdomains), and e-mail links use it |
| `APP_KEY` | `php artisan key:generate` once. Keep a copy in the MPP's password manager, **not** with the database backups. It protects sessions and cookies only; losing it signs everyone out but loses no data |
| `DB_*` | Host, port, database, and the **runtime** account (`mpp_app`) |
| `SESSION_SECURE_COOKIE` | `true` |
| `LOG_STACK` / `LOG_LEVEL` | `daily` / `warning` |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME` | The SMTP service |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | The sending address the MPP/USIM provides |
| `QUEUE_CONNECTION` | `database` |
| `PORTAL_UPLOAD_QUOTA_KB` / `PORTAL_MIN_FREE_DISK_KB` | `204800` / `5242880` (agreed 17 Nov 2026) |
| `PORTAL_EMAIL_NOTIFICATIONS` | `true` |
| On a staging or UAT copy | Use a mail catcher or `PORTAL_EMAIL_NOTIFICATIONS=false`. The synthetic accounts use real-domain addresses |

Make `.env` readable only by the web server user (`chmod 640`). Never commit it.

## 6. First installation

```bash
# Migrations use the migration account. A process environment variable overrides .env,
# so the runtime .env never holds DDL rights.
DB_USERNAME=mpp_migrate DB_PASSWORD='<migration password>' php artisan migrate --force

# Then, as a database administrator: deploy/runtime-grants.sql (section 4).

php artisan db:seed --force        # creates nothing on purpose: no default accounts
php artisan portal:create-owner    # first System Owner; works once only
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Then **reload PHP** (`systemctl reload php8.4-fpm`, or a graceful Apache restart). OPcache can keep serving the previous cached configuration for a few seconds. On staging, a request made immediately after `config:cache` still used the old value.

Never run `DemoSeeder` or `PerformanceSeeder` in production. Both refuse to.

## 7. Web server (Apache)

Use [`deploy/apache-vhost.example.conf`](../mpp-usim-portal/deploy/apache-vhost.example.conf). It sets:
- HTTP → HTTPS redirect, TLS 1.2/1.3;
- `DocumentRoot …/public` with `AllowOverride All` (for Laravel's `.htaccess`);
- `.ht*` files denied;
- `ServerTokens Prod`, `TraceEnable Off`;
- `UseCanonicalName On`, so redirects use `ServerName` and not the client's Host header. On a non-standard port, put the port in `ServerName`;
- `LimitRequestBody` just above `post_max_size`.

The portal itself sends the security headers: CSP, HSTS on HTTPS, `nosniff`, frame denial and referrer policy.

## 8. Queue worker (e-mail)

Notification e-mails are queued, so a worker must run all the time and be restarted automatically. Linux (systemd), `/etc/systemd/system/mpp-queue.service`:

```ini
[Unit]
Description=MPP USIM Portal queue worker
After=network.target mariadb.service

[Service]
User=www-data
WorkingDirectory=/var/www/mpp/mpp-usim-portal
ExecStart=/usr/bin/php artisan queue:work --tries=3 --sleep=3 --max-time=3600
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

- **Windows:** run the same command as a service with NSSM, or a Task Scheduler task "at startup, restart on failure".
- **After each deploy:** run `php artisan queue:restart`. Workers finish their current job and exit, and systemd starts them with the new code. Checked on staging: the worker exited with code 0.
- **Failures:** a failed send is retried after 60 s and then 300 s. Checked on staging: with the mail server down, the first attempt failed and was logged, and the retry delivered once mail was back. After 3 failures the job moves to `failed_jobs` (section 10).

## 9. Scheduler (temporary-data clean-up)

`portal:prune-temporary` runs daily at 03:00 Kuala Lumpur time. It removes read notifications, expired sessions and orphaned upload files older than 7 days, and never touches business records or audit logs. Run the scheduler every minute:

```cron
* * * * * cd /var/www/mpp/mpp-usim-portal && php artisan schedule:run >> /dev/null 2>&1
```

On Windows, use a Task Scheduler task every minute. Check it with:

```bash
php artisan schedule:list
```

```bash
php artisan portal:prune-temporary --dry-run
```

## 10. Monitoring

| What | How |
|---|---|
| Application errors | `storage/logs/laravel-YYYY-MM-DD.log` (daily). Check for `production.ERROR` |
| Failed e-mails | `php artisan queue:failed`. Retry with `php artisan queue:retry all` once the cause is fixed |
| Queue backlog | `SELECT COUNT(*) FROM jobs;` should be near 0 |
| Disk space | The portal logs `Upload refused: server storage below the configured free-space floor` and refuses new files when free space would fall below 5 GB. Also watch `df -h` and the size of `storage/app/private` |
| Web server | Apache error and access logs |
| Sign-in abuse | `audit_logs` (`login`) and HTTP 429 responses. Sign-in is rate-limited per account and IP; attempts spread across many addresses need monitoring or a WAF |

## 11. Backup and recovery

**What to back up, together and at the same time:**
1. The database:

   ```bash
   mariadb-dump --single-transaction --routines --triggers --hex-blob --default-character-set=utf8mb4 mpp_usim_portal > database.sql
   ```

2. The private uploads:

   ```bash
   tar -cf private-files.tar -C storage/app private
   ```

   Attachment rows point to these files, so a database backup without them cannot serve any document.
3. Checksums:

   ```bash
   sha256sum database.sql private-files.tar > SHA256SUMS.txt
   ```

4. Separately and securely: `.env` (or at least `APP_KEY` and the mail and database credentials).

**Schedule (decided 17 Nov 2026):** weekly, keeping the last 4 weeks, with at least one copy off the server. Up to a week of work can be lost between backups.

**Restore:**
1. Check the checksums:

   ```bash
   sha256sum -c SHA256SUMS.txt
   ```

2. Create an empty database, then import `database.sql` as a database administrator. Apply `deploy/runtime-grants.sql` to it.
3. Extract `private-files.tar` into `storage/app/`.
4. Point `.env` at the restored database, then:

   ```bash
   php artisan config:cache
   ```

   Reload PHP and restart the worker.
5. **Before starting the worker**, look at the `jobs` table. Queued e-mails that existed when the backup was taken will be sent again, and some may have been delivered already. Duplicates are harmless, because the e-mail holds no record content. To avoid them, run `php artisan queue:clear`; that also drops any e-mail not yet sent.
6. Verify:
   - sign in;
   - open a record with an attachment and download it;
   - `php artisan migrate:status` shows nothing pending.

**Checked on staging (17 Nov 2026):**
- A backup of the database and files was restored into a new database.
- All 5 attachment files and the issued letterhead had the same SHA-256 before and after.
- The student's own file downloaded through the portal with the same hash, and other people's files were still refused.
- Moving the development data from MariaDB 10.4.32 to 11.4.13 kept every row count and all 19 CHECK constraints.

## 12. After every deployment: checks

```bash
curl -sI https://<host>/login               # 200, with Content-Security-Policy and Strict-Transport-Security
curl -s -o /dev/null -w '%{http_code}\n' https://<host>/.env              # 404
curl -s -o /dev/null -w '%{http_code}\n' https://<host>/storage/logs/     # 301 to a 404 (follow with -L)
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: other.example' https://<host>/   # 400
php artisan about --only=environment        # production, debug OFF
```

**Fuller checks (Windows PowerShell, any machine that can reach the server):**
- `tests/Security/live-checks.ps1 -BaseUrl https://<host>`;
- on a test server with the performance accounts only, `tests/Security/security-checks.ps1`.

## 13. Updating to a new release

1. Back up (section 11).
2. Switch to the new release and install the dependencies:

   ```bash
   git fetch && git checkout <new tag>
   ```

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

3. Run the migrations with the migration account, as in section 6. Rollbacks refuse to lose data; fix problems with a new forward migration.
4. If a new table was added, run `deploy/runtime-grants.sql` again.
5. Rebuild the caches, reload PHP and restart the workers:

   ```bash
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```

   ```bash
   php artisan queue:restart
   ```

6. Run the checks in section 12.

## 14. Local staging used for verification (17 Nov 2026)

- **Disposable copy:** a clean checkout of the release branch on a Windows 11 laptop, outside the project folder.
- **Software:**
  - PHP 8.4.27 (Apache module);
  - MariaDB 11.4.13 on port 3307, with the runtime and migration accounts above;
  - Apache 2.4.58 from XAMPP with a separate configuration: HTTPS on 8443, HTTP → HTTPS on 8080.
- **Apache version:** the current Apache 2.4.71 build was blocked by Windows Smart App Control on this laptop, and that security setting was not changed.
- **Certificate:** self-signed. The check scripts trusted it with `-CaCert`, not by disabling verification.
- **Browser-pane entrance:** a localhost-only HTTP entrance on port 8081 was used just for browser-pane checks, because the pane does not trust a self-signed certificate. HTTPS itself was checked with curl and Nikto.
- **Mail:** a local SMTP catcher stood in for the real mail service. Delivery to a real mailbox is still to be checked once the SMTP account is available.
