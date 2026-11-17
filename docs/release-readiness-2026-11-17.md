# Release readiness report (17 November 2026)

> **Update, 18 Nov 2026:** commit `694c4bd` adds volunteer cancellation, posters, the WhatsApp group link and proposal approval documents (decisions item 9). **259 tests pass** on PHP 8.2.12/MariaDB 10.4.32 and on PHP 8.4.27/MariaDB 11.4.13. Staging runs `694c4bd` on `mpp_usim_portal_uat`; live HTTPS checks 10/10. **UAT will not be run** (decisions item 10). Older totals below are dated history for `7e0e890`.

**Commits**

| | Commit |
|---|---|
| Reviewed baseline | `783f082` |
| Work branch | `release/prep-2026-11-17` (not merged or pushed) |
| Last commit with application or test changes | **`7e0e890`**. All automated results below are for this commit |
| Application code on staging | `2eda0f8` |

Between `2eda0f8` and `7e0e890` only tests, seeders, the performance script and documents changed: `git diff 2eda0f8..7e0e890` shows no change under `app/`, `config/`, `bootstrap/`, `resources/`, `routes/`, `public/`, `database/migrations/` or `composer.lock`. The commit that adds this report changes documents only.

**Software tested**

| | Release stack (selected) | Development stack (unchanged) |
|---|---|---|
| PHP | **8.4.27** (Windows build 8.4.27-1, includes the 21 Oct 2026 critical fixes) | 8.2.12 (XAMPP) |
| Database | **MariaDB 11.4.13** LTS | MariaDB 10.4.32 (end of life since June 2024) |
| Web server | Apache **2.4.58** (XAMPP binary, own configuration) | `php artisan serve` |
| Laravel / Composer | 12.72.0 / 2.10.3 | same |

**Not tested:**
- **MySQL:** not tested in any form.
- **Apache 2.4.71:** the current release; its Windows build was blocked by Smart App Control on this laptop.
- **A Linux server:** none was tested.

> Passing tests and a clean scan do not prove the portal has no vulnerabilities. They show that the listed checks pass on the listed setup.

## 1. Requirements

**Statuses:**
- **Verified complete:** done and checked.
- **Implemented but unverified:** done, but not checked where it finally matters.
- **Pending external input:** needs a decision, credentials or people from outside this project.
- **Unresolved:** a known problem with no fix yet.

### Baseline and environment

| Requirement | Status | Change or finding | Evidence | Remaining action |
|---|---|---|---|---|
| Baseline, release branch, evidence-first | Verified complete | Branch from `783f082`. Each finding was checked against the code before changing anything | `git log 783f082..` | — |
| Back up before upgrading | Verified complete | Dev and perf databases, private uploads and `.env`, with SHA-256 sums (outside the repository) | `C:\Users\alif2\mpp-backups\2026-11-17-pre-upgrade\SHA256SUMS.txt` | — |
| Patched PHP | Verified complete (local) | PHP 8.4.27 chosen; 8.2 support ends on 31 Dec 2026. Production `php.ini` with the advisory's `session.upload_progress.enabled=0` | Full suite on 8.4.27 (below) | Install 8.4.27+ on the real server |
| Maintained MariaDB | Verified complete (local) | 11.4.13 LTS (community support to May 2029). Migrations, CHECK enforcement (19 constraints), rollback refusal, transactions and real multi-process concurrency all pass. Dev data moved from 10.4.32 to 11.4.13 with identical row counts | `A2_phpunit-results_7e0e890_php8.4.27_mariadb11.4.13.xml` | Install on the real server |
| Current web server | **Pending external input** | Apache 2.4.71 was downloaded (checksum verified) but Windows Smart App Control blocked it. Staging used Apache 2.4.58, which has known fixed vulnerabilities | Deployment guide §14 | The real server must run Apache 2.4.71+ (or nginx) |

### Deployment

