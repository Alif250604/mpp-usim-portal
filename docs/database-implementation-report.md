# Database implementation report

> **Current results (17 Nov 2026, commit `7e0e890`):** 241 tests, 1,645 assertions, 0 failures, on PHP 8.4.27 + MariaDB 11.4.13 and on PHP 8.2.12 + MariaDB 10.4.32. See [release-readiness-2026-11-17.md](release-readiness-2026-11-17.md). Test totals elsewhere in this document are historical: each was correct on the date and commit where it appears.

Date: 16 November 2026. Covers the handoff in `MPP_USIM_Database_Design/Claude_Implementation_Prompt.md`. The plan and the mapping of the old schema to the new one are in [database-mapping-plan.md](database-mapping-plan.md).

## 1. Summary

- **Engine:** MariaDB 10.4.32 (XAMPP), **not MySQL**. Everything below was verified on MariaDB only.
- **Schema:** the Laravel migrations produce the blueprint schema exactly. Checked automatically against `schema.mysql.sql` loaded into a separate throwaway database:
  - 107/107 columns
  - 38/38 indexes
  - 14/14 foreign keys (all RESTRICT)
  - 14/14 CHECK constraints
  - **Since 17 Nov 2026:** two `revision` columns and two CHECK constraints added on top of the blueprint (see sections 8 and 9)
- **Tests:** **102 passed (441 assertions)**, run against the disposable database `mpp_usim_portal_test`. This includes real parallel tests with separate OS processes.
- **Dev database:** `mpp_usim_portal` was backed up, then **forward-migrated** with `php artisan migrate` only (no fresh, reset, drop or truncate). All 5 demo users and 3 audit rows were kept and converted.

## 2. Final ERD

Solid lines are physical foreign keys. The dotted attachment-parent lines are enforced by the application (`AttachmentService` and the morph map), not by the database.

```mermaid
erDiagram
    users |o--o{ users : verifies
    users ||--o{ proposals : submits
    proposals ||--o{ proposal_reviews : receives
    users ||--o{ proposal_reviews : reviews
    users ||--o{ announcements : authors
    users ||--o{ e_aduan : submits
    users ||--o{ letterhead_requests : requests
    users |o--o{ letterhead_requests : issues
    users ||--o{ volunteer_programs : creates
    users ||--o{ volunteer_registrations : registers
    volunteer_programs ||--o{ volunteer_registrations : receives
    users ||--o{ attachments : uploads
    users ||--o{ notifications : receives
    users |o--o{ audit_logs : performs
    proposals ||..o{ attachments : "entity_type=proposal (app-enforced)"
    e_aduan ||..o{ attachments : "entity_type=e_aduan (app-enforced)"
    letterhead_requests ||..o{ attachments : "entity_type=letterhead_request (app-enforced)"
```

The 11 core tables follow the blueprint exactly. The framework tables (`sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens`, `migrations`) are infrastructure, not business entities.

## 3. Commands and actual results

| Step | Command | Result |
|---|---|---|
| Migrate from empty (disposable) | `DB_DATABASE=mpp_usim_portal_verify php artisan migrate` | 15 migrations DONE. The first attempt failed on an index name that MariaDB had already removed by itself; the migration was fixed and the throwaway DB rebuilt |
| Rollback, then re-run | `php artisan migrate:rollback --step=11`, then `migrate` | All DONE (on an **empty** disposable database; see section 11 for rollback with data) |
| Compare with blueprint | `schema.mysql.sql` loaded into `mpp_usim_portal_spec`; information_schema diff | 0 differences in columns, indexes, foreign keys and checks |
| Full test suite | `php artisan test` (phpunit.xml forces `mpp_usim_portal_test`) | **102 passed, 441 assertions** |
| Parallel tests, repeated | `php artisan test --filter=ConcurrencyTest` ×3 | 3/3 runs passed |
| Mutation check | Removed the volunteer row locks temporarily | The race test **failed** (deadlocks and a wrong outcome), showing it detects missing locking. Code restored |
| Dev DB | backup with `mysqldump`, then `php artisan migrate` | 11 forward migrations DONE. 19 tables in total. Data kept |

