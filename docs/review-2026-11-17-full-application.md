# Full application review (17 November 2026)

> **Current results (17 Nov 2026, commit `7e0e890`):** 241 tests, 1,645 assertions, 0 failures, on PHP 8.4.27 + MariaDB 11.4.13 and on PHP 8.2.12 + MariaDB 10.4.32. See [release-readiness-2026-11-17.md](release-readiness-2026-11-17.md). Test totals elsewhere in this document are historical: each was correct on the date and commit where it appears.

- **Branch:** `fix/review-2026-11-17`.
- **Starting commit:** `e4ea1c1` (`main` = `origin/main`, clean working tree).
- **Not pushed or merged**, as instructed.

**Environment:**
- PHP 8.2.12, Laravel 12.72.0, Composer 2.10.3.
- **Database tested: MariaDB 10.4.32** (XAMPP, Windows 11). MySQL is untested.
- Every test run used the disposable `mpp_usim_portal_test` database, after the safety guard was confirmed (`TestDatabaseGuardTest`, 4/4).
- Browser checks used the disposable `mpp_usim_portal_perf` database and its synthetic accounts.

## Findings

| # | Finding | Severity | Type | Status |
|---|---|---|---|---|
| 1 | Test-database guard ran after the database reset | High | Defect (data-loss risk in development) | **Already fixed** in `e4ea1c1`; re-verified |
| 2 | Same-second announcement edits overwrite each other | Medium | Defect | **Already fixed** in `e4ea1c1`; re-verified |
| 3 | An older E-Aduan form overwrites a priority-only change | Medium | Defect | **Already fixed** in `e4ea1c1`; re-verified |
| 4 | User-migration rollback loses data (NULL surname, names over 100 characters) | Medium | Defect | **Already fixed** in `e4ea1c1`; re-verified |
| 5 | Engine/version and CHECK enforcement not verified before migrations | Medium | Defect | **Already fixed** in `e4ea1c1`; re-verified |
| 6 | Impersonated registration permanently blocks the real student | **Medium** | Security (identity squatting / denial of service) | **Confirmed, fixed** |
| 7 | No cumulative upload limit (storage exhaustion) | **Medium** | Security (denial of service) | **Confirmed, fixed** (mechanism); **sizes pending** |
| 8 | Error responses from other global middleware lacked the security headers | Low | Hardening defect | **Confirmed, fixed** |
| 9 | No 413 page for requests over PHP's `post_max_size` | Low | Functional defect | **Confirmed, fixed** |
| 10 | Locked dependencies vs advisories | — | — | **None found** |
| 11 | Deployment-dependent risks | — | Deployment | Documented, not code defects |

### 6. Impersonated registration

- **Where:** `app/Http/Controllers/Auth/RegisterController.php:38-43` (unique email/matric); `app/Services/AccountService.php` (rejection keeps both).
- **Trigger:** registration does not prove ownership of the email address. Anyone can register with another student's matric number and USIM email.
- **Impact:** the real student gets "already registered". After the Owner rejects the impostor, the rejected row keeps both identifiers for good, so the real student is still blocked. The Owner's only action, *rejected → active*, would activate the impostor's account with the impostor's password.
- **Fix (policy decided 17 Nov 2026):** a new audited Owner action, **"Release matric number and email"** (`AccountService::releaseIdentifiers`, `POST /owner/users/{user}/release-identifiers`).
  - It works only on a **rejected**, non-owner, not-yet-released account, and requires the Owner to tick "I have received this request from the genuine student's own USIM email account".
  - **Identity-check rule (decided 17 Nov 2026):** the Owner releases only when the request comes from the genuine student's own USIM email account. A request from any other address, or by phone or chat, is not enough. The rule is shown on the release screen. The portal records that the Owner ticked the confirmation; it cannot check the email itself.
  - It replaces the identifiers with unusable placeholders: `RELEASED-<id>` and `released-<id>@released.invalid`. `.invalid` is a reserved domain, and registration accepts only usim.edu.my, so no real account can collide with these.
  - It keeps the rejected record and its history, ends any sessions, and logs `account_identifiers_released` **without** the identifiers.
  - A released account can never be reactivated or have its role changed.
  - Owner approval of new registrations is unchanged.
- **Tests:** `ImpersonatedRegistrationTest` (6). They cover:
  - the real student blocked without a release;
  - release, then genuine registration, then approval, then sign-in, while the impostor's password opens nothing;
  - the audit entry holds no identifiers;
  - the confirmation tick is required; pending, active and owner accounts can't be released; release works only once;
  - a crafted request can't reactivate a released account;
  - admins and students get 403.
- **Browser check:** the panel and its validation message, the success message, the placeholder identifiers, the history entry, and no status or role controls afterwards.

### 7. Storage exhaustion