| Requirement | Status | Change or finding | Evidence | Remaining action |
|---|---|---|---|---|
| Deployment guide | Verified complete | `docs/deployment-guide.md`: HTTPS, production `.env`, `APP_KEY`, secure cookies, `public/` root, protected paths, two database accounts, limits, SMTP and worker, scheduler, monitoring, backup and recovery, update procedure | [deployment-guide.md](deployment-guide.md) | — |
| HTTPS, production mode, protected paths | Verified complete (local staging, self-signed certificate) | HTTP → HTTPS. `APP_ENV=production`, debug off. `.env`, `vendor/`, `storage/`, logs, `composer.json` and `artisan` all return 4xx. Secure, HttpOnly cookies. HSTS | `B2_security-checks_staging-https_2026-11-17.csv` (S7), `B_live-csrf-and-headers_staging-https_2026-11-17.txt` | Real certificate and production URL on the real server |
| Restricted database accounts | Verified complete (local) | Separate migration account. Data-only runtime account; `audit_logs`, `proposal_reviews` and `attachments` are SELECT/INSERT only. All journeys, the security checks and the performance runs ran on it | `deploy/runtime-grants.sql` | — |
| Upload limits, allowance, free-space floor | Verified complete | 10 MB file / 20 MB request; 200 MB per account; 5 GB floor. On staging, a 1 KB test allowance refused an upload with the correct message | `UploadQuotaTest`; staging check | — |
| SMTP and persistent worker | **Implemented but unverified** for real delivery | Real SMTP to a local catcher worked. Worker restart (exit 0), retry after a mail outage and duplicate-after-restore behaviour were all observed | Deployment guide §8 | Test with the MPP/USIM SMTP account to a real mailbox; set up a supervised worker on the server |
| Scheduler and clean-up | Verified complete (local) | `schedule:list` shows the daily clean-up (03:00 MYT). It ran on the runtime account | Deployment guide §9 | Add the cron or Task Scheduler entry on the server |
| Logging and monitoring | Implemented but unverified | Daily logs, failed-job and backlog checks, free-space floor warning | Deployment guide §10 | Decide who monitors the real server |
| Backup and restore exercise | Verified complete (local) | Database and private files restored into a new database: all 6 document hashes identical, owner download identical, access control intact. Finding: queued e-mails in the backup can be sent twice after a restore (documented) | Deployment guide §11 | Schedule decided by the researcher: weekly, keep 4 weeks, one copy off the server. Set it up on the real server |
| No publication or live change | Verified complete | Nothing was published, merged or pushed | — | — |

### Installation, seeding and the six modules

| Requirement | Status | Change or finding | Evidence | Remaining action |
|---|---|---|---|---|
| Seeder bug (`name` column) | Verified complete | Confirmed: `db:seed` failed. `DatabaseSeeder` now creates nothing and points to `portal:create-owner`. Test fails on the old seeder | `CreateOwnerCommandTest` | — |
| Demo and performance data separate from production | Verified complete | `DemoSeeder` and `PerformanceSeeder` refuse production. New `UatSeeder`: `*_uat` databases only, once, password from the environment, sends no e-mail | `CreateOwnerCommandTest` | — |
| Project README; `portal:create-owner` documented | Verified complete | Replaced the Laravel skeleton README | `mpp-usim-portal/README.md` | — |
| Clean-checkout install | Verified complete | Fresh clone of the branch. Production install (`composer install --no-dev --optimize-autoloader`), key, migrations (migration account), runtime grants, seeder (nothing), owner (once), caches. Finding: `PerformanceSeeder` needs development packages, so seed from a development checkout (documented) | Deployment guide §6 | — |
| Full automated suite | Verified complete | **241 passed, 1,645 assertions, 0 failures, 0 skipped** on both stacks. One flaky test was found and fixed: a random surname could match the search | `docs/testing/evidence/A2_phpunit-results_7e0e890_*.xml` | — |
| All three roles' journeys in a browser | Verified complete (local staging) | Student, administrator and Owner journeys on staging. 10 student, 15 administrator and 5 Owner pages at 375 px: no sideways scrolling. No new console errors after the fix below | This report §2 | Repeat briefly on the real server |
| Protected downloads, suspension, identifier recovery, stale edits, quota, concurrent registration | Verified complete (local staging) | Downloads (S2, and after the restore); suspension ends the session (S9); identifier release; stale announcement edit refused; quota message; **5 students racing for 1 place: 1 registered, 4 told it is full** | `B2_…csv`; this report §2 | — |
| Dependency security checks | Verified complete | `composer audit --locked`: no advisories. Bootstrap 5.3.0: no current advisory | — | Repeat before going live |
| HTTPS security scan | Verified complete (local staging) | Nikto 2.6.1 over HTTPS, 7,971 requests. Found: forged Host reflected in redirects; `Access-Control-Allow-Origin: *` on `/api/*`. Both fixed. Rescan on the final code: only the informational OPTIONS item | `B3_nikto-https_staging_2026-11-17.htm` → `B3_nikto-https-rescan_staging_2026-11-17.htm` | Rescan on the real server |