Engine checks inside the tests: the driver is `mariadb`, the session runs in `STRICT_TRANS_TABLES` mode, and the session time zone is `+00:00`.

## 4. Blueprint acceptance checklist

| # | Check | Where tested | Result |
|---|---|---|---|
| 1 | Duplicate email/matric fail; many NULL admin matrics allowed | SchemaConstraintsTest | Pass |
| 2 | Invalid FKs fail; referenced user deletion restricted | SchemaConstraintsTest | Pass |
| 3 | Public registration cannot choose active status or owner role | RegistrationTest | Pass |
| 4 | Suspended account loses access with an existing session | AuthenticationTest, OwnerAccountManagementTest | Pass |
| 5 | Negative budget, zero slots, invalid issuance bundle fail | SchemaConstraintsTest | Pass |
| 6 | Revision/rejection need a comment; approval comment may be NULL | SchemaConstraintsTest (DB), ProposalWorkflowTest (service) | Pass |
| 7 | One decision per version; simultaneous decisions give one winner | SchemaConstraintsTest, ProposalWorkflowTest, **ConcurrencyTest (parallel processes)** | Pass |
| 8 | v2 resubmission keeps the v1 snapshot and file | ProposalWorkflowTest | Pass |
| 9 | Student A cannot read B's records/files, including guessed IDs | ProposalWorkflowTest, EAduanPrivacyTest | Pass |
| 10 | Nonexistent or wrong polymorphic parent rejected | EAduanPrivacyTest | Pass |
| 11 | Final slot race gives one registration; duplicate inserts fail | **ConcurrencyTest (5 processes; 3 duplicate processes)**, VolunteerRegistrationTest | Pass |
| 12 | Cancelled row reused, capacity re-checked | VolunteerRegistrationTest | Pass |
| 13 | Pending letterhead cannot have a PDF; issued needs complete metadata | SchemaConstraintsTest, LetterheadAndAnnouncementTest | Pass |
| 14 | Draft, future, archived and expired notices are not in the feed | LetterheadAndAnnouncementTest | Pass |
| 15 | Notifications expose no other user's data; a failed transaction leaves no notification or audit | ProposalWorkflowTest, EAduanPrivacyTest | Pass |
| 16 | Deadline around midnight Kuala Lumpur (UTC+8) | VolunteerRegistrationTest | Pass |
| 17 | Owner sees audit metadata only; no complaint text, no complaint downloads | EAduanPrivacyTest | Pass |
| 18 | Model keys, authentication and custom notifications work end to end | AuthenticationTest, ProposalWorkflowTest | Pass |

## 5. Engine compatibility differences (MariaDB 10.4 vs the MySQL 8 target)

- **JSON:** in MariaDB this is LONGTEXT with an automatic `json_valid()` CHECK. It behaves the same for this app. MySQL would use a native JSON type.
- **CHECK constraints:** enforced on MariaDB (verified). Since 17 Nov 2026, `CheckConstraints::assertSupported()` checks, before the first migration of every migrate or rollback run:
  - the driver matches the server actually connected to;
  - the server version (MariaDB 10.2.1+, MySQL 8.0.16+);
  - real enforcement, by trying to insert a row that breaks a CHECK on a temporary table.

  Anything else is an error, never a skipped rule.
- **Global sql_mode is not strict** on this XAMPP server. Laravel turns strict mode on for each connection, and a test asserts this. Tools other than Laravel, such as phpMyAdmin, connect without strict mode.
- **Server time zone** is +08:00. The application pins its connection to UTC. Raw SQL clients will see UTC values in DATETIME columns.
- **`RENAME INDEX`** is not available in MariaDB 10.4, so the alignment migration drops and re-creates indexes.
- **Not verified on MySQL 8.** If the project is deployed on MySQL, rerun `php artisan test` against a MySQL `*_test` database.

## 6. Mapping (model, authentication, notifications)

