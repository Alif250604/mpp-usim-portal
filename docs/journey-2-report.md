# Journey 2 report: event proposal and revision

> **Current results (17 Nov 2026, commit `7e0e890`):** 241 tests, 1,645 assertions, 0 failures, on PHP 8.4.27 + MariaDB 11.4.13 and on PHP 8.2.12 + MariaDB 10.4.32. See [release-readiness-2026-11-17.md](release-readiness-2026-11-17.md). Test totals elsewhere in this document are historical: each was correct on the date and commit where it appears.

Date: 16 November 2026. Built on the database foundation and `ProposalService`; the screens never write models directly.

## Scenes implemented

| Scene | Screen | Screenshot (`docs/screenshots/journey-2/`) |
|---|---|---|
| PROP-01 | My event proposals: list, empty state, mobile rows | `PROP-01_my-proposals_empty.jpg`, `PROP-01_my-proposals_mobile.jpg` |
| PROP-02 | Submit event proposal: title, category, budget, date, venue, description, Kertas Kerja | `PROP-02_validation-errors.jpg`, `PROP-02_submit-form-ready.jpg`, `PROP-02_submitted-pending.jpg` |
| PROP-03 | Admin: dashboard count, queue with status filters, review page (applicant, details, download, history), Start review, decision with comment | `PROP-03_admin-dashboard-awaiting.jpg`, `PROP-03_admin-queue.jpg`, `PROP-03_review-page.jpg`, `PROP-03_TC08_comment-required_under-review.jpg`, `PROP-03_revision-requested-saved.jpg`, `PROP-03_admin-queue-resubmission-v2.jpg` |
| PROP-04 | Proposal status: revision request with the administrator comment and "Edit and resubmit" | `PROP-04_student-sees-revision-request.jpg` |
| PROP-05 | Revise proposal: comment stays visible, fields prefilled, optional new file | `PROP-05_revise-form.jpg`, `PROP-05_resubmitted-v2-pending.jpg` |
| PROP-06 | Outcome: Approved/Rejected, review history for each version | `PROP-06_approved-outcome-with-history.jpg` |

The full flow was walked in the browser on the dev database with synthetic demo accounts:

1. The student submitted.
2. The admin started review, tried to request a revision without a comment (refused), then requested it with a comment.
3. The student saw the request, revised it and resubmitted (version 2).
4. The admin approved version 2.
5. The student saw Approved with both decisions in the history.

## Error and alternate paths

| Path | Result |
|---|---|
| Invalid or missing fields, event less than 14 days away, negative budget | Errors appear beside the fields; safe values are kept; nothing is created. A note explains that the file must be chosen again |
| Unsupported, oversized or renamed executable file (TC-06) | Field error ("Invalid file type…" / "File too large…"); nothing is saved |
| Revision or rejection without a comment (TC-08) | Refused; status is unchanged |
| Direct approval from Pending | Allowed (TC-07) |
| Rejection | Shown as Rejected with the reason; never treated as a revision request |
| Another student opens, revises or downloads (TC-15) | 403, without revealing content |
| Decision made on an outdated page (another admin decided first) | Refused with "decided by someone else…"; no second decision |
| Student tries to edit while Pending/Approved/Rejected | Sent back to the status page |
| Owner tries to open or review proposals | 403 (the owner has no proposal access) |
| Script typed in the title | Shown as plain text |

## Decisions applied

- **Under Review trigger:** an explicit **Start review** button on the admin page (the blueprint's definition). Opening a page never changes status. An admin may also decide directly from Pending.
- **Resubmission file:** the student may upload a corrected Kertas Kerja, or leave the field empty to keep the current one. A kept file is stored as an **immutable copy** under a new path, so version 1's file and review snapshot are untouched.
- **Approved** means "the decision recorded by this portal" (wording shown to the student); no other approval authority is implied.

## Validation

- `php artisan test`: **115 passed (555 assertions)** on the disposable MariaDB test database.
  - The 12 new tests in `ProposalJourneyTest` cover TC-05, TC-06, TC-07, TC-08, TC-09, TC-15, role boundaries, the stale decision, "opening never changes status" and XSS.
  - All earlier tests still pass.
- Fixed after the browser check:
  - small files showed "0 KB"; they now read "less than 1 KB"
  - the active filter tab was Bootstrap blue; it is now MPP navy

## Unresolved or provisional

1. **Proposal categories: confirmed 16 Nov 2026.** Academic, Community Service, Sports, Religious, Cultural, Entrepreneurship, Leadership, Welfare, Other (`config/portal.php` → `proposal_categories`).
2. **Minimum notice: confirmed 16 Nov 2026, 14 days.**
   - The event date must be at least 14 campus days (Kuala Lumpur) after the day of submission or resubmission.
   - The form shows the earliest allowed date and sets it as the date picker's minimum, and the server enforces it.
   - Tested around midnight in Kuala Lumpur.
   - Setting: `proposal_min_notice_days`.
3. **Notifications:** status-change notifications are stored for the student and admins, but the notification list screen is Journey 8. For now the student home shows a banner when a revision is requested.
