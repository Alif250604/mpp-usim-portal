# Decision 33: MPP banner on each role's main page (implementation plan)

Written 26 Nov 2026 for the implementation session. The researcher's answers are final; don't re-ask them.

## What the researcher decided

| Question | Answer |
|---|---|
| Which pages | **Main pages only**: Student Home (`student.home`), MPP Administrator dashboard (`admin.dashboard`), System Owner dashboard (`owner.dashboard`). Not on other pages, not on sign-in or register. |
| Where | **In the content column**, above the page title (the `<h1>`), same width as the dashboard cards, rounded corners. Not full width. |
| Phones | **Whole banner, scaled down.** The same image at every width; no hiding, no cropping, no phone version. |
| Updating next session | **Replace the file** and redeploy. No upload feature, no database table, no admin screen. |

## The image

- Source: `C:\Users\Admin\AppData\Local\Temp\claude\1a3e5fef2e2ffe81\86996845-63de-4a02-a241-67ae1c3bdbfc\images\3.webp`
  (2000 × 833 px, WebP, 186 KB, uploaded by the researcher in chat).
- Copy it unchanged to `mpp-usim-portal/public/images/mpp-banner-2025-2026.webp`. Don't re-encode or resize it.
- Content: "Majlis Perwakilan Pelajar, Universiti Sains Islam Malaysia Sesi 2025/2026", the committee photo, the tagline "Aspirasi Mahasiswa, Manifestasi Bersama", and the MPP's social handles and e-mail.

## Steps

1. **Branch.** From `main` (at `d79af83`), create `feature/mpp-banner-33`.
2. **Copy the image** as above.
3. **New partial `resources/views/partials/mpp-banner.blade.php`.** It contains one `<img>` only (no link, no text overlay):
   - `src="{{ asset('images/mpp-banner-2025-2026.webp') }}"`;
   - `width="2000" height="833"`, so the browser reserves the space and the page doesn't jump while it loads;
   - `alt="Majlis Perwakilan Pelajar, Universiti Sains Islam Malaysia, Sesi 2025/2026: the MPP committee"`;
   - `class="mpp-banner"`, `decoding="async"`, and **no** `loading="lazy"` (it is at the top of the page);
   - a Blade comment at the top: decision 33, the three pages, and "to change it next session, replace the file and update the alt text and file name here".
4. **Include it in the three main pages**, as the first thing in `@section('content')`, before the `<h1>`:
   - `resources/views/student/home.blade.php` (h1 "Home");
   - `resources/views/admin/dashboard.blade.php` (h1 "MPP Administrator dashboard", after the `@php` block that builds `$waitingText`);
   - `resources/views/owner/dashboard.blade.php` (h1 "System Owner dashboard").
   Use `@include('partials.mpp-banner')`. Change nothing else on those pages.
5. **CSS** (append to `public/css/app.css`, with a dated comment). No inline styles: the CSP forbids them.
   - `.mpp-banner { display: block; width: 100%; height: auto; border-radius: var(--bs-border-radius-lg, .5rem); margin-bottom: 1.5rem; box-shadow: var(--mpp-shadow); }`
   - Dark mode: the banner is already dark burgundy, so no filter. Only make sure the shadow doesn't look wrong on the dark background; use the existing `--mpp-shadow` token.
   - Print: hide it with `@media print { .mpp-banner { display: none; } }` (dashboards have no print use; saves ink).
6. **Image policy.** No change: the CSP already allows `img-src 'self'`.

## What it must not do

- No new routes, controllers, migrations, settings or uploads.
- Don't change the menu bar, the sign-in or register pages, or any page except the three above.
- Don't touch `docs/how-to-start-the-portal.md`. It has an unrelated uncommitted change from before this task. Don't touch `mpp-usim-portal/.env.bak-before-gmail` either, and never commit it.

## Tests

Add `tests/Feature/MppBannerTest.php`:

1. Each role's main page shows the banner. Student → `student.home`, admin → `admin.dashboard`, owner → `owner.dashboard`. Each must `assertSee('images/mpp-banner-2025-2026.webp', false)` and the alt text.
2. A non-main page doesn't show it. For example, `proposals.index` as a student, `admin.proposals.index` as an admin and `owner.users.index` as an owner: `assertDontSee('mpp-banner', false)`.
3. Signed-out pages don't show it: `login` and `register`.
4. The file exists: `assertFileExists(public_path('images/mpp-banner-2025-2026.webp'))`.

Run the full suite (`C:\xampp\php\php.exe artisan test`). It was 378 passing before this change; all must still pass.

## Checks in the browser (dev, http://127.0.0.1:8000)

- **Accounts:** sign in with the local UI-check accounts. Their passwords are in the scratchpad `uicheck-*-pw.txt` files. Never type them into chat.
- **Widths:** for each of the three main pages, check 320, 375, 768, 1280 and 1440 px, in light and dark mode.
- **Expected:** the banner sits above the title inside the content column, keeps its shape, has rounded corners, and the page doesn't scroll sideways.
- **Load:** the page shouldn't jump as the image loads (width and height are set).
- **Other pages:** spot-check one other page per role and confirm there's no banner.

## Records and hand-off

- **Decision record:** add row **33** to `docs/decisions-2026-11-17.md`, after row 32, in the same table format. Cover the four decisions above, the file name, and how to replace it next session.
- **Commit:** on `feature/mpp-banner-33`, with the attribution line from the current session's instructions. **Ask the researcher before committing.**
- **Push and staging:** only when the researcher says "push and stage". Follow the usual procedure:
  1. Back up to `mpp-staging\backups\pre-<commit>-<date>`.
  2. Fast-forward `main`, then push.
  3. On staging, fast-forward and run `config:clear`. Run migrate as `mpp_migrate`; it should report nothing to migrate.
  4. Run `composer install --no-dev -o`, then the config, route and view caches.
  5. Restart the staging httpd, worker and scheduler with `start-portal.ps1`.
  6. Run the HTTPS checks, adding: the banner file returns 200 with `image/webp`, and it appears on `/admin` for the UAT administrator.