- **Models.** Explicit `$primaryKey` on every model: `user_id`, `proposal_id`, `review_id`, `announcement_id`, `complaint_id` (`$table='e_aduan'`), `request_id`, `program_id`, `registration_id`, `attachment_id`, `notification_id` (string UUID, not incrementing) and `log_id` (`$table='audit_logs'`).
- **Timestamps:**
  - Created-at only: `ProposalReview` and `UserNotification`.
  - No automatic timestamps: `Attachment` (`uploaded_at`) and `AuditLog` (`timestamp`).
  - Reviews, attachments and audit logs are **append-only**: the model refuses update and delete. This is an application rule, not a database rule; see section 10.
- **Casts:**
  - Enum casts on the new models (`ProposalStatus`, `ReviewDecision`, …).
  - Decimals, dates and datetimes cast to their types.
  - JSON columns cast to arrays.
  - `password_hash` uses the `hashed` cast.
  - `password_hash`, `remember_token`, `storage_path` and `file_path` are hidden from serialisation.
- **Enums:** `app/Enums/*` hold values identical to the SQL ENUMs. The `User` model keeps string constants, because Journey 1 code uses them widely, but they are backed by the `UserRole` and `AccountStatus` enums.
- **Authentication:**
  - `User::$authPasswordName = 'password_hash'`.
  - The login form keeps the field name `password`.
  - The single login field accepts a normalised email or a matric number, never a name.
  - Emails are lower-cased and trimmed. An empty matric number is stored as NULL.
  - Public registration always creates a `pending` account. A requested "MPP Administrator" grants nothing until the Owner approves it.
  - Approval sets `verified_by` and `verified_at`. The bootstrap owner keeps both NULL.
  - `remember_token` exists, but the UI offers no "remember me" option.
- **Notifications:** custom `NotificationService` and `UserNotification` model writing the blueprint `notifications` table.
  - Event types are allowlisted (`proposal_decided`, …).
  - `data` is limited to the keys `event`, `entity_type`, `entity_id`, `submission_version` and `status`.
  - Rows are written in the same transaction as the business change.
  - Marking read and unread is recipient-only.
  - Laravel's `Notifiable` trait and stock notification table are **not** used.
  - Email is not enabled. If added, it must be sent after commit.
- **Audit:**
  - `AuditLogger` uses target aliases (`user`, `proposal`, `e_aduan`, …) and an allowlist of detail keys.
  - Reasons are reason codes (`duplicate`, `invalid`, …), never free text. No passwords or complaint text are stored.
  - The actor is NULL only for genuine system events, such as the setup command.
- **Policies:**
  - `ProposalPolicy`, `EAduanPolicy`, `LetterheadRequestPolicy` and `AttachmentPolicy` (an attachment is readable exactly when its parent is), plus `VolunteerProgramPolicy` and `AnnouncementPolicy`.
  - The System Owner has **no** access to proposal, complaint or letterhead content.
  - Account state checks are separate from role checks: every service re-reads the actor and requires `active`.
- **Transaction services:**
  - `ProposalService`: submit, startReview, decide, resubmit.
  - `VolunteerService`: register, updateSlots.
  - `LetterheadService`: request, issue, reject.
  - `EAduanService`: submit, updateStatus.
  - `AccountService`: verification, status changes and role changes.
  - Each one locks rows `FOR UPDATE`, checks the expected status or version, and writes the business change, audit and notification together.
- **Files:** `AttachmentService`.
  1. Checks the MIME type from the file contents.
  2. Enforces size and count limits.
  3. Writes the file to private storage under a random server-generated path before taking any lock.
  4. Records the metadata inside the transaction.
  5. Deletes the new file if the transaction fails.

  Downloads only go through `/files/{attachment}` and `/letterheads/{id}/pdf`. Both are policy-checked and audited.

## 7. Implemented and tested, compared with proposed work

**Implemented and tested:** everything in sections 3, 4 and 6.

**Not built (outside this phase, as instructed):**
- The user-facing screens for proposals, letterheads, announcements, volunteers and E-Aduan. The services, policies and download routes are ready for them.
- An announcement publish service. The feed rule is tested on the model.
- An orphan-file reconciliation task. The blueprint mentions it as a crash-safety measure, and it has not been written.
- Email delivery.

## 8. Deviations and unresolved decisions

