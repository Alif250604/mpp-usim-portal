# MPP USIM Portal

A web portal for the Majlis Perwakilan Pelajar (MPP, Student Representative Council) of Universiti Sains Islam Malaysia. It is a final-year project (FYP) built with Laravel. The corrected proposal (`MPP_USIM_Portal_FYP_Corrected.docx`) is the main reference for scope and behaviour.

**Six modules:**
1. Registration, verification and role management.
2. Event proposals (Kertas Kerja).
3. Letterhead requests.
4. Announcements.
5. Volunteer programs.
6. E-Aduan (complaints and feedback).

In-app notifications, e-mail notifications and an audit log support all modules.

**Roles:**
- **Student:** submits proposals, letterhead requests and E-Aduan reports, and registers for volunteer programs.
- **MPP Administrator:** reviews and processes the students' submissions.
- **System Owner:** verifies accounts and manages access. The Owner has no workflow decisions.

## Requirements

| Component | Tested version (17 Nov 2026) | Notes |
|---|---|---|
| PHP | **8.4.27** (also 8.2.12 in development) | Needs `curl, fileinfo, mbstring, openssl, pdo_mysql, sodium, zip`. Use a release with the 21 Oct 2026 security fixes (8.2.35+, 8.3.36+, 8.4.27+, 8.5.12+). PHP 8.2 support ends on 31 Dec 2026 |
| Database | **MariaDB 11.4.13** (LTS); MariaDB 10.4.32 in development | MySQL is **not tested**. The app checks the engine, version and CHECK-constraint support before it migrates |
| Web server | Apache 2.4 with `mod_rewrite`, `mod_ssl` and `mod_headers` | Staging used Apache 2.4.58 (XAMPP). Production should use the current release (2.4.71 or newer) |
| Composer | 2.10 | No Node.js build step: Bootstrap 5.3 is served from `public/vendor` |

## Development setup

```bash
git clone <repository> && cd mpp-usim-portal
composer install
cp .env.example .env
php artisan key:generate
```

Then:

1. Set the `DB_*` values in `.env` and create an empty `utf8mb4` database.
2. Migrate the database:

   ```bash
   php artisan migrate
   ```

3. Create the first System Owner. This works **once only**; there is no public owner registration.

   ```bash
   php artisan portal:create-owner
   ```

4. Start the app, a queue worker and the scheduler, each in its own terminal:

   ```bash
   php artisan serve
   ```

   ```bash
   php artisan queue:work
   ```

   ```bash
   php artisan schedule:work
   ```

   The queue worker sends notification e-mails. The scheduler runs the nightly clean-up of temporary data.

`php artisan db:seed` creates **nothing** on purpose: production must never get default passwords or active demo accounts. Optional synthetic data is a separate, explicit step:

| Data | Command | Rules |
|---|---|---|
| Demo accounts for screenshots | `php artisan db:seed --class=DemoSeeder` | Set `DEMO_SEED_PASSWORD` in your local `.env` first. Refuses to run in production |
| Performance accounts (100 students, 3 admins, 1 owner) | `php artisan db:seed --class=PerformanceSeeder` | Only on a database whose name ends in `_perf`. Needs `PERF_SEED_PASSWORD`. Needs the development packages (Faker), so seed from a development checkout |

## Configuration

These are the settings beyond Laravel's usual ones (`.env.example` lists them all):

| Setting | Default | Meaning |
|---|---|---|
| `PORTAL_UPLOAD_QUOTA_KB` | `204800` (200 MB) | Total stored files per account, all modules and versions. Agreed with the supervisor on 17 Nov 2026 |
| `PORTAL_MIN_FREE_DISK_KB` | `5242880` (5 GB) | New uploads are refused when free disk space would drop below this |
| `PORTAL_EMAIL_NOTIFICATIONS` | `true` | E-mail copies of in-app notifications, queued after each action is saved. `false` keeps in-app notifications only |
| `MAIL_*` | `log` mailer | Development writes e-mails to `storage/logs`. Production needs the MPP/USIM SMTP service |
| `QUEUE_CONNECTION` | `database` | E-mails are queued, so a queue worker must run |
| `SESSION_SECURE_COOKIE` | (unset) | Set it to `true` in production (HTTPS only) |

The per-module file limits are set in `config/portal.php`:

| Module | Limit |
|---|---|
| Proposal | 1 file, 10 MB |
| E-Aduan | 3 files, 5 MB each |
| Letterhead request | 2 files, 5 MB each |

## Tests

```bash
php artisan test
```

- The suite runs **only** against a disposable database whose name ends in `_test`: `phpunit.xml` sets `mpp_usim_portal_test`.
- A guard refuses any other database before anything is migrated or truncated, and also refuses a cached configuration or a `DB_URL` override.
- Concurrency tests start real parallel PHP processes, so they need a real MariaDB server; SQLite is not supported.
- **Security checks against a running copy:**
  - `tests/Security/live-checks.ps1`: CSRF and security headers.
  - `tests/Security/security-checks.ps1`: S1–S10 access, injection, upload and session checks. It needs the performance accounts.
  - Both accept `-CaCert` for a self-signed HTTPS staging server.
- **Performance:** a JMeter plan is in `tests/Performance` (see its README).

## Deployment

See **[docs/deployment-guide.md](../docs/deployment-guide.md)**. It covers:
- HTTPS and `public/` as the document root;
- separate runtime and migration database accounts ([`deploy/runtime-grants.sql`](deploy/runtime-grants.sql));
- SMTP and the queue worker;
- the scheduler;
- monitoring;
- backup and recovery.

[`deploy/apache-vhost.example.conf`](deploy/apache-vhost.example.conf) is an Apache virtual-host example.

## Project documents

| Document | Contents |
|---|---|
| [`docs/UX_Storyboard.md`](../docs/UX_Storyboard.md) | User journeys and scene IDs |
| [`docs/journey-*-report.md`](../docs) | What each journey implements and how it was tested |
| [`docs/database-implementation-report.md`](../docs/database-implementation-report.md) | Schema, integrity rules, concurrency, rollback |
| [`docs/testing-phase-plan.md`](../docs/testing-phase-plan.md) | Testing plan and results |
| [`docs/release-readiness-2026-11-17.md`](../docs/release-readiness-2026-11-17.md) | Release readiness: status of every check and what is still pending |
