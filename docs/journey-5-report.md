# Journey 5 report: recruit and register volunteers

> **Current results (17 Nov 2026, commit `7e0e890`):** 241 tests, 1,645 assertions, 0 failures, on PHP 8.4.27 + MariaDB 11.4.13 and on PHP 8.2.12 + MariaDB 10.4.32. See [release-readiness-2026-11-17.md](release-readiness-2026-11-17.md). Test totals elsewhere in this document are historical: each was correct on the date and commit where it appears.

Date: 16 November 2026. Built on `VolunteerService`, whose registration step locks the program row and re-checks capacity and the deadline at the moment of registering. The parallel-process race tests from the database phase still pass.

## Scenes implemented

| Scene | Screen | Screenshot (`docs/screenshots/journey-5/`) |
|---|---|---|
| VOL-01 | Create volunteer program: title, duties, venue, event date, registration deadline, slots; opens immediately | `VOL-01_create-program-form.png` |
| VOL-02 | Volunteer programs (student): cards with venue, dates, places left, Open / Full / Closed label, "You are registered" | `VOL-02_programs-open-full-registered.png` |
| VOL-03 | Volunteer opportunity: duties, schedule, capacity, Register button | `VOL-03_opportunity-register.png` |
| VOL-04 | Registration outcome: "You are registered" with the time; no second Register button | `VOL-04_registration-recorded.png` |
| VOL-05 | Admin: program list (Open/Closed/Completed tabs, registered/slots) and registrations page (students, capacity, update slots, close registration, mark completed) | `VOL-05_admin-program-list.png`, `VOL-05_program-registrations.png` |
| VOL-06 | Full or closed: label plus the reason; Register replaced by "View another program" | `VOL-06_full-program.png`, `VOL-06_programs-list-full.png` |

Walked through on the dev database:

1. The admin created two programs.
2. Nurul registered for both.
3. A second attempt said "You are already registered".
4. The admin tried to set capacity to 0 (refused), then set it to 1.
5. Liyana then saw **Full**, and her registration attempt was refused with no place reserved.

## Error and alternate paths

| Path | Result |
|---|---|
| Already registered | The existing Registered state is shown; a duplicate is refused (the database unique key also blocks it) |
| Capacity filled at the moment of registering | Refused under lock: "This program is full, so no place was reserved." |
| Deadline passed | "Registration has closed" with the deadline date; refused even by direct POST |
| Program closed by the MPP | "Registration is closed"; registered students keep their places |
| No programs | "No volunteer programs right now" |
| Deadline after the event date, past dates, 0 slots, missing fields | Field errors; nothing saved |
| Capacity lowered below the places already taken | Refused |
| Two admins change program status from outdated pages | The second is refused ("changed by someone else") |
| Completed program | Hidden from students who did not take part (404 by URL); still visible to those who did |
| Admin registers, student opens admin pages, Owner opens either side | 403 |
| Script in the program description | Shown as plain text |

## Decisions applied (from the blueprint; no new scope)

- **States:** open → closed → completed. An open program can be marked completed only on or after its event date.
- **"Full" is computed** from registered plus attended rows; nothing about fullness is stored.
- **Deadline:** an inclusive Malaysia campus date, open until 11:59 PM, and shown that way on screen.
- **Cancel and attendance:** no screens for these, as the storyboard says. If a cancelled row ever exists, registering again reuses it after a fresh capacity check (tested).
- **Audit:** program created, slots changed, closed and completed are written to the audit log. Registrations are logged with the program ID.

## Also fixed in this round

- **Admin menu crowding:** with 7 items the name block was squeezed and the header grew to 83 px. Labels are now shorter (Proposals, Letterheads, Volunteers), the name never wraps, and the menu collapses into the Menu button below 1200 px. The header is back to 64 px, with room for the E-Aduan item.
- **Badge colour:** Bootstrap's built-in blue for primary badges is overridden to MPP navy.
- **Wording:** "1 slots", "All 1 places" and "1 of 1 places" now use the singular. The full-program message no longer implies a race when the program was already full.

## Validation

- `php artisan test`: **147 passed (801 assertions)** on the disposable MariaDB test database.
- The 10 new tests in `VolunteerJourneyTest` cover:
  - VOL-01 and validation
  - TC-12: register once, the duplicate refused, a full program blocked
  - deadline passed and closed programs
  - VOL-05 list and capacity
  - slot reduction rule and completion rule
  - stale status change
  - hiding of completed programs
  - role boundaries
  - reactivating a cancelled row
  - XSS

## Unresolved

None for this journey.
