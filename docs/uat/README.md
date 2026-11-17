# UAT pack (thesis Section 3.5.4)

This is a draft for supervisor review. Yellow-highlighted text in the Word file must be confirmed or filled in before the first session.

| File | What it is |
|---|---|
| `UAT_Pack.docx` | 17 printable A4 pages, parts A–J. **A** Facilitator guide: checklist, test data per task, session script, task end states, recording rules, data handling, scoring, and the SQL export for portal processing time. **B** Information sheet. **C** Consent form. **D** Background questions. **E1** Student tasks T1–T7. **E2** MPP executive tasks T8–T14. **F** Observation log. **G** SUS (Brooke, 1996, unchanged). **H** Perceived effort questionnaire, self-developed and not validated. **I** Closing questions. **J** Processing time record |
| `UAT_Results.xlsx` | Data entry and analysis. Sheets: SUS, Tasks, Processing time, Effort, Summary. Yellow cells take input; everything else calculates itself. Row 5 on each sheet is an example that is never counted |
| `sample-files/` | Fictional files that participants upload during tasks: `sample-proposal.pdf` (T3), `sample-photo.jpg` (T6) and `sample-issued-letter.pdf` (T10). Each one says on its face that it is a test sample |

**Workbook check (16 Nov 2026):** the formulas were tested on a read-only copy filled with known test data. All 37 summary values matched hand-worked answers, and no cell showed an error. The saved workbook contains no test data.

**Still to confirm with the supervisor:**
- sample size and how participants are selected;
- whether ethics approval is needed;
- a citation for the SUS benchmark of 68;
- the target reduction in processing time (Table 5.2);
- the number and source of the past proposals used as the manual baseline.

## Staging preparation (added 17 Nov 2026)

`database/seeders/UatSeeder.php` prepares the test data that part A3 asks for, on a **separate, disposable** database whose name ends in `_uat`. Every record goes through the portal's own services, so notifications and audit entries are real. It creates:

| For | What |
|---|---|
| T1 | Registration cards only: a fictional email and matric number per student. They are **not** pre-created, so participants register them |
| T2 | 3 published announcements |
| T5 | An open volunteer program with 500 places |
| T7 | For each student, a proposal already sent back for revision, so a notification is waiting |
| T8, T9 | For each executive, two pending proposals labelled with their code, e.g. `Program Kerjaya 2027 [E03]` |
| T10, T13 | For each executive, a pending sponsorship request and an open E-Aduan report, labelled the same way |
| T12 | A program that already has 3 volunteers |
| T14 | One pending account per executive, and a System Owner account if none exists |

Run it from a development checkout (it needs the development packages):

```powershell
$env:DB_DATABASE = 'mpp_usim_portal_uat'          # plus DB_HOST/DB_PORT/DB_USERNAME/DB_PASSWORD for staging
$env:UAT_SEED_PASSWORD = '<12+ characters; share it only with the facilitator>'
$env:UAT_STUDENTS = '<number of student participants>'      # NOT decided yet; default 20
$env:UAT_EXECUTIVES = '<number of MPP executive participants>'  # NOT decided yet; default 10
php artisan migrate --force
php artisan db:seed --class=UatSeeder --force
```

- **Account list:** `storage/app/uat/uat-accounts.csv` maps each participant code (S01…, E01…) to its sign-in. It contains no passwords. Keep it with the facilitator, apart from the consent forms.
- **Run once:** the seeder runs only once per database. To reset between sessions, recreate the disposable `_uat` database and seed it again.

**Decisions still needed before any session** (none of these are filled in by the portal or this pack):
1. **Participants:**
   - the sample size, for both students and MPP executives;
   - how participants are selected and invited.
2. **Ethics approval:** whether it is required (faculty or supervisor), and the final consent form wording.
3. **Records:** where consent forms and the code-to-account list are stored, and for how long.
4. **SUS:** the citation for the benchmark of 68.
5. **Manual baseline:** how many past proposals, from which MPP records, and how their submission-to-decision times are measured.
6. **Processing-time target:** the target reduction for Table 5.2.
7. **Staging access:** which server participants use. The local laptop staging works for a session where participants use the facilitator's machine.

**E-mail during UAT and performance testing:** the synthetic accounts use addresses on the real USIM domain (for example `uat.s01@raudah.usim.edu.my`). On a staging copy, either point `MAIL_*` at a mail catcher or set `PORTAL_EMAIL_NOTIFICATIONS=false`, so that no message can reach a real mailbox. The seeder itself sends no e-mail.

**Prepared on the local staging (17 Nov 2026):** `mpp_usim_portal_uat` on MariaDB 11.4.13 was seeded with the default 20 students and 10 executives. These are placeholders until the sample size is decided.
- Every A3 item was checked in the database:
  - 20 pending proposals for T8/T9;
  - 20 decided proposals with notifications for T7;
  - 10 pending sponsorship requests;
  - 10 open E-Aduan reports;
  - 10 pending accounts;
  - 3 announcements;
  - programs with 0 and 3 volunteers.
- The participant password is in the facilitator's local secrets folder, not in this repository.