### Performance and user acceptance testing

| Requirement | Status | Change or finding | Evidence | Remaining action |
|---|---|---|---|---|
| Performance evaluation | **Verified complete** against the researcher's targets, on the local staging | Workload and targets decided by the researcher on 17 Nov 2026: 50 users, P95 under 3 s, errors under 1 % ([decisions](decisions-2026-11-17.md)). 3 scenarios × 3 runs on HTTPS staging (Apache with mod_php, not PHP's development server). All meet them after a harness fix: P3 errors came from JMeter reusing closed keep-alive connections; the 3 P3 reruns had 0 % errors. Same laptop as JMeter, so this is **not production-capacity evidence** | [C_performance_staging_2026-11-17/README.md](testing/evidence/C_performance_staging_2026-11-17/README.md) | Repeat on a real server if one is used |
| User acceptance testing | **Not performed: decided by the researcher on 18 Nov 2026** | The researcher decided to skip UAT ([decisions](decisions-2026-11-17.md), item 10). No session took place, and no participant, consent, task, SUS or timing data exists; none has been invented. The UAT pack, workbook and seeded staging database are kept as prepared material | [uat/README.md](uat/README.md) | Report UAT as not performed in Chapter 5 and as a limitation; check the faculty FYP rules allow this |
| SUS, task and processing-time analysis | **Not performed** (follows from skipping UAT) | Without sessions there are no SUS scores, task results or portal processing times, so the Table 5.2 usability and processing-time criteria cannot be judged. The workbook was tested with dummy data only | `docs/uat/UAT_Results.xlsx` | State these criteria as not evaluated; do not fill them with estimates |
| Documentation synchronised | Verified complete | This report holds the final totals. Older totals in the journey and review reports are kept as dated history, with a pointer here | `testing-phase-plan.md`, the review report | — |

## 2. Defects found and fixed during release preparation

Each fix has a test that fails without it, or a reproduced before/after check.

| # | Finding | Severity | Fix | Commit |
|---|---|---|---|---|
| 1 | `php artisan db:seed` failed: the skeleton seeder used the removed `name` column | Low (installation) | Seeder creates nothing | `850b764` |
| 2 | A forged `Host` header was echoed into redirect URLs (Nikto) | Low–medium: needs a caching proxy to exploit; the portal has no password-reset e-mails, and e-mail links use `APP_URL` | `trustHosts()`; Apache `UseCanonicalName On` | `71c1643` |
| 3 | `Access-Control-Allow-Origin: *` on `/api/*` paths (Laravel default), though the portal has no API | Low: only on 404 pages | `config/cors.php` with no paths | `71c1643` |
| 4 | The upload-allowance message said "1 KB of 1 KB already used" for an account with no uploads | Low (wording) | 0 shows as 0 KB | `71c1643` |
| 5 | 405 and 400 responses used Laravel's built-in page, whose inline style the CSP blocks: unstyled page and a console violation | Low | 400, 4xx and 5xx portal pages; host-safe standalone layout | `2eda0f8` |
| 6 | `/.htaccess` was served by my standalone staging Apache configuration | Low: configuration, not portal code | `.ht*` denied in the staging config and the production example | `71c1643` (example) |
| 7 | The UAT seeder queued 303 e-mails to synthetic addresses on the real USIM domain | Low: no mail left staging | The seeder switches e-mail off for its run | `b01956c` |
| 8 | Flaky test: a random Faker surname ("Zulauf") matched the search "Zula" | Test only | Fixed names | `7e0e890` |