**Deviations from earlier work (applied with your answers):**
- `portal_id` was removed. Admins and the owner sign in with email.
- Audit target `users` was renamed to `user`, and existing audit times were converted to UTC.
- The demo password was removed from code. `DemoSeeder` now needs `DEMO_SEED_PASSWORD` in `.env`.
- **17 Nov 2026, after the third-party review:** `announcements.revision` and `e_aduan.revision` were added (`INT UNSIGNED NOT NULL DEFAULT 1`), with CHECKs `ck_announcements_revision` and `ck_aduan_revision` (`revision >= 1`).
  - These are **not** in `schema.mysql.sql`. They were added by a new forward migration, `2026_11_18_000100`, to prevent lost updates (section 9, finding 3).
  - The blueprint should be updated to match if it is kept as the reference.
- **17 Nov 2026, feature requests decided by the researcher:** forward migration `2026_11_18_000200` adds:
  - `attachments.entity_type` values `volunteer_program`, `announcement` and `proposal_review` (posters and approval documents);
  - `volunteer_programs.poster_attachment_id` (FK `fk_programs_poster`), `group_link` (WhatsApp invite link) and `registered_message`;
  - `announcements.poster_attachment_id` (FK `fk_announcements_poster`).
  - Attachment rows stay append-only: replacing or removing a poster only moves the pointer, and the old file and row are kept. The approval document is linked to the approving `proposal_reviews` row, which itself never changes.
  - No existing data changes. The rollback refuses while any attachment of the new types exists. No runtime grant change is needed.
  - Tests: `PostersCancellationAndApprovalDocumentTest` (18 tests). The dev database was backed up first (`mpp-runtime/backups/dev-before-posters-2026-11-17.sql`), then migrated.
- **18 Nov 2026, e-mail verification decided by the researcher:** forward migration `2026_11_18_000300` adds `users.email_verified_at` (DATETIME, nullable): when the holder opened the confirmation link. It is separate from `verified_by`/`verified_at`, which record the System Owner's approval.
  - Every account that existed before the migration is set to its `created_at`, so nobody already using the portal is locked out. New registrations start as NULL.
  - Forgot password uses Laravel's existing `password_reset_tokens` table (no schema change). Tokens are stored hashed and are deleted when used.
  - The rollback refuses once any account has a verification state recorded after the migration. The runtime account already has table-level rights on `users` and `password_reset_tokens`, so no grant change is needed.
  - Tests: `PasswordResetAndEmailVerificationTest` (15 tests). The dev database was backed up first (`mpp-runtime/backups/dev-before-email-verification-2026-11-18.sql`), then migrated.
- **19 Nov 2026, student account deletion decided by the researcher:** forward migration `2026_11_19_000100` adds `users.closed_at` (DATETIME, nullable): when a student deleted their own account.
  - Deleting never removes the `users` row. It anonymises it (name "Deleted student", placeholder matric and e-mail as for an Owner release, random password), sets status `suspended` and `closed_at`, so every foreign key from proposals, reports, registrations, attachments, notifications and audit logs stays valid.
  - Upcoming `volunteer_registrations` of that student are set to `cancelled`; nothing else changes.
- **19 Nov 2026, student faculty and profile editing decided by the researcher:** forward migration `2026_11_19_000200` adds `users.faculty` (VARCHAR(10), nullable, after `matric_no`): a code from `App\Support\Faculty` (FPQS, FSU, FKP, FEM, FST, FPSK, FPBU, FPg, FKAB, DQ, TAMHIDI).
  - Required for new student registrations, optional for MPP Administrator requests, NULL for the System Owner. The allowed codes are checked in the application, not by a database ENUM, so the list can change without a migration.
  - Existing rows were not backfilled (no faculty is guessed); a student with NULL faculty is asked to choose one at the next sign-in. `down()` refuses while any faculty is recorded.
