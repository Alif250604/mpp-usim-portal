# Testing phase plan

> **Current results (17 Nov 2026, commit `7e0e890`):** 241 tests, 1,645 assertions, 0 failures, on PHP 8.4.27 + MariaDB 11.4.13 and on PHP 8.2.12 + MariaDB 10.4.32. See [release-readiness-2026-11-17.md](release-readiness-2026-11-17.md). Test totals elsewhere in this document are historical: each was correct on the date and commit where it appears.

Date: 16 November 2026. This plan follows thesis **Section 3.5 (Testing and Evaluation Plan)**, **Table 5.1 (TC-01 to TC-17)** and **Table 5.2 (Evaluation Criteria)**. It has four parts, as the thesis says: developer testing, system and security testing, performance testing, and user acceptance testing (UAT). Nothing here invents results. Every result must come from an actual run.

## 0. Where we are now

All storyboard journeys (1–8) are built. **166 automated tests pass** on a disposable MariaDB test database (`php artisan test`), including real parallel-process tests for race conditions.

### Thesis test cases (Table 5.1) → current evidence

| TC | Scenario | Automated test (file) | Status |
|---|---|---|---|
| TC-01 | Active student signs in | `test_tc01_…` (AuthenticationTest) | Pass |
| TC-02 | Wrong password: generic message | `test_tc02_…` (AuthenticationTest) | Pass |
| TC-03 | Pending account refused | `test_tc03_…` (AuthenticationTest) | Pass |
| TC-04 | Owner approves an admin | `test_tc04_…` (OwnerAccountManagementTest) | Pass |
| TC-05 | Valid proposal: Pending, admins notified | `test_tc05_…` (ProposalJourneyTest) | Pass |
| TC-06 | Unsupported or oversized file refused | `test_tc06_…` (ProposalJourneyTest) | Pass |
| TC-07 | Approve: green label, review, audit, notify | `test_tc07_…` (ProposalJourneyTest) | Pass |
| TC-08 | Revision without comment refused | `test_tc08_…` (ProposalJourneyTest) | Pass |
| TC-09 | Resubmit after revision: Pending again | `test_tc09_…` (ProposalJourneyTest) | Pass |
| TC-10 | Letterhead issued, student downloads | `test_tc10_…` (LetterheadJourneyTest) | Pass |
| TC-11 | Announcement at top of feed | `test_tc11_…` (AnnouncementJourneyTest) | Pass |
| TC-12 | Volunteer: once only, full blocked | `test_tc12_…` (VolunteerJourneyTest) | Pass |
| TC-13 | E-Aduan saved, in admin list | `test_tc13_…` (EAduanJourneyTest) | Pass |
| TC-14 | Student opens admin URL: 403 | `test_tc14_…` (OwnerAccountManagementTest) | Pass |
| TC-15 | IDOR on proposal, E-Aduan, file | `test_tc15_…` (ProposalJourneyTest, EAduanJourneyTest) | Pass |
| TC-16 | Form without CSRF token: 419 | `test_tc16_…` ×3 (SecurityTest) re-enable Laravel's real CSRF check, which is normally off in tests. Also `tests/Security/live-checks.ps1` against the running server | Pass (automated and live) |
| TC-17 | Script in E-Aduan description is shown as text | `test_tc17_script_in_eaduan_is_displayed_as_text_not_executed` (EAduanJourneyTest) checks the student and admin pages | Pass. Manual browser check still in S4 |

Beyond Table 5.1, the 18 database-blueprint checks also pass (see `database-implementation-report.md`).

## Progress log

**16 Nov 2026: parts that need no installs**

