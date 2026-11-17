# Journey 3 report: request and receive a letterhead

> **Current results (17 Nov 2026, commit `7e0e890`):** 241 tests, 1,645 assertions, 0 failures, on PHP 8.4.27 + MariaDB 11.4.13 and on PHP 8.2.12 + MariaDB 10.4.32. See [release-readiness-2026-11-17.md](release-readiness-2026-11-17.md). Test totals elsewhere in this document are historical: each was correct on the date and commit where it appears.

Date: 16 November 2026. Built on `LetterheadService` with the confirmed decision that **the MPP administrator uploads the official PDF**; the portal does not generate letters.

## Scenes implemented

| Scene | Screen | Screenshot (`docs/screenshots/journey-3/`) |
|---|---|---|
| LTR-01 / LTR-06 | My letterhead requests: purpose, template, requested date, status, Download PDF on issued rows | `LTR-06_my-requests-issued-and-rejected.jpg` |
| LTR-02 | Request MPP letterhead: template type, date needed, purpose and recipient, optional supporting documents (up to 2) | `LTR-02_request-form.jpg` |
| LTR-03 | Request status: "Request recorded — awaiting processing", no download offered | `LTR-03_request-pending.jpg` |
| LTR-04 | Admin queue (pending sorted by date needed, "Due soon" badge) and processing page: issue by uploading the PDF, or reject with a reason | `LTR-04_admin-queue.jpg`, `LTR-04_process-page.jpg`, `LTR-04_issued-by-admin.jpg` |
| LTR-05 | Issued letterhead: issued date and Download PDF (protected) | `LTR-05_issued-download.jpg` |
| Error path | Rejected request: "Not issued", no download | `LTR-ERR_rejected-no-download.jpg` |

Walked through in the browser:

1. The student requested a sponsorship letter with a supporting PDF.
2. The administrator tried to issue it without a file and was refused with a field error.
3. The administrator uploaded the PDF and issued it.
4. The student downloaded it. The response was a real PDF, `MPP-letterhead-1.pdf`.
5. A second request was rejected ("Not enough time before the date needed"). The student sees only "Rejected" and no download.

## Error and alternate paths

| Path | Result |
|---|---|
| Missing template, purpose or date; date in the past | Field errors; nothing saved |
| Supporting file of the wrong type or too large, or more than 2 files | Field error; nothing saved |
| Issue without a file, or with a non-PDF or renamed executable | Refused; request stays Pending; no file left behind |
| Pending request | No Download action; the PDF URL returns 403 |
| Rejected request | Shows Rejected; no download (403) |
| Reject without a reason | Refused with a field error |
| A second administrator issues or rejects from an outdated page | Refused with "already processed…"; the first PDF is kept; the replacement upload is deleted |
| Student tries to process; another student or the Owner opens or downloads | 403 |
| Script in the purpose text | Shown as plain text |

## Decisions applied

- **Admin uploads the PDF.** Issuing saves the issuer, issue time and private file path together, also enforced by the `ck_letterhead_issuance` database rule.
- **Rejection reason** is chosen from the confirmed list and stored **only in the audit log**. The student sees "Rejected" without a reason, as the blueprint requires (no student-visible rejection comment in this version).
- **Date needed** is required on the form and cannot be in the past. In the database it stays nullable, as the blueprint specifies.
- Issued requests stay in the student's list so the letter can be downloaded again (LTR-06).

## Validation

- `php artisan test`: **135 passed (706 assertions)** on the disposable MariaDB test database.
- The 9 new tests in `LetterheadJourneyTest` cover:
  - TC-10 (issue, notify, download)
  - pending and rejected requests with no download
  - field validation
  - PDF-only issuing, including a disguised file
  - reason required, and stored in audit only
  - stale second processing
  - role and privacy boundaries
  - XSS
- The admin menu now has 6 items and was checked at 1280 px: it fits on one line.

## Decisions confirmed on 16 November 2026

1. **Two template types only:** General official letter and Sponsorship request (`letterhead_templates`).
   - Any other type is refused by the server.
   - An older request with a retired type (one demo record) still displays readably, e.g. "Invitation".
2. **3 working days' notice:** the date needed must be at least 3 working days (Monday–Friday, Malaysia time) after the day of the request, not counting that day. For example, Monday gives Thursday, and Friday gives the next Wednesday.
   - The form shows the earliest date and sets it as the date picker's minimum, and the server enforces it.
   - Tested across a weekend and around midnight in Kuala Lumpur.
   - **Public holidays are not excluded.** If the MPP needs them counted, a holiday list would have to be maintained.

Validation after these changes: `php artisan test`: **137 passed (725 assertions)**.