- **19 Nov 2026, full student biodata decided by the researcher:** forward migration `2026_11_19_000300` adds `users.phone_no` (VARCHAR(20), nullable, normalised Malaysian mobile number such as 0123456789) and `users.profile_photo_path` (VARCHAR(255), nullable, a server-generated path on the private disk under `avatar/`).
  - Phone is required for new student registrations (application rule); existing students add it at the next sign-in. The picture is optional and is not an `attachments` row: it belongs to the person, not to a record, so it is replaced and deleted with the profile.
  - When a student deletes their account both columns are set to NULL and the picture file is removed. `down()` refuses while any phone number or picture is recorded.
- **20 Nov 2026, appearance choice decided by the researcher:** forward migration `2026_11_20_000100` adds `users.theme_preference` (VARCHAR(10), nullable): `light` or `dark`; NULL means "same as my device", which every existing account keeps, so nothing is guessed. It is a display preference only and is not audited. `down()` refuses while any account has chosen light or dark.
  - **21 Nov 2026:** "Same as my device" was removed from Settings (decision 24). No schema change: NULL in `users.theme_preference` now means Light.
- **20 Nov 2026, proposal phases decided by the researcher:** forward migration `2026_11_20_000200` creates `proposal_phases` (`phase_id`, `name` VARCHAR(100) unique, `created_by` nullable FK to `users`, timestamps) with the rows Phase 1, Phase 2 and Phase 3, and adds `proposals.phase_id` (nullable FK `fk_proposals_phase`, ON DELETE RESTRICT, index `ix_proposals_phase`).
  - Existing proposals keep `phase_id` NULL (not in a phase); nothing is guessed. Administrators add further phases in the portal.
  - `ConcurrencyTest` keeps `proposal_phases` when it truncates, as it keeps `migrations`, because the three rows come from the migration.
  - `down()` refuses while any proposal is in a phase or any phase was added by an administrator.
- **20 Nov 2026, phases become submission windows (decided by the researcher):** forward migration `2026_11_20_000300` adds `proposal_phases.starts_on` (DATE, nullable), `ends_on` (DATE, nullable) and `mode` (ENUM `auto`, `open`, `closed`, default `auto`).
  - A phase is open when `mode` is `open`, or when `mode` is `auto` and today (Malaysia time) is between `starts_on` and `ends_on`; `closed` is never open. Phase 1-3 keep NULL dates and stay closed until edited; nothing is guessed.
  - **Superseded 20 Nov 2026 (decided by the researcher):** forward migration `2026_11_20_000400` moves every proposal whose `phase_id` is NULL to the first phase (`MIN(phase_id)`, Phase 1) without changing its other columns (`updated_at` is kept as it was) and makes `proposals.phase_id` NOT NULL, so "not in a phase" no longer exists. `down()` only makes the column nullable again; which proposals were moved is not recorded, so the move cannot be undone.
- **20 Nov 2026, account lockout decided by the researcher:** forward migration `2026_11_20_000500` adds `users.failed_login_attempts` (TINYINT UNSIGNED, default 0): wrong passwords in a row. A correct sign-in sets it to 0; at 3 the account is locked until a password reset sets it to 0. Existing accounts start at 0. `down()` refuses while any account is locked.
- **20 Nov 2026, calendar decided by the researcher:** forward migration `2026_11_20_000600` adds `announcements.event_date` (DATE, nullable, index `ix_announcements_event_date`): the optional day of the event an announcement is about, used by the calendar. Existing announcements keep NULL. `down()` refuses while any announcement has an event date. Volunteer programs already had `event_date`; no change.
  - The runtime account now needs UPDATE on `proposal_phases` (see `deploy/runtime-grants.sql`); phases are still never deleted. `down()` refuses while any phase has dates or a non-default mode.
  - The rollback refuses once any account has been deleted this way. No runtime grant change is needed (table-level rights on `users`).
  - Tests: `StudentAccountDeletionTest` (6 tests). The dev database was backed up first (`mpp-runtime/backups/dev-before-account-deletion-2026-11-19.sql`), then migrated.
