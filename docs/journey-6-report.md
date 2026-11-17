# Journey 6 report: submit and track E-Aduan

> **Current results (17 Nov 2026, commit `7e0e890`):** 241 tests, 1,645 assertions, 0 failures, on PHP 8.4.27 + MariaDB 11.4.13 and on PHP 8.2.12 + MariaDB 10.4.32. See [release-readiness-2026-11-17.md](release-readiness-2026-11-17.md). Test totals elsewhere in this document are historical: each was correct on the date and commit where it appears.

Date: 16 November 2026. Built on `EAduanService` and `EAduanPolicy`. Reports are **private**: only the submitting student and active MPP administrators can read them. The System Owner cannot.

## Scenes implemented

| Scene | Screen | Screenshot (`docs/screenshots/journey-6/`) |
|---|---|---|
| ADU-01 | My E-Aduan reports: own reports only, with status; empty state | `ADU-01_my-reports-closed.png` |
| ADU-02 | Submit new E-Aduan: title, category, optional location, description, optional evidence (up to 3 JPG/PNG/PDF) | `ADU-02_submit-form.png` |
| ADU-03 | Report received: "Submission recorded", the saved content, privacy note | `ADU-03_report-received.png` |
| ADU-04 | Admin queue (Active / Open / In Progress / Resolved / Closed; by priority, then oldest) and review page: issue, evidence, priority, status, close reason | `ADU-04_admin-queue.png`, `ADU-04_review-page.png`, `ADU-04_updated-in-progress-high.png` |
| ADU-05 | Report details while in progress: "There is no need to submit it again" | `ADU-05_student-sees-in-progress.png` |
| ADU-06 | Outcome: Resolved or Closed, with the original report kept | `ADU-06_report-outcome-closed.png` |

Walked through on the dev database:

1. Nurul submitted a report with a real JPEG as evidence.
2. The admin tried to close it without a reason and was refused (it stayed Open).
3. The admin set it to In Progress with High priority, and Nurul saw "In progress".
4. The admin marked it Resolved, then Closed, and Nurul saw "Closed" in her list and on the report.
5. Another student (Liyana) got **403** on the report and on the admin page, and the report did not appear in her list.

## Error and alternate paths

| Path | Result |
|---|---|
| Missing title, category or description; description too short | Field errors; nothing saved |
| Evidence of the wrong type or too large, or more than 3 files | Field error; nothing saved |
| Another student opens or guesses the report or evidence URL | 403, content not shown (TC-15) |
| System Owner opens the report, evidence or admin E-Aduan pages | 403. The Owner has no complaint access |
| No reports | Empty state with the Submit E-Aduan action |
| Closing without resolving and without a reason | Refused: "Choose why the report is being closed…" |
| Invalid jump (Open → Resolved) or reopening a Closed report | Refused |
| Priority-only change | Saved; the student is not notified (status unchanged) |
| Two admins update from outdated pages | The second update is refused ("updated by someone else") |
| Script in the report | Shown as plain text; the report text never goes into audit or notifications |

## Decisions applied (from the blueprint and storyboard; no new scope)

- **States:** open → in_progress → resolved → closed, plus open or in_progress → closed **with a reason code** for duplicate or invalid reports. There is no reopening.
- **Priority** defaults to Medium and is set by administrators only.
- **Close reasons** use the confirmed E-Aduan list (`duplicate`, `invalid`, `out_of_scope`, `other`) and are stored **only in the audit log**.
- **Not added, as the storyboard says:** anonymous reports, a reply thread or chat, guaranteed resolution times. Students see status changes on page load. An in-app notification row is also stored; the screen to read notifications comes in Journey 8.

## Validation

- `php artisan test`: **156 passed (880 assertions)** on the disposable MariaDB test database.
- The 9 new tests in `EAduanJourneyTest` cover:
  - TC-13 (submit, admins notified, appears in the admin list)
  - TC-15 (another student and the Owner are blocked from the report and its evidence)
  - field and file validation
  - the full status progression shown to the student
  - close reason required
  - invalid jump and no reopening
  - priority-only change
  - stale update
  - no report text in audit or notifications, and XSS
- The admin menu now has all 8 items (E-Aduan added). Checked at 1280 px: still one line, 64 px tall.

## Decision confirmed on 16 November 2026

- **E-Aduan categories (short list of 5):** Facilities, Safety and security, Student welfare, Feedback and suggestions, Other (`config/portal.php` → `e_aduan_categories`).
- Any other category is refused by the server. A test checks the list (157 tests passing).
- The one existing demo report uses "Safety and security", which is still on the list.
