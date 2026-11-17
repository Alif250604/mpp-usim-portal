# Journey 1 report: account access and owner verification

> **Current results (17 Nov 2026, commit `7e0e890`):** 241 tests, 1,645 assertions, 0 failures, on PHP 8.4.27 + MariaDB 11.4.13 and on PHP 8.2.12 + MariaDB 10.4.32. See [release-readiness-2026-11-17.md](release-readiness-2026-11-17.md). Test totals elsewhere in this document are historical: each was correct on the date and commit where it appears.

Date: 16 November 2026
Scope: Journey 1 (AUTH-01 to AUTH-06) together with Journey 7 (OWN-01 to OWN-06), following the order set in the storyboard handoff.
Code: `mpp-usim-portal/` (Laravel 12.72, PHP 8.2.12, MariaDB 10.4 on XAMPP, Bootstrap 5.3 served from the app itself)

## Scenes implemented

| Scene | Screen | Screenshot |
|---|---|---|
| AUTH-01 | Sign in, with a link to register | `AUTH-01_sign-in.jpg` |
| AUTH-02 | Create account, with errors shown beside each field | `AUTH-02_create-account_validation-errors.jpg` |
| AUTH-03 | Awaiting verification | `AUTH-03_awaiting-verification.jpg` |
| AUTH-04 / OWN-03 | Registration review: approve or reject, then Confirm decision | `AUTH-04_OWN-03_registration-review.jpg`, `OWN-03_approved-confirmation.jpg` |
| AUTH-05 | Sign in after approval | `AUTH-05_sign-in-after-approval.jpg` |
| AUTH-06 | Student home, desktop and mobile | `AUTH-06_student-home.jpg`, `AUTH-06_student-home_mobile.jpg` |
| OWN-01 | Owner dashboard | `OWN-01_owner-dashboard.jpg` |
| OWN-02 | Pending registrations queue | `OWN-02_pending-registrations.jpg` |
| OWN-04 | Manage users, with search and role/status filters | `OWN-04_manage-users.jpg` |
| OWN-05 | Account status change, with account history | `OWN-05_account-status.jpg`, `OWN-05_status-saved-suspended.jpg` |
| OWN-06 | Audit log list and a single entry | `OWN-06_audit-log.jpg`, `OWN-06_audit-entry-admin-approved.jpg` |

All screenshots are in `docs/screenshots/journey-1/` and use fictional sample data.

## Error and alternate paths

| Path | Result | How it was checked |
|---|---|---|
| Missing or invalid registration fields | Errors appear beside each field; safe values are kept; passwords are never shown back | Browser and tests |
| Wrong credentials | Generic message: "Invalid credentials. Check your details and try again." | Browser and tests (TC-02) |
| Pending account | Refused with "awaiting verification", only after a correct password | Browser and tests (TC-03) |
| Rejected or suspended account | Refused with a status message | Tests |
| Account suspended while signed in | Signed out on the next request | Tests |
| Rate limit | After 5 failed attempts per ID and IP address: "Too many sign-in attempts. Please wait N seconds…" | Tests |
| Empty verification queue | Shows "No pending registrations" | Tests |
| Account already changed by another owner action | Refused; the latest status is shown instead | Tests |
| Student or admin opens an owner page | HTTP 403 page | Browser and tests (TC-14) |
| Form posted without a CSRF token | HTTP 419 | Manual check against the running server (TC-16) |
| Script entered as a name | Shown as plain text and not run | Tests (TC-17 style) |
| Session expiry or signed-out access | Sent to sign in with "Please sign in to continue." | Tests |

## Validation

- `php artisan test`: **57 passed (252 assertions)**. The tests cover TC-01 to TC-04, TC-14, role separation, role changes, USIM email and matric rules, the audit log and the owner setup command.
- Manual run on MySQL in the browser: register, pending block, owner approve (student and admin), suspend, audit log, student sign-in, mobile layout. After your answers: USIM email and matric errors on registration, and changing a student to MPP Administrator.
- Bug found during the manual run and fixed: `portal:create-owner --password-stdin` kept a Windows byte-order mark in the password. It is now stripped.
- The first 18 screenshots were taken before the email and matric rules were added, so they show `example.test` emails. The three newer screenshots (`AUTH-02_usim-email-and-matric-rules.jpg` and the two `OWN-05_*role*` files) show the current rules.

## Decisions applied

1. **Admin and owner sign-in ID:** a new `portal_id` column, created automatically on approval (`ADM0001`, `ADM0002`, …; the owner is `OWN0001`). Students still sign in with their matric number. This is the only change to thesis Table 4.2, so the thesis text should mention it.
2. **First owner:** created with `php artisan portal:create-owner`, which refuses to run once an owner exists. There is no public owner registration.

Other choices made:
- The thesis column names are kept: `user_id`, `password_hash`, `log_id`, `action_performed`.
- Role, status and portal ID can't be set through form input.
- The owner can't change their own account or any other owner account.
- Admins can see the audit log, as thesis Table 4.1 allows.
- Audit entries record the action, who did it, the target and the IP address. They never contain passwords.

## Decisions made on 16 November 2026 (your answers)

1. **Portal ID delivery:** the Owner passes it on. It appears in the approval message and in the audit log, and no email is sent. Unchanged.
2. **USIM email only:** registration and the owner setup command accept only addresses ending in `usim.edu.my` or one of its subdomains, for example `@raudah.usim.edu.my`. Look-alike domains such as `usim.edu.my.evil.com` are rejected.
3. **Matric number:** exactly 7 digits, checked on the server. The example text on screen now uses 1234567.
4. **Role change:** on an account's page, the Owner can switch a non-pending account between Student and MPP Administrator.
   - The Owner role can never be given or taken away.
   - Moving to MPP Administrator assigns a portal ID if the account doesn't have one. Moving back to Student keeps that ID, so it is reused if the account becomes an admin again.
   - An account without a matric number cannot become a Student, because students sign in with it.
   - Open sessions are ended.
   - The change is recorded as `account_role_changed`, and a role change made in the meantime by another action is refused.

## Still open

- **MPP USIM logo:** a placeholder "MPP" mark is used. Provide the official logo file if you are allowed to use it.

## How to run locally

```
cd mpp-usim-portal
php artisan migrate
php artisan db:seed --class=DemoSeeder      # optional sample accounts (password in DemoSeeder.php)
php artisan portal:create-owner             # one-time
php artisan serve
```
MariaDB must be running (XAMPP Control Panel → MySQL → Start).