**Script corrections (not portal defects):**
- S7 now judges the final response after Apache's trailing-slash 301.
- The JMeter harness no longer reuses closed connections.
- Both security scripts accept `-CaCert`.

**Operational findings, now in the guide:**
- After `config:cache`, reload PHP: OPcache briefly served the old configuration.
- A restore can resend queued e-mails.

## 3. Decisions and remaining actions

**Decided by the researcher on 17 Nov 2026** (instead of waiting for supervisor approval; recorded in [decisions-2026-11-17.md](decisions-2026-11-17.md)):
- the performance workload and targets;
- the UAT sample and selection;
- ethics and consent (no formal approval sought, consent form used);
- UAT on the facilitator's laptop;
- the manual baseline (10 past proposals);
- the 50 % processing-time target;
- record storage and destruction;
- weekly backups kept 4 weeks.

**Still needed:**
1. **Researcher's details in the UAT pack:**
   - name, programme and faculty;
   - USIM e-mail;
   - name on the consent form;
   - the previous semester's name;
   - a description of the J2 portal exercise.
2. **Real participants and data:**
   - recruit 5 MPP executives and 15 students;
   - run the sessions;
   - collect the 10 baseline proposal dates.
3. **Before any public deployment:**
   - a real server with Apache 2.4.71+, PHP 8.4.27+ and MariaDB 11.4;
   - a domain and certificate;
   - an SMTP account (to verify real delivery);
   - someone to own monitoring;
   - your go-ahead to publish.
4. **Earlier open items:**
   - code coverage needed or not;
   - acceptance of the revision columns (database review).

## 4. Verdicts

| Use | Verdict | Why |
|---|---|---|
| **1. Supervised demonstration** | **Ready** | All six modules and all three roles work. 241 tests pass on both stacks. A demo can run on the laptop: the dev copy, the HTTPS staging, or on a phone over home Wi-Fi |
| **2. Staging and UAT** | **Staging ready; UAT skipped** | Staging runs `694c4bd` on the UAT database (18 Nov 2026), HTTPS checks 10/10. UAT will not be run (decided by the researcher, 18 Nov 2026) |
| **3. Public deployment** | **Not ready** | Needs a real server with Apache 2.4.71+/PHP 8.4.27+/MariaDB 11.4, a real certificate and URL, real SMTP delivery, monitoring ownership, a security rescan there, and your go-ahead. The backup schedule is decided |
| **4. Final FYP submission** | **Not ready** | Performance results are complete against your targets. Because UAT was skipped, Chapter 5 must report the usability (SUS, tasks) and processing-time criteria as not evaluated, with the reason, instead of results. The thesis also needs the 17–18 Nov feature additions (scope, Table 4.1, schema) and its remaining placeholders |

## 5. Remaining risks

- **Staging versus the real server:** staging ran on a laptop with an outdated Apache. Real-server behaviour (Linux permissions, PHP-FPM, a real certificate, firewall) is unverified.
- **Performance:** the figures are pessimistic in one way (shared CPU) and optimistic in another (no network latency, small data set).
- **Brute force:** sign-in limits are per account and IP. Distributed attempts need monitoring or a WAF.
- **History tables:** they are protected from the web application's account, but not from a database administrator.
- **Unexplored areas:** automated tests and scans cover only what they check. A manual penetration test was not done.
