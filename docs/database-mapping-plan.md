# Database mapping and migration plan

Date: 16 November 2026. This document comes before any schema change. It follows `MPP_USIM_Database_Design/START_HERE_Database_Blueprint.md`, `schema.mysql.sql` and `Data_Dictionary.md`.

## 1. Environment actually found

| Item | Found | Blueprint expectation | Consequence |
|---|---|---|---|
| Framework | Laravel 12.72.0, PHP 8.2.12 | Version not fixed | Uses the native `authPasswordName` support and `->change()` without DBAL |
| Engine | **MariaDB 10.4.32** (XAMPP), not MySQL | MySQL 8.0.16+ | Must be verified separately on MariaDB, as the blueprint warns. MySQL is not tested here |
| CHECK enforcement | Enforced: a probe table rejected a failing insert with error 4025 | Required | All blueprint CHECK constraints can be applied |
| Global sql_mode | `NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION` (**not strict**) | Strict | Laravel's connection sets strict mode per session (`strict => true`). This is kept and covered by a test |
| Server time zone | SYSTEM (Asia/Singapore, +08:00) | UTC for DATETIME | The connection time zone is pinned to `+00:00` and `app.timezone` becomes UTC. Times are shown in Asia/Kuala_Lumpur |
| Isolation | REPEATABLE-READ, lock wait 50 s | Locking reads | Services use `lockForUpdate()` (a current read), not plain snapshot reads |
| JSON type | MariaDB JSON = LONGTEXT + `json_valid` check | Native JSON | Behaves the same for this app. Recorded as an engine difference |

## 2. Existing schema compared with the blueprint

Only the Journey 1 tables exist: `users`, `audit_logs`, plus framework tables (`sessions`, `cache`, `jobs`, `password_reset_tokens`). The database contains **synthetic demo data only** (5 users, 3 audit rows).

### users

| Column | Now | Blueprint | Planned non-destructive change |
|---|---|---|---|
| first_name | VARCHAR(100) NOT NULL | VARCHAR(150) NOT NULL | Widen |
| last_name | VARCHAR(100) NOT NULL | VARCHAR(150) NULL | Widen, allow NULL |
| matric_no | VARCHAR(20) NULL UNIQUE | VARCHAR(30) NULL UNIQUE | Widen (the 7-digit rule stays in validation) |
| portal_id | VARCHAR(20) NULL UNIQUE | *(not in blueprint)* | **Conflict A**, see below |
| email | VARCHAR(255) | VARCHAR(254) | Narrow (all existing values are well under 254) |
| password_hash | VARCHAR(255) | same | none |
| remember_token | absent | VARCHAR(100) NULL | Add. The "remember me" option stays switched off in the UI |
| role | ENUM, no default | ENUM DEFAULT 'student' | Add the default |
| status | ENUM DEFAULT 'pending' | same | none |
| verified_by / verified_at | absent | FK users, NULL pair + CHECK | Add. Fill in from existing `account_approved` audit rows |
| created_at / updated_at | TIMESTAMP NULL | DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP (+ON UPDATE) | Convert under session time zone +00:00 so values become UTC |
| indexes | (status, role) | ix_users_verification (status, role, created_at) | Replace the index |
| checks | none | ck_users_student_matric, ck_users_verification_pair | Add (existing rows already satisfy them) |

### audit_logs

| Column | Now | Blueprint | Planned change |
|---|---|---|---|
| user_id FK | ON DELETE SET NULL | ON DELETE RESTRICT | Re-create the foreign key |
| action_performed | VARCHAR(64) | VARCHAR(100) | Widen |
| target_entity | VARCHAR(64) NULL, values like `users` | VARCHAR(100) **NOT NULL**, values like `proposal` | Widen, make NOT NULL, rename the existing value `users` to `user` |
| timestamp | DATETIME holding local +08:00 values | DATETIME **UTC** | Convert existing rows with `CONVERT_TZ(..., '+08:00', '+00:00')` |
| indexes | (target_entity,target_id), (timestamp) | ix_audit_actor_time, ix_audit_target_time, ix_audit_time | Replace |

### Nine new tables

`proposals`, `proposal_reviews`, `announcements`, `e_aduan`, `letterhead_requests`, `volunteer_programs`, `volunteer_registrations`, `attachments` and `notifications` will be created exactly as in `schema.mysql.sql`, including names, types, signedness, NULL rules, defaults, keys, foreign keys and checks.

## 3. Rules followed for safety

- No `migrate:fresh`, reset, drop, truncate or `--force` reset against `mpp_usim_portal`. Changes are new forward migrations, each with a `down()`.
- Verification runs on new disposable databases: `mpp_usim_portal_test` (automated tests on the real engine) and `mpp_usim_portal_verify` (migrate from empty, then roll back and re-run).
- `mpp_usim_portal` gets only `php artisan migrate` (forward), and only after `verify` passes.

## 4. Conflicts between the blueprint and earlier decisions

**A. Admin login identifier.** You chose a generated portal ID (ADM0001) for administrators. The blueprint recommends that one login field accept *email or matric number*, and has no `portal_id` column.

**B. Administrator registration.** Today the public form can request "MPP Administrator", which stores `role=admin, status=pending`. The blueprint says "public input must not … assign privileged roles", and an admin request "remains pending until the owner confirms appointment and assigns admin".

**C. Rejected → Active.** Manage users currently lets the owner reactivate a rejected account. The blueprint says "no automatic rejected-to-active shortcut", but allows an explicit owner decision. The current action is explicit and audited, so the plan keeps it unless you object.

**D. Committed default passwords.** `UserFactory` (`'password'`) and `DemoSeeder::PASSWORD` violate "no committed default password". The plan: the factory generates a random password per run (tests set their own), and the demo seeder reads `DEMO_SEED_PASSWORD` from `.env`, refusing to run without it.
