# Database implementation report

Date: 16 November 2026. Covers the handoff in `MPP_USIM_Database_Design/Claude_Implementation_Prompt.md`. The plan and the mapping of the old schema to the new one are in [database-mapping-plan.md](database-mapping-plan.md).

## 1. Summary

- **Engine:** MariaDB 10.4.32 (XAMPP), **not MySQL**. Everything below was verified on MariaDB only.
- **Schema:** the Laravel migrations produce the blueprint schema exactly. Checked automatically against `schema.mysql.sql` loaded into a separate throwaway database:
  - 107/107 columns
  - 38/38 indexes
  - 14/14 foreign keys (all RESTRICT)
  - 14/14 CHECK constraints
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
| Rollback, then re-run | `php artisan migrate:rollback --step=11`, then `migrate` | All DONE |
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
- **CHECK constraints:** enforced on MariaDB (verified). `CheckConstraints` throws on any other engine instead of silently skipping a rule.
- **Global sql_mode is not strict** on this XAMPP server. Laravel turns strict mode on for each connection, and a test asserts this. Tools other than Laravel, such as phpMyAdmin, connect without strict mode.
- **Server time zone** is +08:00. The application pins its connection to UTC. Raw SQL clients will see UTC values in DATETIME columns.
- **`RENAME INDEX`** is not available in MariaDB 10.4, so the alignment migration drops and re-creates indexes.
- **Not verified on MySQL 8.** If the project is deployed on MySQL, rerun `php artisan test` against a MySQL `*_test` database.

## 6. Mapping (model, authentication, notifications)

- **Models.** Explicit `$primaryKey` on every model: `user_id`, `proposal_id`, `review_id`, `announcement_id`, `complaint_id` (`$table='e_aduan'`), `request_id`, `program_id`, `registration_id`, `attachment_id`, `notification_id` (string UUID, not incrementing) and `log_id` (`$table='audit_logs'`).
- **Timestamps:**
  - Created-at only: `ProposalReview` and `UserNotification`.
  - No automatic timestamps: `Attachment` (`uploaded_at`) and `AuditLog` (`timestamp`).
  - Reviews, attachments and audit logs are **append-only**: the model refuses update and delete.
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