| Item | Result | Evidence |
|---|---|---|
| A1 TC-16 | 3 automated tests pass. The live script on the dev server gives 419 without a token and 419 with a forged token; the control with the real token is accepted (302) | `SecurityTest.php`; `docs/testing/evidence/B_live-csrf-and-headers_dev-server_2026-11-16.txt` |
| A1 TC-17 | Pass: `<script>` and `<img onerror>` are stored as typed and shown escaped on four pages | `EAduanJourneyTest.php` |
| A2 report | **173 tests, 1,169 assertions, 0 failures, 0 skipped**; every TC-01..TC-17 has a named test | `docs/testing/evidence/A2_phpunit-results_2026-11-16.xml` (JUnit) |
| B1 security headers | `SecurityHeaders` middleware (global, so error pages and downloads get the headers too): CSP (`script-src 'self'`, `frame-ancestors 'none'`, `object-src 'none'`), `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, HSTS on HTTPS only; `X-Powered-By` removed. Tested on pages, a file download, 403 and 404, and confirmed live | `SecurityTest.php`; the live script |
| B1 CSP safety | A test fails if any view gains an inline `<script>`, an `on…=` handler, `javascript:`, a `style=""` attribute or a `<style>` block. In the browser, the sign-in page loads both stylesheets with no console errors | `test_no_view_contains_inline_script_or_event_handlers` |
| B1 strict CSP (later the same day) | All 20 inline `style=""` attributes were moved into `app.css` helper classes, so the CSP is now `style-src 'self'` with no `'unsafe-inline'` anywhere. Portal versions of the 500 and 503 pages replace Laravel's built-in ones, whose embedded CSS the policy would block; they don't depend on the database. Only Laravel's development debug page (`APP_DEBUG=true`, status 500 and above) is sent without the CSP. **175 tests pass** | `SecurityTest.php` (500 page and debug-page tests); refreshed live-check file |

**Still open in B1:** this needs the test server: `APP_ENV=production`, `APP_DEBUG=false`, a DB password, HTTPS with `SESSION_SECURE_COOKIE=true`, and `public/` as the document root.

**16 Nov 2026: B2 security checks (S1–S10), scripted**

The script `mpp-usim-portal/tests/Security/security-checks.ps1` ran against the disposable perf database through PHP's built-in server: **44 checks, 44 passed**. Evidence: `docs/testing/evidence/B2_security-checks_perf-server_2026-11-16.csv`.

**Re-run 22 Nov 2026 (after decisions 17 to 28):** the perf database was migrated forward (11 migrations), re-seeded with a new password (perf students now have a faculty and phone number, as required since 19 Nov) and Phase 1 opened. Same script, same server type: **44 checks, 44 passed**. Evidence: `docs/testing/evidence/B2_security-checks_perf-server_2026-11-22.csv`. The read-only `live-checks.ps1` (CSRF TC-16 and headers) also ran against HTTPS staging: **10 checks, 10 passed**. The full script is never run against staging, because it writes test records. Nikto 2.6.1 re-scanned HTTPS staging the same day: **7,971 requests, 0 errors, 1 informational item** (allowed methods are GET and HEAD only), the same as on 17 Nov. Evidence: `docs/testing/evidence/B3_nikto-https_staging_2026-11-22.htm`. Setup note: Nikto 2.6.1 needs the Perl module XML::Writer (0.900, from CPAN, kept in `C:\Users\alif2\Tools\perl-lib`), and runs with Git's Perl, which has HTTPS support.

Each check also has a control: the right person *can* open the record, so a 403 means access was refused, not that the page was broken.

| ID | Result |
|---|---|
| S1 | Students are refused every admin and owner page; admins are refused owner pages; a signed-out visitor is sent to sign in |
| S2 | Student B gets 403 on student A's proposal, E-Aduan, letterhead and file, with no content shown. Student A can download their own file |
| S3 | A signed-in POST without a token gets 419, and nothing is saved |
| S4 | The script payload is shown escaped to both the student and the administrator |
| S5 | `' OR 1=1 --` at sign-in gets the generic message; injection in the owner search, audit filter and proposal filter causes no SQL error and no 500, and lists nothing |
| S6 | A renamed .exe, a 6 MB file, a .txt file and 4 attachments are each refused, and nothing is saved |
| S7 | `.env`, logs, private storage, vendor, composer.json and artisan are not served, including `../` tricks |
| S8 | After 5 wrong passwords, even the right password is refused with "Too many sign-in attempts" |
| S9 | A suspended student is signed out on their next request and cannot sign in again. The script restores the account afterwards |
| S10 | The Owner gets 403 on E-Aduan, files and proposals; the E-Aduan audit entry shows metadata only |

**Repeat on the test server:** S7 depends on the web server's configuration, so it must be rerun there.

**16 Nov 2026: B3 trial Nikto scan (before the real scan on the test server)**

Nikto 2.6.1 scanned the perf server over plain HTTP, using PHP's built-in server. The scan was **incomplete**: it reached its 25-minute limit, because that server handles one request at a time.