- **Where:** `app/Services/Files/AttachmentService.php`. Before the fix, limits were per file and per record only.
- **Trigger:** repeated E-Aduan, proposal or letterhead submissions with the maximum attachments. Rate limits slow this down but never stop it.
- **Impact:** an account could fill the server disk.
- **Fix (policy decided 17 Nov 2026; sizes not chosen):**
  - **Per-account allowance** (`portal.quota.per_account_kb` = `PORTAL_UPLOAD_QUOTA_KB`): covers every module and every version of a document.
    - Checked under a per-account named database lock (`GET_LOCK`), so simultaneous uploads are checked one at a time and cannot overshoot. A row lock was not used because it could deadlock with foreign-key locks.
    - Refused and failed uploads commit nothing and their staged files are deleted.
    - Copies reused on proposal resubmission count towards usage but are never refused, so a revision requested by the MPP stays possible.
  - **Free-space floor** (`PORTAL_MIN_FREE_DISK_KB`): new files are refused before being written when the disk is nearly full.
  - **Sizes agreed with the supervisor (17 Nov 2026):** 200 MB per account (`204800`) and a 5 GB free-space floor (`5242880`), the defaults in `config/portal.php`. Either can be switched off by setting it to null in `.env`. Both are off in `phpunit.xml`; the tests switch them on with test-only sizes.
- **Tests:**
  - `UploadQuotaTest` (8): off by default; over the allowance; several files checked together; across modules and per account; reused copy allowed; failed operation not counted; free-space floor; 413 page.
  - `ConcurrencyTest`: 3 parallel uploads near the allowance give 1 saved and 2 refused, with no leftover files.
  - **Mutation check:** without the lock, all 3 were saved (180 KB against 100 KB) and the test failed.
- **Browser check:** the over-allowance message on the E-Aduan form ("60 KB of 100 KB already used"), using a test-only 100 KB allowance on the disposable server.

### 8. Security headers on middleware error responses

- **Where:** `bootstrap/app.php`.
- **Trigger:** `SecurityHeaders` was appended last, so responses produced by earlier global middleware skipped it. Examples: the 413 from `ValidatePostSize`, and the 400 for a malformed URL.
- **Impact:** low. These pages show no user content.
- **Fix:** made it the outermost middleware (`prepend`).
- **Tests:** the 413 test asserts the CSP and `nosniff`. Checked live: the malformed-URL 400 now carries the CSP as well.

### 9. 413 page

- **Fix:** `resources/views/errors/413.blade.php`, using the standalone error layout.
- **Tests:** `UploadQuotaTest`, plus a live 42 MB request: status 413 with the portal page.

### 10. Dependencies

- `composer audit --locked`: **no advisories** (Packagist / GitHub advisory database, 17 Nov 2026).
- Bootstrap 5.3.0 (public/vendor): no current advisory. The 2024 Bootstrap CVEs that listed version 5 were withdrawn.

### 11. Reviewed and found correct (unchanged)

- **Accounts:** sign-in with session regeneration, generic error and constant timing; rate limit; logout; the `active` check on every signed-in route; suspension ends sessions; role changes end sessions.
- **Access:** student ownership, administrator and Owner boundaries (policies; S1, S2 and S10 checks).
- **Concurrency:** row locks with expected-state checks in every service; parallel tests for proposals, announcements, volunteer slots and duplicate registration.
- **Files:** content-sniffed MIME types, random private paths, policy-checked and audited downloads, safe display names.
- **Privacy and injection:** audit and notification allowlists; no `{!! !!}` output; every raw SQL fragment is a constant; the search escapes LIKE wildcards; CSRF everywhere.

### Deployment-dependent risks (not code defects)

- **XAMPP `php.ini`:** `expose_php=On`. Neutralised in code, but set it to Off on the server.
- **Database:** `root` with no password. Use separate runtime and migration accounts (database report, section 10).
- **Production settings:** `APP_DEBUG=false`; HTTPS with `SESSION_SECURE_COOKIE=true`.
- **Brute force:** sign-in is limited per account and IP address, so attempts spread across many addresses are only limited by monitoring or a WAF.
- **Upload limits:** check the real disk size of the server before going live, and lower the 200 MB allowance on a small disk (for example 100 MB on a 20 GB VM).

## Results (17 Nov 2026, this branch)

| Run | Result |
|---|---|
| `php artisan test` | **222 passed, 1,541 assertions**, 0 failed (rerun after the agreed sizes were set). Evidence: `docs/testing/evidence/A2_phpunit-results_2026-11-17.xml` |
| Live checks (CSRF, headers) on the perf server | 10/10 |
| S1–S10 scripted security checks on the perf server | 44/44. Evidence: `B2_security-checks_perf-server_2026-11-17.csv` |

## Still to decide

1. ~~Upload allowance and free-space floor sizes~~ **Agreed with the supervisor (17 Nov 2026): 200 MB per account, 5 GB free-space floor**, now the defaults in `config/portal.php` (off in tests via `phpunit.xml`).
2. ~~The identity check the Owner performs before a release~~ **Decided 17 Nov 2026:** a request from the genuine student's own USIM email account (see finding 6).
3. **Optional, later:** email confirmation at registration would stop impersonation at the source. It needs email sending to be set up.
