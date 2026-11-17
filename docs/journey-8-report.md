# Journey 8 report: notifications and accountability

> **Current results (17 Nov 2026, commit `7e0e890`):** 241 tests, 1,645 assertions, 0 failures, on PHP 8.4.27 + MariaDB 11.4.13 and on PHP 8.2.12 + MariaDB 10.4.32. See [release-readiness-2026-11-17.md](release-readiness-2026-11-17.md). Test totals elsewhere in this document are historical: each was correct on the date and commit where it appears.

Date: 16 November 2026. This is the last journey in the storyboard order. It adds the screen for the notifications every earlier journey has been storing, and finishes the audit log.

## Scenes implemented

| Scene | Screen | Screenshot (`docs/screenshots/journey-8/`) |
|---|---|---|
| SUP-01 | Notification list for every role: newest first, module, time, plain-language message, related record title, **Unread / Read** label, Mark all as read, empty state. A bell with an unread count sits in the header | `SUP-01_notification-list-unread.png`, `SUP-01_read-and-unread.png`, `SUP-01_owner-empty-state.png` |
| SUP-02 | Open a notification: marks it read, then goes to the **current** record through its normal permission check (students to their page, admins to the review page) | `SUP-02_opened-goes-to-current-record.png` |
| SUP-03 | Admin audit log: new **Area** filter next to Action; an entry shows actor, time, details and **Open record** when the admin may view it | `SUP-03_admin-audit-filtered-proposals.png`, `SUP-03_admin-audit-entry-open-record.png` |
| SUP-04 | Owner audit entries: account actions with **Open account**; private-module entries (e.g. E-Aduan) show metadata only, with no link | `SUP-04_owner-account-audit-entry.png`, `SUP-04_owner-sees-eaduan-metadata-only.png` |

Walked through on the dev database:

1. Nurul's real notifications from all the earlier journeys appeared (10 unread).
2. Opening "letterhead issued" went to the issued letter, and the bell went from 10 to 9.
3. That item now shows **Read**.
4. The admin filtered the audit log to Event proposals and traced the whole proposal history: submitted, review started, revision requested, resubmitted, approved.
5. The admin opened the approval entry and followed **Open record**.
6. The Owner opened an E-Aduan entry: area and ID only, with no title, no complaint text and no link.
7. The Owner opened an account entry: the person's name and **Open account**.

## Error and alternate paths

| Path | Result |
|---|---|
| No notifications | "You are up to date" |
| Opening someone else's notification ID (or a malformed one) | 404, exactly like a missing one; it stays unread |
| The related record no longer exists or the user lost access (e.g. an admin moved to a student role) | The list shows "Record no longer available" without the title; opening it gives "The record for this notification is no longer available to you." No content is leaked |
| Mark all as read | Affects only the signed-in user's notifications |
| Student opens the audit log | 403 |
| Audit access and private modules | Audit pages never show record content; a link appears only when the viewer's normal policy allows that record |

## Rules applied (storyboard and blueprint)

- **No live push.** New notifications and status changes appear when a page is loaded or refreshed. The page says so.
- **The record is the source of truth.** A notification stores only navigation metadata. Opening it always loads the current record through its policy, never a status or link copied into the notification.
- **Recipient only.** Reading and marking read work only on the user's own notifications.
- **Audit visibility does not widen privacy.** The admin and Owner see the same record pages they could already open; the Owner still has no access to proposals, letterheads or E-Aduan content.
- **Email** is still not sent (not required by these journeys); in-app notifications only.

## Also fixed in this round

- **Audit action names:** all action names now have readable labels (e.g. "E-Aduan report submitted" instead of "E aduan submitted"). Audit targets read as areas, e.g. "Event proposals #1".
- **Notifications in the header:** shown as a bell with a count in the right-hand area rather than as another menu item, so the admin menu still fits on one line (checked at 1280 px: 64 px tall).

## Validation

- `php artisan test`: **166 passed (934 assertions)** on the disposable MariaDB test database.
- The 9 new tests in `NotificationsAndAuditTest` cover:
  - SUP-01: own list only, unread label and badge, empty state
  - SUP-02: marks read and goes to the current record (student and admin)
  - another user's notification gives 404
  - inaccessible record: unavailable state with no content
  - mark all read is recipient-only
  - SUP-03: area filter and "Open record" for the admin
  - SUP-04: the Owner gets metadata only for E-Aduan, and "Open account" for account entries
  - students are refused the audit log

## Unresolved

None for this journey. All storyboard journeys (1–8) are now built.

## E-mail notifications (added 17 Nov 2026)

The thesis lists "an SMTP mail service for e-mail notifications" in the deployment design. The walkthrough on 17 Nov 2026 found that only in-app notifications existed, so e-mail copies were added.

- **What is sent:** one e-mail for every in-app notification, to the same person: administrators for new and resubmitted proposals, letterhead requests and E-Aduan reports; students for decisions, letterhead outcomes, E-Aduan updates and volunteer registrations; new users when their account is approved.
- **Privacy (PDPA 2010):** the e-mail holds only the short in-app wording (for example "A new E-Aduan report was submitted.") and a link to the portal. Record titles, comments, complaint text and files are never e-mailed; they are seen only after signing in, through the normal access checks.
- **Reliability:**
  - The e-mail is queued only after the action is saved (after commit). A rolled-back action sends nothing.
  - A mail or queue failure is logged and never undoes or breaks the saved action.
  - Each e-mail is tried up to 3 times.
  - The recipient is checked again when the e-mail is sent, so a suspended or released account gets nothing.
- **Settings:** `MAIL_*` for the SMTP service, `QUEUE_CONNECTION` (database) with a worker (`php artisan queue:work`), and `PORTAL_EMAIL_NOTIFICATIONS=false` to keep in-app notifications only.
- **Files:** `app/Jobs/SendNotificationEmail.php`, `app/Mail/NotificationMail.php`, `resources/views/mail/*`, `NotificationService::queueEmail()`.
- **Tests:** `EmailNotificationTest` (9). They cover:
  - recipients;
  - no record content in the e-mail;
  - the approval e-mail;
  - queued after commit with the ID only;
  - rollback;
  - switched off;
  - recipient re-check;
  - a mail-server failure.
- **Mutation check:** sending before commit, or not catching mail failures, makes the tests fail.
- **End-to-end check:** perf server with real SMTP to a local mail catcher. One E-Aduan submission queued 3 jobs; the worker delivered 3 e-mails, one to each active administrator, with no complaint text.
- **Still to provide for deployment:** the SMTP host, account and sending address of the mail service the MPP/USIM uses.