**Local setup note:** on Windows, Nikto could not connect until one setting in its library was changed: `LW2.pm`, `$LW_NONBLOCK_CONNECT = 0` on Windows only. This is in the local copy at `C:\Users\alif2\Tools\nikto-2.6.1`; the portal is unchanged.

| Nikto item | Assessment | Action | After |
|---|---|---|---|
| `XSRF-TOKEN` cookie without HttpOnly | Laravel's extra token cookie, there for JavaScript frameworks; the portal never reads it | **Fixed:** `App\Http\Middleware\ValidateCsrfToken` keeps Laravel's CSRF check but stops sending this cookie. The session cookie stays HttpOnly and SameSite=Lax. A test guards this | Gone in the rescan; checked with curl |
| `X-Powered-By: PHP/8.2.12` on a malformed URL (`/certsrv/..%c0%af..`) | The 400 response came before any middleware ran, so the header middleware never saw it | **Fixed:** `header_remove('X-Powered-By')` at the start of `public/index.php`. On the server, also set `expose_php = Off` | Gone; checked with curl |
| No `Strict-Transport-Security` | Expected: the trial ran over HTTP. The portal sends HSTS on HTTPS only (tested) | Serve over HTTPS on the test server | — |
| `/login/` and `/register/` "might be interesting" | Informational: the public sign-in and sign-up pages | None | — |
| OPTIONS allows GET, HEAD | Informational | None | Still reported (harmless) |

- **Rescan:** an 8-minute scan after the fixes reported only the OPTIONS note.
- **After the fixes:** 176 tests pass, the live checks pass 10 of 10, and S1–S10 pass 44 of 44.
- **Evidence:** `docs/testing/evidence/B3_nikto-trial_…htm` and `B3_nikto-rescan-after-fixes_…htm`.
- **Still to do:** the full Nikto scan, on the test server over HTTPS (Part B3).

**Resolved:** the earlier `style-src 'unsafe-inline'` exception has been removed (see the strict CSP row).

**Not yet browser-checked:** signed-in pages under the strict CSP. They are covered by the automated tests and the view scan, but nobody has clicked through them in a browser yet. Do this during S4 or UAT setup.

**17 Nov 2026: third-party database review.** All 5 findings were fixed and verified; details are in `docs/database-implementation-report.md`, section 9. After the fixes:
- **206 tests pass** (1,427 assertions); evidence: `A2_phpunit-results_2026-11-17.xml`.
- Live checks: 10/10. S1–S10 security checks: 44/44; evidence: `..._2026-11-17` files.

## Part A: Developer testing (thesis 3.5.1). Done except optional coverage

| Task | Effort | Output |
|---|---|---|
| A1. Add explicit `test_tc17_*` and a TC-16 script (`curl` POST without a token must give 419) | Small | TC-01..TC-17 all have a named check |
| A2. Generate a test report file: `php artisan test --log-junit storage/test-results.xml` | Small | Evidence file for the appendix |
| A3. Optional: code coverage (needs Xdebug or PCOV, not installed) | Medium | Coverage % for Chapter 5. Skip if not required |

## Part B: System and security testing (thesis 3.5.2)

### B1. Pre-scan hardening (before Nikto, so the scan measures the deployed configuration)

