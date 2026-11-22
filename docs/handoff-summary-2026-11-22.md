# MPP USIM Portal: handoff summary

*22 November 2026 · Final Year Project · decisions recorded as "decided by the researcher"*

## 1. At a glance

| Item | Detail |
|---|---|
| **GitHub repository** | **https://github.com/Alif250604/mpp-usim-portal** (branch `main`) |
| Latest pushed commit | [`749f611`](https://github.com/Alif250604/mpp-usim-portal/commit/749f611) Unlock on Settings password change; same lock message for unknown accounts (22 Nov 2026) |
| History | 58 commits, 16 to 22 Nov 2026 ([full history](https://github.com/Alif250604/mpp-usim-portal/commits/main)) |
| What it is | A web portal for Majlis Perwakilan Pelajar (MPP) USIM: event proposals, letterhead requests, announcements, volunteer programs, E-Aduan complaints, notifications, audit log, calendar |
| Roles | Student, MPP Administrator, System Owner |
| Built with | Laravel 12, Bootstrap 5.3 (served from the portal itself, strict Content-Security-Policy), MariaDB |
| Look | Burgundy #55142B and beige #F7F7EC with gold accents; Light or Dark, chosen in Settings |
| Dev (this laptop) | http://127.0.0.1:8000 · PHP 8.2 (XAMPP) · MariaDB 10.4, port 3306, database `mpp_usim_portal` |
| Staging (this laptop) | https://localhost:8443 · Apache · PHP 8.4 · MariaDB 11.4, port 3307, database `mpp_usim_portal_uat` |
| Automated tests | 335 passing at the last full run (22 Nov 2026, PHP 8.2) |
| Database changes | 27 migrations, all forward-only; every change is in `docs/database-implementation-report.md` |
| Master reference | The thesis: `MPP_USIM_Portal_FYP_Corrected.docx` on the Desktop |

## 2. Where everything is

| What | Where |
|---|---|
| Portal code | `C:\Users\alif2\OneDrive\Desktop\CLAUDE FYP 2\mpp-usim-portal` |
| Project documents | `C:\Users\alif2\OneDrive\Desktop\CLAUDE FYP 2\docs` |
| All decisions (1 to 28) | `docs/decisions-2026-11-17.md` |
| Database changes | `docs/database-implementation-report.md` (section 8) |
| How to start everything, Gmail, clean-up task, unlocking | `docs/how-to-start-the-portal.md` and `.pdf` |
| Deployment guide | `docs/deployment-guide.md` |
| Testing evidence | `docs/testing/`, `docs/testing-phase-plan.md`, `docs/release-readiness-2026-11-17.md` |
| UAT pack (prepared, not run) | `docs/uat/` |
| Staging copy | `C:\Users\alif2\mpp-staging` (`app`, `backups`, `logs`, `mail`, `tls`) |
| Staging backups | `C:\Users\alif2\mpp-staging\backups\pre-<commit>-<date>\` (taken before every staging update) |
| Dev backups | `C:\Users\alif2\mpp-runtime\backups\` |
| Passwords and keys | `C:\Users\alif2\mpp-runtime\secrets\` (**never share or print these**) |
| E-mail catcher script | `C:\Users\alif2\mpp-runtime\tools\smtp-sink.php` |
| Security scanner | Nikto 2.6.1 at `C:\Users\alif2\Tools\nikto-2.6.1` |

## 3. What was done, day by day

Each line links to its commit on GitHub.

**16 Nov: the eight journeys and the database**
- Journey 1, account access and Owner verification ([f03cd71](https://github.com/Alif250604/mpp-usim-portal/commit/f03cd71), [c02b6a4](https://github.com/Alif250604/mpp-usim-portal/commit/c02b6a4)); database foundation from the blueprint ([762e7f5](https://github.com/Alif250604/mpp-usim-portal/commit/762e7f5))
- Journey 2 event proposals with review and revision ([c5e3f9f](https://github.com/Alif250604/mpp-usim-portal/commit/c5e3f9f)); Journey 3 letterheads ([83434b1](https://github.com/Alif250604/mpp-usim-portal/commit/83434b1)); Journey 4 announcements ([1d26700](https://github.com/Alif250604/mpp-usim-portal/commit/1d26700)); Journey 5 volunteer programs ([0e8d9f7](https://github.com/Alif250604/mpp-usim-portal/commit/0e8d9f7)); Journey 6 E-Aduan ([ea12a62](https://github.com/Alif250604/mpp-usim-portal/commit/ea12a62)); Journey 8 notifications and audit ([41df0fd](https://github.com/Alif250604/mpp-usim-portal/commit/41df0fd))
- Testing plan, TC-16/TC-17, security headers, strict CSP, UAT pack and JMeter plan ([79fb576](https://github.com/Alif250604/mpp-usim-portal/commit/79fb576), [28c891d](https://github.com/Alif250604/mpp-usim-portal/commit/28c891d), [33730e9](https://github.com/Alif250604/mpp-usim-portal/commit/33730e9), [ae07360](https://github.com/Alif250604/mpp-usim-portal/commit/ae07360), [c34fbb1](https://github.com/Alif250604/mpp-usim-portal/commit/c34fbb1))

**17 Nov: security, reviews, release readiness**
- Security tests S1 to S10 and fixes ([a3f8f74](https://github.com/Alif250604/mpp-usim-portal/commit/a3f8f74)); third-party database review, all five findings fixed ([e4ea1c1](https://github.com/Alif250604/mpp-usim-portal/commit/e4ea1c1)); full application review fixes ([50b0c6f](https://github.com/Alif250604/mpp-usim-portal/commit/50b0c6f))
- Upload limits, e-mail over SMTP, error pages, staging HTTPS, README and deployment guide, performance runs on staging, release readiness report ([b0cd8b2](https://github.com/Alif250604/mpp-usim-portal/commit/b0cd8b2), [783f082](https://github.com/Alif250604/mpp-usim-portal/commit/783f082), [2eda0f8](https://github.com/Alif250604/mpp-usim-portal/commit/2eda0f8), [71c1643](https://github.com/Alif250604/mpp-usim-portal/commit/71c1643), [1cc903f](https://github.com/Alif250604/mpp-usim-portal/commit/1cc903f), [b01956c](https://github.com/Alif250604/mpp-usim-portal/commit/b01956c), [37fded7](https://github.com/Alif250604/mpp-usim-portal/commit/37fded7))
- Researcher's decisions recorded; volunteer cancellation, posters, WhatsApp link, approval documents ([21f1d5f](https://github.com/Alif250604/mpp-usim-portal/commit/21f1d5f), [694c4bd](https://github.com/Alif250604/mpp-usim-portal/commit/694c4bd))

**18 Nov: UAT decision, accounts and e-mails**
- Decision to skip UAT recorded ([1b5025b](https://github.com/Alif250604/mpp-usim-portal/commit/1b5025b)); temporary public demo documented ([fff393c](https://github.com/Alif250604/mpp-usim-portal/commit/fff393c)); official MPP USIM logo ([fb76e77](https://github.com/Alif250604/mpp-usim-portal/commit/fb76e77))
- Students active at once, admins still need approval ([f82c8d6](https://github.com/Alif250604/mpp-usim-portal/commit/f82c8d6)); sign-in confirmation and update e-mails ([9dcfac6](https://github.com/Alif250604/mpp-usim-portal/commit/9dcfac6))

**19 Nov: password, account and profile**
- Forgot password and required e-mail verification ([9283dfa](https://github.com/Alif250604/mpp-usim-portal/commit/9283dfa)); students delete their own account ([91dabb8](https://github.com/Alif250604/mpp-usim-portal/commit/91dabb8)); full student biodata (faculty, phone, picture) and profile editing ([b4afb48](https://github.com/Alif250604/mpp-usim-portal/commit/b4afb48))

**20 Nov: design, phases, reports, security, calendar**
- Settings and Sign out in the account menu under the user's name ([643b60c](https://github.com/Alif250604/mpp-usim-portal/commit/643b60c)); Password and Delete sections folded behind buttons ([8cf0c08](https://github.com/Alif250604/mpp-usim-portal/commit/8cf0c08))
- Refined theme, dark mode, shared lobby cards for students and admins ([8ac701a](https://github.com/Alif250604/mpp-usim-portal/commit/8ac701a)); appearance choice in Settings and volunteer list download ([bfcec09](https://github.com/Alif250604/mpp-usim-portal/commit/bfcec09)); student pages matched to the theme ([2a39b71](https://github.com/Alif250604/mpp-usim-portal/commit/2a39b71))
- Proposal phases, phase report, letterhead full report ([8ae077a](https://github.com/Alif250604/mpp-usim-portal/commit/8ae077a), [a02fc30](https://github.com/Alif250604/mpp-usim-portal/commit/a02fc30)); phases become submission windows ([c2600b5](https://github.com/Alif250604/mpp-usim-portal/commit/c2600b5)); "Not in a phase" removed, every proposal in a phase ([9edcc93](https://github.com/Alif250604/mpp-usim-portal/commit/9edcc93))
- Account locked after 3 wrong passwords ([1e9fab8](https://github.com/Alif250604/mpp-usim-portal/commit/1e9fab8)); singular menu labels ([705bc96](https://github.com/Alif250604/mpp-usim-portal/commit/705bc96)); calendar of announcements and volunteer programs ([ba36a1a](https://github.com/Alif250604/mpp-usim-portal/commit/ba36a1a)); menu bar fix ([674ec5d](https://github.com/Alif250604/mpp-usim-portal/commit/674ec5d))

**21 Nov: colours and operations**
- Burgundy and beige colours; Appearance is Light or Dark only ([57d9585](https://github.com/Alif250604/mpp-usim-portal/commit/57d9585))
- System restarted several times; staging moved back to localhost after the Wi-Fi address changed (phone mode files kept in `mpp-staging\backups`); manual start guide written

**22 Nov: UI review, code audit, deployment preparation**
- UI review of every page for all three roles, then one set of status colours, two date formats, Open/Review/Process row buttons, Owner dashboard on the shared cards, a phase dropdown and one Manage menu per phase, calendar colour key on its tabs, semibold type, and signed-out pages always Light ([2c5531c](https://github.com/Alif250604/mpp-usim-portal/commit/2c5531c), decision 25)
- Code audit of the whole repo: a password changed in Settings now unlocks the account, and unknown matric numbers get the same locked message as real ones ([749f611](https://github.com/Alif250604/mpp-usim-portal/commit/749f611), decision 26)
- Deployment decisions collected (decision 28); System Owner **Unlock account** button (decision 27); audit findings 3 to 7 fixed; Gmail, clean-up task and unlock steps added to the start guide (**waiting for the researcher's go-ahead to push and stage**)

## 4. What each role can do now

**Student:** register (name, matric, faculty, e-mail, phone, optional picture; active at once after e-mail confirmation) · home with number cards · submit event proposals only while a phase is open, revise when asked · request letterheads and download issued ones · read announcements · register for and cancel volunteer programs · submit and follow E-Aduan reports privately · calendar · notifications · Settings: profile, appearance (Light or Dark), password change or reset link, delete own account.

**MPP Administrator:** dashboard cards with a gold edge for waiting work and a line saying what is waiting · review proposals (start review, approve, ask for revision, reject, attach approval document) · manage phases (name, dates, one Manage menu: open now, close now, follow its dates, edit, report) and print or download a phase report · process letterheads and download the full letterhead report · write announcements (with poster, expiry and optional event date) · manage volunteer programs and download the participant list · review E-Aduan · calendar · audit log.

**System Owner:** dashboard on the same cards · verify MPP Administrator requests · manage users, including **Unlock account** for an account locked after 3 wrong passwords · announcements · calendar · audit log.

**For everyone:** sign-in by matric number or e-mail · 3 wrong passwords lock the account until it is reset by e-mail, the password is changed in Settings, or the Owner unlocks it · sign-in confirmation e-mails · Light or Dark appearance · signed-out pages always Light.

## 5. Decisions on record (docs/decisions-2026-11-17.md)

| # | Decision |
|---|---|
| 1-8 | Evaluation planning: performance targets, UAT sample, ethics and consent, where UAT runs, manual baseline, processing-time target, consent forms, backups |
| 9 | Volunteer cancellation, posters, WhatsApp link, approval documents |
| 10 | **UAT will not be run**; nothing may be estimated or invented in its place |
| 11 | Students active at once; MPP Administrators still need Owner approval |
| 12 | E-mail on the local catcher (**replaced by 28 (b): Gmail**) |
| 13 | Sign-in confirmation and update e-mails |
| 14 | Forgot password and required e-mail verification |
| 15 | Students delete their own account (close and anonymise) |
| 16 | Full student biodata and profile editing |
| 17 | Refined theme, light/dark choice, volunteer list download |
| 18 | Proposal phases, phase report, letterhead report |
| 19 | Phases become submission windows (dates, open/close by hand) |
| 20 | Every proposal is in a phase |
| 21 | Account locked after 3 wrong passwords |
| 22 | Calendar of announcements and volunteer programs |
| 23 | Burgundy and beige colours |
| 24 | Appearance is Light or Dark only |
| 25 | Interface consistency pass after the UI review |
| 26 | Two account-lock fixes from the code audit |
| 27 | The System Owner can unlock a locked account |
| 28 | Preparing for deployment: laptop only, Gmail, the researcher monitors, clean-up task, backups before updates, tests on PHP 8.2 |

## 6. State of staging today

- Runs on **this computer only** at https://localhost:8443 (phone mode is off). Commit `749f611`; today's later work is not on staging yet.
- UAT data: 29 accounts (28 with made-up `usim.edu.my` addresses), 25 proposals (all in Phase 1), 3 announcements (none with an event date yet), 2 volunteer programs (17 and 27 Dec 2026).
- **No proposal phase is open.** Giving Phase 1 dates from 22 Nov to 31 Dec 2026 is approved and waits for the next staging update.
- No account is locked.
- Every staging update followed the same steps: back up, fast-forward to `main`, migrate with the migration account, rebuild caches, restart the worker, check pages and headers.

## 7. Open items and risks

1. **Thesis updates** for decisions 9 to 28: schema (new tables and columns), journeys 1 to 6, security section (account lock, unlocking, same message for unknown accounts), privacy section (exports), deployment and limitations (decision 28), new screens (calendar, phases, Settings) and new screenshots for the burgundy theme and status colours.
2. **UAT was not run** (decision 10). Chapter 5 reports usability and processing time as not evaluated, with the reason. Check that the faculty FYP rules accept this.
3. **Gmail is not connected yet.** The researcher creates the account and app password and follows the start guide; until then e-mail stays on the catcher. Once connected, e-mails about the 28 made-up staging accounts are really sent and bounce back.
4. **Account lock trade-off:** anyone who knows a matric number can lock that student out with 3 wrong passwords; the student, a Settings password change or the Owner can unlock it.
5. **PHP 8.4 tests blocked by Smart App Control** on this laptop; tests run on PHP 8.2 (decision 28 (f)).
6. **Nikto needs the XML::Writer Perl module** before the next scan; it is no longer installed.
7. **Running the security script** (`tests/Security/security-checks.ps1`) locks its test account 8000094; the Owner can now unlock it.
8. **Before any demo on staging,** add event dates to announcements that should appear on the calendar.
9. **Services stop when this laptop's session ends.** Start them again with `docs/how-to-start-the-portal.pdf`.
10. **No public deployment:** a real server, domain, certificate and the go-ahead to publish are future work (decision 28 (a)).

## 8. Working rules followed throughout

- Destructive database commands were never run on dev or staging. Every schema change is a forward migration with a rollback that refuses when data would be lost, and both databases were backed up before each one.
- Records, attachments, review history and audit logs are kept; account deletion anonymises instead of deleting.
- Security and authorisation were never weakened to make a test pass.
- Nothing was published or pushed without the researcher's go-ahead ("push and stage").
- Secrets stay in the secrets folder and were not printed; the Gmail app password is entered by the researcher only.
- No participants, responses, SUS scores or timings were invented.