- **23 Nov 2026, official forms and templates decided by the researcher (decision 29):** forward migration `2026_11_23_000100` creates `template_documents`: the Word documents students download (proposal forms MPP01-03, proposal formats and guides, and the general and sponsorship letterhead templates).
  - Columns: `category` (enum `proposal_form`, `proposal_guide`, `letterhead_general`, `letterhead_sponsorship`), `title`, `file_name`, `storage_path` (unique, private disk), `mime_type`, `file_size`, `sort_order`, `status` (enum `active`, `hidden`, `replaced`), `previous_id` (self-reference to the replaced version), `uploaded_by` (FK users), timestamps. Index `ix_template_documents_listing (category, status, sort_order)`.
  - CHECK constraints `ck_template_documents_size` (`file_size > 0`) and `ck_template_documents_title` (non-blank title); `SchemaConstraintsTest` now lists 18 constraints.
  - Nothing is deleted: replacing a document marks the old row `replaced` and the new row points back to it; hiding only withdraws it from students. The runtime account gets SELECT, INSERT, UPDATE and no DELETE (`deploy/runtime-grants.sql`).
  - Files are `.docx` only, checked from their contents (`config/portal.php`, `uploads.template_document`). `portal:prune-temporary` now also scans `template_document/` and keeps every file a row references, including replaced and hidden versions.
  - `down()` refuses while the table holds any row.
  - Tests: `TemplateDocumentsTest` (10 tests). The dev database was backed up first (see below for the 24 Nov change) (`mpp-runtime/backups/dev-mpp_usim_portal-before-template-documents-20261123-132555.sql`), then migrated. Staging is not migrated yet.
- **24 Nov 2026, MPP e-mails to students decided by the researcher (decision 30):**
  - Migration `2026_11_24_000100` adds `users.broadcast_emails` (BOOLEAN, default 1): whether a student receives the announcement and volunteer e-mails the MPP sends. `down()` refuses while any account has turned them off.
  - Migration `2026_11_24_000200` creates `email_broadcasts` (one row per send: `entity_type` announcement or volunteer_program, `entity_id`, `status` scheduled/sending/sent/cancelled, `scheduled_at`, `recipients_total`, `sent_count`, `failed_count`, start/finish/cancel times, `cancel_reason`, `created_by`, `cancelled_by`) and `email_broadcast_recipients` (one row per student taken when the send starts: `status` pending/queued/sent/failed/skipped, `queued_at` for the daily cap, `sent_at`; unique per send and student).
  - CHECK constraints `ck_broadcasts_counts` and `ck_broadcasts_cancel_pair` (cancelled exactly when `cancelled_at` is set); `SchemaConstraintsTest` now lists 20. The (entity_type, entity_id) item is application-enforced, like attachments.
  - The runtime account gets SELECT, INSERT, UPDATE on both tables and no DELETE: they are the record of what was sent to whom.
  - `down()` refuses while either table holds rows.
  - Tests: `EmailBroadcastTest` (11 tests). The dev database was backed up first (`mpp-runtime/backups/dev-mpp_usim_portal-before-email-broadcasts-*.sql`), then migrated. Staging is not migrated yet.

**Kept from earlier decisions:**
- Admin sign-up stays as a pending request.
- An explicit, audited owner action can move rejected → active.
- Owner role changes between student and admin stay.