- Production settings on the test server: `APP_ENV=production`, `APP_DEBUG=false`, real `APP_KEY`, strong DB password (XAMPP's root has none).
- Add a small **security-headers** middleware: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY` (or a CSP `frame-ancestors`), `Referrer-Policy`, a basic `Content-Security-Policy`. Nikto reports missing headers, and the thesis says findings are fixed and the scan re-run.
- Serve over **HTTPS** on the test server (thesis 4.2.2), with `SESSION_SECURE_COOKIE=true`.
- Turn off directory listing and block `/.env`, `/storage`, `/vendor` (Apache, `public/` as document root).

### B2. Manual security test script (recorded in a table with screenshots)

| ID | Test | How | Expected |
|---|---|---|---|
| S1 | RBAC by URL | As a student, open `/admin/*` and `/owner/*` | 403 |
| S2 | IDOR | As student B, change IDs in `/proposals/{id}`, `/aduan/{id}`, `/letterheads/{id}`, `/files/{id}` | 403 or 404, no content |
| S3 | CSRF (TC-16) | POST a form without `_token` (curl) | 419, nothing saved |
| S4 | XSS (TC-17) | Enter `<script>alert(1)</script>` in E-Aduan, announcement and proposal fields | Shown as text, no alert |
| S5 | SQL injection | `' OR 1=1 --` in the login and search fields | Generic error or no match; no SQL error |
| S6 | File upload | Renamed `.exe` as `.pdf`, oversized file, wrong type, 4+ files | Refused; nothing stored |
| S7 | Direct file URL | Try `/storage/...` paths | Not served |
| S8 | Brute force | 6 wrong logins | "Too many sign-in attempts" |
| S9 | Session | Suspend a signed-in user, then reload | Signed out |
| S10 | Owner privacy | Owner opens E-Aduan audit entry and file URL | Metadata only; 403 on the file |

### B3. Nikto scan

- **Tool:** Nikto (open source, Perl). XAMPP already includes Perl (`C:\xampp\perl`). Nikto itself must be downloaded from its official GitHub release. **Not done yet; needs your approval to download.**
- **Run:** `perl nikto.pl -h https://<test-server> -o nikto-report.html -Format htm` before and after fixes.
- **Record:** every finding, its severity, the fix, and the re-scan result. The thesis 3.5.2 wording stays: Nikto finds *known* issues only and is not proof of security.

## Part C: Performance testing (thesis 3.5.3)

- **Tool:** Apache JMeter 5.6.x. **Needs Java 17+ (not installed).** Both need approval to install.
- **Environment:** run against the **test server or XAMPP Apache**, never `php artisan serve`, which is single-threaded and would give meaningless numbers. Enable OPcache, `APP_DEBUG=false`, `php artisan config:cache route:cache view:cache`.
- **Test data:** a separate performance database seeded with synthetic users (e.g. 60 students, 3 admins) and records. Never the real or dev database.
- **Scenarios** (thesis: login page, announcement feed, proposal submission):

| Scenario | Steps | Note |
|---|---|---|
| P1 Login | GET `/login`, extract CSRF token, POST credentials | Each virtual user has its own synthetic account; the rate limit is per account and IP |
| P2 Announcement feed | Signed-in GET `/announcements` and one detail page | Read-heavy |
| P3 Proposal submission | GET form, extract token, POST with a small PDF | Write path, file upload, transaction |

- **Load profile (proposed):** ramp 0 → **50 concurrent users** over 60 s, hold 5 min, 3 runs per scenario. Record the median, 90th and **95th percentile** response time, throughput and error rate.
- **Targets (Table 5.2 placeholder; confirm with supervisor):** 95% of requests under **3 s**, error rate under **1%** at 50 users.
- **Report:** JMeter HTML dashboard (`jmeter -n -t plan.jmx -l results.jtl -e -o report/`) and the test machine's specification.

**Test plan ready (16 Nov 2026):** `mpp-usim-portal/tests/Performance/`. It contains the plan, the run script, `PerformanceSeeder` (works only on `*_perf` databases), and a README with the procedure.

Smoke check: 2 users for 30 s per scenario, against `php -S` on the disposable `mpp_usim_portal_perf` database. All three scenarios ran with **0 % errors**, and their checks confirmed real sign-ins, pages and saved proposals.

These smoke numbers are **not results**. The real 50-user runs still need the agreed test server or Apache.

## Part D: User acceptance testing (thesis 3.5.4)

### D1. Participants and ethics

- **Thesis plan:** **5–10 MPP executives** and **15–20 USIM students**, voluntary, informed consent, anonymous responses.
- **Before recruiting:** confirm with your supervisor or faculty whether **ethics approval** is required. Prepare a one-page information sheet and consent form.
- Use a **staging copy** with synthetic data. Give each participant a test account; never use real complaints or documents.

### D2. Tasks (no prior training, as in 3.5.4)

| # | Role | Task | Scenes |
|---|---|---|---|
| T1 | Student | Register an account | AUTH-01..03 |
| T2 | Student | Find the latest announcement and read it | ANN-03..04 |
| T3 | Student | Submit an event proposal with a PDF | PROP-01..02 |
| T4 | Student | Request a sponsorship letterhead | LTR-02 |
| T5 | Student | Register for a volunteer program | VOL-02..04 |
| T6 | Student | Submit an E-Aduan report with a photo | ADU-02 |
| T7 | Student | Check a notification and open the related record | SUP-01..02 |
| T8 | Admin | Review and approve a pending proposal (thesis 3.5.4 example) | PROP-03 |
| T9 | Admin | Request a revision with a comment on a second proposal | PROP-03 |
| T10 | Admin | Issue a letterhead by uploading a PDF | LTR-04 |
| T11 | Admin | Publish an announcement with an expiry date | ANN-01..02 |
| T12 | Admin | Create a volunteer program and view its registrations | VOL-01, VOL-05 |
| T13 | Admin | Move an E-Aduan report to In Progress with High priority | ADU-04 |
| T14 | Owner (1–2 people) | Approve a pending account | OWN-02..03 |

**The UAT pack is ready (16 Nov 2026), as a draft for the supervisor:** `docs/uat/`. See its README. The admin tasks now run from T8 to T14: the thesis example "review and approve" became its own task, separate from requesting a revision.

For each task, record: completed (yes/no), time taken, errors, and whether help was needed.

### D3. Usability: System Usability Scale (Brooke, 1996)

- Use the standard 10 items on a 5-point scale, unchanged.
- **Scoring:** odd items give (score − 1); even items give (5 − score); sum × 2.5, for a result from 0 to 100.
- Report the mean, SD and per-group means (MPP vs students). Compare with the commonly used **benchmark of 68**; the thesis still needs a citation for that benchmark.
- A spreadsheet template for scoring can be prepared.

### D4. Efficiency: proposal processing time (thesis 3.5.4 and 5.5)

- **Manual baseline:** submission-to-decision time for **N past proposals** from MPP records, previous semester. N and the source are still to be stated in the thesis.
- **Portal:** the same measure in a controlled exercise. The portal already records `submitted_at`, and each review's `reviewed_at`, so it can be exported straight from the database.
- Add a short perceived-effort questionnaire for MPP executives.

## Proposed schedule (testing block, fits Appendix B)

| Week | Work |
|---|---|
| 1 | A1–A2; B1 hardening; set up the test server; install the tools (with approval) |
| 2 | B2 manual security script; B3 Nikto scan → fix → re-scan |
| 3 | C performance runs (3 scenarios × 3 runs), tuning, report |
| 4 | D UAT sessions (MPP and students), SUS collection, processing-time exercise |
| 5 | Analysis; write Chapter 5 results tables; appendix evidence |

## Decisions needed (from you or your supervisor)

1. **Test server:** a hosted staging server or USIM server (the thesis says to confirm), or XAMPP Apache on this laptop.
2. **Performance targets:** confirm 50 concurrent users, 95% under 3 s, errors under 1% (Table 5.2 placeholders).
3. **UAT:** the sample size and how participants are chosen; whether ethics approval is required; consent form wording.
4. **Manual baseline:** how many past proposals, and from which MPP records.
5. **Tool installs:** approval to download Java (Temurin 17), Apache JMeter 5.6.x and Nikto from their official sources.
6. **Code coverage:** needed for Chapter 5 or not (it needs PCOV or Xdebug).

## What I can do next, once approved

- A1/A2 now (no installs needed).
- B1 hardening: security headers, production config notes, Apache vhost for `public/`.
- The JMeter test plan (`.jmx`) with the token-extraction steps, plus the performance seeder.
- The UAT pack: task sheet, consent form draft, SUS form and scoring spreadsheet, observation log.

## Release preparation results (17 Nov 2026)

These are recorded in full in [release-readiness-2026-11-17.md](release-readiness-2026-11-17.md). In brief:

| Part | Result | Evidence |
|---|---|---|
| A. Automated suite | 241 passed, 1,645 assertions, 0 failures, on both stacks | `testing/evidence/A2_phpunit-results_7e0e890_*.xml` |
| B. Security on HTTPS staging | Live checks 10/10; S1–S10 44/44; Nikto: 2 findings fixed, rescan clean apart from the informational OPTIONS item; re-scan 22 Nov 2026 after decisions 17 to 28: 7,971 requests, 0 errors, only the same informational OPTIONS item (`testing/evidence/B3_nikto-https_staging_2026-11-22.htm`) | `testing/evidence/B_live-…staging-https…`, `B2_…staging-https…`, `B3_nikto-https…` |
| C. Performance on HTTPS staging | 3 scenarios × 3 runs at 50 users; all meet the provisional targets after a JMeter keep-alive fix. Preliminary only: same laptop, targets not yet approved | `testing/evidence/C_performance_staging_2026-11-17/` |
| D. UAT | Staging data and materials ready; **no sessions yet**; decisions pending | `uat/README.md` |
