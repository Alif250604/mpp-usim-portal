# Journey 4 report: publish and discover announcements

> **Current results (17 Nov 2026, commit `7e0e890`):** 241 tests, 1,645 assertions, 0 failures, on PHP 8.4.27 + MariaDB 11.4.13 and on PHP 8.2.12 + MariaDB 10.4.32. See [release-readiness-2026-11-17.md](release-readiness-2026-11-17.md). Test totals elsewhere in this document are historical: each was correct on the date and commit where it appears.

Date: 16 November 2026. The order follows the storyboard handoff (proposals, then announcements). All writes go through the new `AnnouncementService`.

## Scenes implemented

| Scene | Screen | Screenshot (`docs/screenshots/journey-4/`) |
|---|---|---|
| ANN-01 | Manage announcements: Drafts / Published / Archived tabs with counts, Create button, Edit and Archive actions | `ANN-01_manage-published.jpg` |
| ANN-02 | Announcement editor: title, plain-text content, optional expiry (Malaysia time), **Publish announcement** / **Save draft** | `ANN-02_editor-new.jpg` |
| ANN-03 | Campus announcements: published, unexpired notices, newest first, excerpt and Read more; empty state | `ANN-03_campus-feed.jpg`, `ANN-03_feed_empty-state.jpg` |
| ANN-04 | Announcement details: full content, publication time, "shown until", back to feed | `ANN-04_announcement-details.jpg` |
| ANN-05 | Manage announcement: edit a published notice (publication time kept) and archive it (leaves the feed on the next load) | `ANN-05_edit-published.jpg`, `ANN-05_archived.jpg` |
| AUTH-06 (updated) | Student home now lists the 3 latest notices | `AUTH-06_student-home-latest-announcements.jpg` |

Walked through in the browser:

1. The empty feed showed its empty state.
2. The administrator published two notices and saved one draft.
3. The student saw both published notices, newest first, and not the draft.
4. Opening the draft by URL gave 404.
5. The administrator page gave the student 403.
6. The student opened a notice in full.
7. The administrator archived one notice; it left the feed and its URL now gives 404.

## Error and alternate paths

| Path | Result |
|---|---|
| Empty title or content | Field errors; nothing saved |
| No published notices | "No announcements right now" (feed) / "No published announcements" (admin tab) |
| Draft, archived, expired or future notice | Never in the feed or on the home page; direct URL gives **404** for every role |
| Expiry in the past when publishing | Refused: "The expiry date must be after the publication time." |
| Expiry reached | Hidden automatically on the next page load (no background job); the admin list marks it "Expired — hidden from feed" |
| Two administrators edit the same notice | The second save, from an outdated page, is refused with a clear message; the first edit is kept |
| Script or HTML in title/content | Shown as plain text (escaped), never run |
| Student or Owner tries to create, publish or archive | 403. Both can read the feed (thesis Table 4.1) |

## Decisions applied (from the blueprint; no new scope)

- States are `draft → published → archived`. Archived notices cannot be edited or re-published in this version.
- `published_at` is set once, when the notice is published. Editing a published notice keeps its publication time.
- The expiry is entered in Malaysia time and stored in UTC. It hides the notice with no background job.
- Announcement changes are written to the audit log (`announcement_created`, `announcement_published`, `announcement_updated`, `announcement_archived`), as thesis 4.3.2 requires.
- No notifications are sent for announcements. The storyboard says notices appear on page load, with no push.

## Also fixed in this round

- **Navigation bar wrapping:** an administrator's long email in the header wrapped the menu onto two lines at 1280 px. The header now shows the name and role, with the sign-in ID on hover and on mobile, and menu items no longer wrap.
- **Student home:** the "Latest announcements" panel lists the 3 newest notices. The duplicate tile is now titled "Campus announcements".

## Validation

- `php artisan test`: **126 passed (622 assertions)** on the disposable MariaDB test database.
- The 11 new tests in `AnnouncementJourneyTest` cover:
  - TC-11 (newest at the top after page load)
  - draft → publish
  - expiry in Malaysia time, including the exact second it expires
  - past-expiry refusal
  - edit keeps the publication time, and archive
  - stale concurrent edit
  - read-only access for students and the Owner
  - XSS
  - empty states

## Unresolved

None for this journey.