**Still open (need your or your supervisor's input):**
1. **Upload limits** in `config/portal.php`: **confirmed as-is on 16 Nov 2026**:
   - proposal: PDF/DOCX, 10 MB, 1 file
   - E-Aduan: JPG/PNG/PDF, 5 MB, 3 files
   - letterhead support: 2 files
   - issued letter: PDF, 10 MB
2. **Letterhead PDF: decided 16 Nov 2026, uploaded by the administrator.** The admin prepares the official letter outside the portal and uploads the PDF when issuing (`LetterheadService::issue()`). No template generation is built.
3. **Retention: decided 16 Nov 2026, 1 week maximum for temporary data only.**
   - `php artisan portal:prune-temporary` (scheduled daily at 03:00 Kuala Lumpur time; `--dry-run` previews) deletes items older than 7 days:
     - read notifications
     - expired sessions
     - orphaned upload files that no record references
   - Proposals, reviews, reports, letterheads, registrations, accounts, audit logs, unread notifications and every referenced file are kept.
   - Tested in `RetentionTest`.
   - The schedule only runs while the Laravel scheduler runs: `php artisan schedule:work` during development, or a Windows Task / cron calling `php artisan schedule:run` every minute on the server.
4. **Reason codes: decided 16 Nov 2026.** Separate lists, stored in audit metadata only and not shown to students. E-Aduan closing without resolving: `duplicate`, `invalid`, `out_of_scope`, `other`. Letterhead rejection: `incomplete`, `not_eligible`, `insufficient_time`, `duplicate`, `other`. A code from the other module is refused.
5. **MySQL 8:** if deployment uses MySQL instead of MariaDB, the test suite must be rerun there.
6. **Disposable databases** `mpp_usim_portal_verify` and `mpp_usim_portal_spec` are left in place for inspection and can be dropped. `mpp_usim_portal_test` is used by `php artisan test`.
7. **Backup:** the dev database backup taken before migrating is in the session scratchpad (temporary). Copy it somewhere permanent if you want to keep it.

## 9. Third-party database review (17 Nov 2026)

The review baseline was commit `c34fbb1`. The latest code (`a3f8f74`) was inspected first: **none of the five findings had already been fixed**.

Every item below is **implemented and verified** unless it is marked as a limitation.

| # | Finding | Status | What changed | Verified by |
|---|---|---|---|---|
| 1 | Test-database check ran after `parent::setUp()`, when Laravel had already rebuilt or truncated the database | **Fixed** | `Tests\Support\TestDatabaseGuard`, called from `TestCase::refreshApplication()`: after the app exists, before any database trait. It checks three things: config cache (refused outright); the connection's real database after `DB_URL` parsing; and `SELECT DATABASE()`. `ConcurrencyTest::tearDown` only truncates after the check passed, and `tests/Concurrency/worker.php` uses the same check | `TestDatabaseGuardTest`: runs PHPUnit in a separate process against throwaway probe databases with a canary table. Wrong name, a `DB_URL` override and a cached config are each refused with the canary intact; a correct `*_test` database still works. **Mutation check:** with the old check position, the probe migrated first and the canary was destroyed |
| 2 | Users-migration rollback narrows columns and drops data | **Fixed** | `RollbackPreflight`, which refuses **before** any DDL with a clear reason. Users migration: refuses on NULL surnames, names over 100 characters, matric numbers over 20, verification records, remember-me tokens, or dates outside the TIMESTAMP range. **Also fixed, not in the review:** the audit-log migration (columns narrow 100 → 64), and every create-table rollback, which now refuses to drop a table holding rows | `MigrationRollbackSafetyTest` (6 tests: schema and rows unchanged after a refusal); end-to-end run on a throwaway database (section 11) |
| 3 | Lost updates: announcements compared `updated_at` (one-second precision); E-Aduan compared status only | **Fixed** | New forward migration `2026_11_18_000100`: `revision` counters plus CHECKs. Edit forms send `expected_revision` (keeping the original value after a validation error). Services compare it under the existing row lock, keep the existing role and state checks, and add 1 only when a change is actually saved. A refused submission writes no audit entry and no notification; the message says another administrator changed the record | `LostUpdateTest` (same frozen second; older E-Aduan form after a priority-only change; validation redisplay; revision rules); `ConcurrencyTest` (two real processes edit one announcement at the same instant: 1 ok, 1 stale, 1 audit row). **Mutation check:** removing the E-Aduan revision comparison makes the test fail |
| 4 | Engine check looked only at the driver name | **Fixed** | `CheckConstraints::assertSupported()` checks that the driver matches the server, the minimum version, and real CHECK enforcement (temporary-table probe). It runs on `MigrationsStarted`, so before the first migration of every migrate or rollback run | `CheckConstraintsSupportTest` (10 version/driver cases); `DatabaseCapabilityTest` (the real server passes; a faked old version stops the run at `MigrationsStarted`); `SchemaConstraintsTest` (the engine rejects invalid rows, including revision 0) |
| 5 | Integrity boundaries not documented | **Fixed (documentation)** | Section 10 | — |

**Engine actually tested: MariaDB 10.4.32** (`SELECT VERSION()` = `10.4.32-MariaDB`, XAMPP on Windows 11).
- **MySQL:** 8.0.16+ passes the capability gate but has **not** been tested. `SchemaConstraintsTest` deliberately asserts MariaDB.
- **Old servers:** no older server was available, so the "unsupported version" path was proven with a faked version through the real `MigrationsStarted` listener, not with an old server.

**Test results (17 Nov 2026):**
- `php artisan test`: **206 passed, 1,427 assertions**. Evidence: `docs/testing/evidence/A2_phpunit-results_2026-11-17.xml`.
- Live checks: 10/10.
- S1–S10 security checks on the migrated perf database: 44/44. Evidence: `..._2026-11-17` files.

**Dev database:**
- Backed up first to `mpp-usim-portal/storage/backups/` (git-ignored).
- Then `php artisan migrate`, which ran only the new forward migration.
- Row counts are unchanged (5 users, 3 announcements, 1 E-Aduan report), and existing rows start at revision 1.

## 10. Integrity boundaries (what the database does and does not guarantee)

- **Polymorphic attachment parents are application-enforced.**
  - `attachments.entity_type`/`entity_id` have **no physical foreign key**, because one column cannot reference three tables.
  - `AttachmentService` and the morph map check that the parent exists and is the right type (tested in `EAduanPrivacyTest`).
  - A raw `INSERT` or a `DELETE` of a parent made outside the services can leave an attachment row pointing at nothing. The services never delete parents; business records are kept.
- **Append-only applies to models, not to the database.**
  - `ProposalReview`, `Attachment` and `AuditLog` refuse `update`/`delete` through Eloquent model events.
  - These events do **not** run for query-builder bulk statements (`DB::table(...)->update()`), raw SQL, phpMyAdmin or any other client, so someone with database access can still change or delete these rows.
  - Database triggers or separate privileges would be needed to enforce append-only physically. That is not implemented here, as the review asked.
- **Database privileges in production (proposed, not implemented here):**
  - The web application's runtime account should have only `SELECT, INSERT, UPDATE, DELETE` on the portal schema.
  - A separate migration account holds the DDL rights (`CREATE, ALTER, DROP, INDEX, REFERENCES`) and is used only when deploying.
  - Never run the app as `root`. The XAMPP development setup uses `root` with no password and is **not** a production configuration.
  - Restricting `UPDATE`/`DELETE` on `audit_logs`, `proposal_reviews` and `attachments` for the runtime account would be the database-level complement to the model rule.

## 11. Rollback and recovery

- **A rollback is not a backup.** Several migrations cannot be reversed without losing information.
  - `align_users` removed `portal_id` values and converted timestamps.
  - `align_audit_logs` replaced NULL targets with `system`.
  - A full rollback of `align_users` would discard verification records.
- **Rollbacks refuse rather than lose data (since 17 Nov 2026).** A lossy `down()` checks first and refuses with the reason, before any DDL, so a refused step leaves its schema unchanged. MariaDB and MySQL cannot roll back DDL, which is why the check comes first.
- **Multi-step rollbacks.** `migrate:rollback` runs newest-first, so steps before the refusal may already have run. They run only when nothing would be lost (for example, dropping **empty** tables).
- **End-to-end run (17 Nov 2026, throwaway `mpp_usim_portal_rollback_test`):**
  1. A full rollback and re-migrate on an empty database: all DONE.
  2. With one user without a surname: the empty tables were dropped, then `align_users` **refused**.
  3. Afterwards: the user row was intact, `verified_by`/`remember_token` and `ck_users_verification_pair` were still present, and the database was dropped.
- **Recovery procedure:**
  1. Before every migration on a database that matters, take a backup: `mysqldump --single-transaction --routines <db> > backup.sql`.
  2. To undo a change, prefer a **new forward migration** that corrects the schema while keeping the data.
  3. If data must be returned to a previous state, restore the backup into a new database, check it, then switch the application over.
  4. Never use `migrate:fresh`, `reset` or `db:wipe` on the development or production database. These are for disposable `*_test` databases only.
- **The revision migration (`2026_11_18_000100`):** its rollback drops only the two counters; no business data is lost. The application would then lose its lost-update protection, so roll it back only together with the matching code.
