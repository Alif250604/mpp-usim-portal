# MPP USIM Portal User Experience Storyboard

Based on the accepted corrected proposal. Prepared 16 November 2026.

This storyboard translates the proposal into user journeys for planning and handoff to Claude. It covers the six modules and shared notifications and audit logging. Screen arrangements and microcopy are proposed UX designs; they are not screenshots of a working application. All examples are illustrative. The corrected proposal remains the main reference.

## UX boundaries

- Student: manages their own proposals, letterhead requests, volunteer registrations and E-Aduan reports; reads announcements.
- MPP Administrator: reviews proposals, processes letterheads, publishes announcements, manages volunteer programs and reviews E-Aduan; views authorized audit records.
- System Owner: verifies registrations, manages account status, reads announcements and views audit records. The owner does not inherit all MPP administrator workflow actions.
- Updates appear when a page is loaded or refreshed. No live push messaging is introduced.
- Responsive web experience using the proposal's navy and gold identity. No native mobile app, payments, academic system integration or university SSO is added.

## Navigation

| Role | Main destinations |
|---|---|
| Student | Home / Announcements; My proposals; Letterhead; Volunteer; My E-Aduan; Notifications; Account / Sign out |
| MPP Administrator | Dashboard; Event proposals; Letterhead requests; Announcements; Volunteer programs; E-Aduan; Notifications; Audit log; Account / Sign out |
| System Owner | Dashboard; Verify new users; Manage users; Announcements; Audit log; Account / Sign out |

The mobile layout uses a labeled navigation menu with the same destinations. Keep status text and primary actions visible without relying on hover. Do not expose administrator-only navigation to students.

## Story index

| Journey | Module | Scenes | Proposal reference |
|---|---|---|---|
| Registration and first login | User registration and verification | 6 | 1.5; 4.3.1; 4.6.2; TC-01 to TC-04 |
| Event proposal and revision | Kertas Kerja submission and review | 6 | 4.2.3; 4.4; 4.6.2; 4.7; TC-05 to TC-09 |
| Request and receive a letterhead | Letterhead request and issuance | 6 | 1.5; 4.4.2 Table 4.9; 4.6.2; TC-10 |
| Publish and discover announcements | Announcements | 5 | 1.5; 4.4.2 Table 4.5; 4.6.2; TC-11 |
| Recruit and register volunteers | Volunteer programs and registration | 6 | 1.5; 4.4.2 Tables 4.10 and 4.11; 4.6.2; TC-12 |
| Submit and track E-Aduan | Complaints and feedback | 6 | 4.3.4; 4.4.2 Table 4.6; 4.6.2; TC-13 and TC-15 |
| Verify and manage accounts | User verification and role management | 6 | 1.5; 4.3.1 Table 4.1; 4.4.2 Table 4.2; 4.6.2; TC-04 |
| Notifications and accountability | Shared notification and audit support | 4 | 1.5; 4.3.2; 4.4.2 Tables 4.8 and 4.12; Table 4.1 |

## Journey 1 Registration and first login

**User goal:** A new student gains approved access and reaches the student home screen.

AUTH-01 Sign in (Student) → AUTH-02 Create account (Student) → AUTH-03 Awaiting verification (Student) → AUTH-04 Verify new users (System Owner) → AUTH-05 Sign in (Student) → AUTH-06 Student home (Student)

| Scene | Actor | State | Screen shows | Primary action | User action | System response | Intended experience |
|---|---|---|---|---|---|---|---|
| AUTH-01 Sign in | Student | Signed out | Matric number; Password; Register an account | Register an account | Choose Register an account from the sign-in page | Open registration without exposing protected pages | A clear route for first-time users |
| AUTH-02 Create account | Student | Not submitted | Name and matric number; Email address; Password | Submit registration | Enter the required identity and account details, then submit | Validate the fields; create a pending account only when valid | Know what information is required before submitting |
| AUTH-03 Awaiting verification | Student | Pending | Registration received; System Owner review; Access is not active yet | Back to sign in | Read the registration confirmation | Explain that the System Owner must approve the account; block protected access | Understand why login is not available yet |
| AUTH-04 Verify new users | System Owner | Pending account | Student identity details; Requested role: Student; Approve or reject | Approve account | Inspect the registration details and approve or reject | Save the account status and record the owner action in the audit log | Make an explicit decision with the user's identity visible |
| AUTH-05 Sign in | Student | Active account | Matric number; Password; Approved account | Sign in | Sign in with valid credentials after approval | Allow an active account into its role-specific dashboard | Enter with a clear sense of successful access |
| AUTH-06 Student home | Student | Signed in | Latest announcements; My proposals and requests; Volunteer and E-Aduan | View announcements | Choose a module from the student navigation | Show the selected module and only the student's own private records | Recognize the main tasks without administrator terminology |

**Alternate and error paths**
- Missing or invalid registration details: show errors beside the relevant fields and retain safe entries; never echo passwords.
- Wrong credentials: show a generic invalid-credentials message.
- Pending account: explain that verification is required; do not open a dashboard.
- Rejected or suspended account: block access and show a clear account-status message after credential verification.
- Rate-limited login: explain that the user must wait before trying again.

**Acceptance checkpoints**
- Pending users cannot access protected screens.
- Successful login opens the correct role-specific home screen.
- The owner can approve or reject student and administrator registrations.
- The login identifier for administrators without matric numbers remains an implementation decision; this storyboard does not replace the proposal's matric-number student screen.

## Journey 2 Event proposal and revision

**User goal:** A student submits a proposal, receives an administrator decision and can resolve a requested revision.

PROP-01 My event proposals (Student) → PROP-02 Submit event proposal (Student) → PROP-03 Proposal review (MPP Administrator) → PROP-04 Proposal status (Student) → PROP-05 Revise proposal (Student) → PROP-06 Proposal outcome (Student)

| Scene | Actor | State | Screen shows | Primary action | User action | System response | Intended experience |
|---|---|---|---|---|---|---|---|
| PROP-01 My event proposals | Student | Own submissions | Event title and submitted date; Current proposal status; Open submission details | Submit event proposal | Open Proposals and start a new submission | Open the proposal form; keep existing submissions visible in their list | Know where to begin and where progress will appear |
| PROP-02 Submit event proposal | Student | Ready to submit | Title, category and budget; Event date and venue; Description and Kertas Kerja | Submit proposal | Complete the form, attach the permitted Kertas Kerja file and submit | Validate fields and upload; save a valid proposal as Pending and notify administrators | Understand document requirements and receive a definite result |
| PROP-03 Proposal review | MPP Administrator | Pending | Event and applicant details; Download Kertas Kerja; Approve / Revise / Reject | Submit decision | Inspect the file and choose a decision; comment for revision or rejection | Save decision and review record, update status, notify the student and record the action | Make the decision beside the relevant evidence |
| PROP-04 Proposal status | Student | Revision Requested | Decision and review time; Administrator comment; Required corrections | Edit and resubmit | Open the status notification or return to the proposal list | Display the requested revision and its comment on the student's own proposal | Know exactly what needs attention |
| PROP-05 Revise proposal | Student | Revision Requested | Existing proposal details; Review comment remains visible; Corrected Kertas Kerja | Resubmit proposal | Correct the requested details or attachment and resubmit | Validate again, return status to Pending and notify administrators | Complete the correction in the same workflow |
| PROP-06 Proposal outcome | Student | Approved or Rejected | Final recorded decision; Review comment and history; Submission details | Back to my proposals | Read the final decision after the next review | Show Approved or Rejected; preserve the review record and end the workflow | Have a clear outcome without chasing messages |

**Alternate and error paths**
- Invalid fields or file: stay on the form, show the reason and do not create a successful submission.
- Revision or rejection without a comment: keep the review open and require a comment.
- Direct approval: proceed from administrator review to Approved without the revision loop.
- Rejection: display the rejection and comment; do not silently treat it as a revision request.
- Attempt to open another student's proposal or file: deny access without revealing its content.

**Acceptance checkpoints**
- Submission and resubmission both produce Pending, not Approved.
- Student status labels agree with the administrator's stored decision.
- Only the authorized administrator review action changes the decision.
- Under Review is listed in the proposal schema; its trigger must be defined before implementation.
- Approved means the decision recorded by this portal; the storyboard does not establish additional institutional approval authority.

## Journey 3 Request and receive a letterhead

**User goal:** A student requests an official MPP letterhead and downloads the issued document.

LTR-01 My letterhead requests (Student) → LTR-02 Request MPP letterhead (Student) → LTR-03 Request status (Student) → LTR-04 Process letterhead (MPP Administrator) → LTR-05 Issued letterhead (Student) → LTR-06 My letterhead requests (Student)

| Scene | Actor | State | Screen shows | Primary action | User action | System response | Intended experience |
|---|---|---|---|---|---|---|---|
| LTR-01 My letterhead requests | Student | Own requests | Purpose and template; Requested date; Status and issued file | Request letterhead | Open Letterhead and start a request | Show the student's requests and the request form | Locate previous documents and the new-request action together |
| LTR-02 Request MPP letterhead | Student | Not submitted | Template type; Date needed; Purpose and recipient | Submit request | Choose a template and enter required details | Validate and save a valid request as Pending | Know which information the administrator needs |
| LTR-03 Request status | Student | Pending | Request recorded; Purpose and template; Awaiting processing | Back to my requests | Read the confirmation and return later | Show status without offering an unissued document | Trust that the request was received |
| LTR-04 Process letterhead | MPP Administrator | Pending request | Student and request details; Template and purpose; Issue or reject | Issue letterhead | Review and issue the authorized PDF, or reject | Record the issuing administrator and time; issued request gets an authorized download | Keep document issuance under administrator control |
| LTR-05 Issued letterhead | Student | Issued | Request details; Issued date; Official PDF | Download PDF | Open the issued request and download | Check ownership and serve the file through a protected download | Receive the correct document from a trusted location |
| LTR-06 My letterhead requests | Student | Document available | Issued request retained; Download available; Other request statuses | View issued request | Return to the list when needed again | Keep the issued request in the student's own records | Find the document again without a new request |

**Alternate and error paths**
- Missing purpose or template: identify the missing field before accepting the request.
- Rejected request: show Rejected; no PDF download is available.
- Pending request: show Pending; no active Download PDF action.
- Unauthorized file link: deny access.

**Acceptance checkpoints**
- The student cannot issue their own letterhead.
- The issue action records the administrator and issue time.
- Only the requesting student and authorized administrators can access the private document.
- Whether issuance generates a PDF from a template or attaches an approved PDF is an implementation detail to confirm.

## Journey 4 Publish and discover announcements

**User goal:** An administrator publishes a campus notice and students find its full details.

ANN-01 Manage announcements (MPP Administrator) → ANN-02 Announcement editor (MPP Administrator) → ANN-03 Campus announcements (Student) → ANN-04 Announcement details (Student) → ANN-05 Manage announcement (MPP Administrator)

| Scene | Actor | State | Screen shows | Primary action | User action | System response | Intended experience |
|---|---|---|---|---|---|---|---|
| ANN-01 Manage announcements | MPP Administrator | Administrator workspace | Draft notices; Published notices; Archived notices | Create announcement | Open Announcements and start a notice | Open the authoring form | Separate unfinished notices from published information |
| ANN-02 Announcement editor | MPP Administrator | Draft | Title; Announcement content; Expiry date | Publish announcement | Enter the notice and publish when ready | Validate content and save publication state and author | Understand what students will receive |
| ANN-03 Campus announcements | Student | Published notices | Latest notice first; Title and publication date; Content excerpt | Read more | Open the feed or reload after publication | Display published, unexpired notices in date order | Find newest information without searching messaging groups |
| ANN-04 Announcement details | Student | Notice opened | Full title; Publication date; Complete content | Back to announcements | Open and read the selected notice | Show the complete announcement with a route back | Understand the message and return without losing context |
| ANN-05 Manage announcement | MPP Administrator | Published | Existing title and content; Expiry date; Publication status | Archive notice | Update or archive a notice when no longer current | Record the change; archived/expired content leaves the feed on next load | Keep the student feed current |

**Alternate and error paths**
- Empty title or content: show field errors and prevent publication.
- No published notices: show an understandable empty-feed message.
- Draft, archived or expired notice: do not expose it as an active student announcement.
- Script-like content: display safely; do not execute it.

**Acceptance checkpoints**
- Students can read but cannot publish announcements.
- A publication is visible after page load; no live push messaging is promised.
- Expiry and archive states are reflected consistently in the student feed.

## Journey 5 Recruit and register volunteers

**User goal:** An administrator opens a program and a student registers once while places are available.

VOL-01 Create volunteer program (MPP Administrator) → VOL-02 Volunteer programs (Student) → VOL-03 Volunteer opportunity (Student) → VOL-04 Registration outcome (Student) → VOL-05 Program registrations (MPP Administrator) → VOL-06 Volunteer programs (Student)

| Scene | Actor | State | Screen shows | Primary action | User action | System response | Intended experience |
|---|---|---|---|---|---|---|---|
| VOL-01 Create volunteer program | MPP Administrator | New program | Title, duties and venue; Event date and deadline; Number of slots | Open registration | Enter requirements and open registration | Validate and store the program as open with capacity and deadline | Define the opportunity clearly before recruiting |
| VOL-02 Volunteer programs | Student | Programs available | Title and venue; Event date and deadline; Available places | View program | Browse and open an opportunity | Show details and whether registration is available | Choose using practical details |
| VOL-03 Volunteer opportunity | Student | Registration open | Description and duties; Schedule and location; Capacity and deadline | Register | Read the duties and register | Recheck availability, deadline and duplicates before accepting | Know the commitment before signing up |
| VOL-04 Registration outcome | Student | Registered | Registration recorded; Program and event details; Registered status | Back to programs | Read the successful result | Save one registration and show Registered instead of another Register action | Know the place is recorded |
| VOL-05 Program registrations | MPP Administrator | Recruitment in progress | Program capacity; Registered students; Registration status | View registrations | Open the program's registration list | Show authorized registration records and recruitment status | Coordinate recruitment from one list |
| VOL-06 Volunteer programs | Student | Full or closed | Full program; Registration closed; Other opportunities | View another program | Return to browse after a program fills or closes | Show Full or Closed and prevent a new registration | Understand why registration is unavailable |

**Alternate and error paths**
- Already registered: show the existing Registered state and do not create a duplicate.
- Capacity filled during submission: explain that the program is full; do not confirm a place.
- Deadline passed or program closed: disable registration and show the reason.
- No open programs: show an empty state rather than a broken list.

**Acceptance checkpoints**
- One student has at most one active registration for the same program.
- Capacity is enforced when registration is submitted, not only when the page loads.
- Administrators create programs; students register.
- Cancellation and attendance statuses exist in the proposal schema, but their detailed journeys are not defined; they are not introduced here as extra commitments.

## Journey 6 Submit and track E-Aduan

**User goal:** A student submits a private report and checks its progress while administrators manage its status.

ADU-01 My E-Aduan reports (Student) → ADU-02 Submit new E-Aduan (Student) → ADU-03 Report received (Student) → ADU-04 Review E-Aduan (MPP Administrator) → ADU-05 My report details (Student) → ADU-06 Report outcome (Student)

| Scene | Actor | State | Screen shows | Primary action | User action | System response | Intended experience |
|---|---|---|---|---|---|---|---|
| ADU-01 My E-Aduan reports | Student | Own reports only | Report title and date; Current status; Open report details | Submit E-Aduan | Open E-Aduan and start a report | Show only the student's own reports and a new-report form | Understand that the report is private |
| ADU-02 Submit new E-Aduan | Student | Not submitted | Title and category; Location and description; Optional attachments | Submit E-Aduan | Describe the issue, add permitted evidence and submit | Validate fields and uploads; save the report as Open | Explain the issue without an administrative workflow |
| ADU-03 Report received | Student | Open | Submission recorded; Report details; Visible to authorized reviewers | View my report | Read the confirmation and open the report | Display saved content and status without publishing it to other students | Know the concern was recorded |
| ADU-04 Review E-Aduan | MPP Administrator | Open | Issue and category; Location and attachments; Priority and status | Update status | Review and set priority and progress status | Save the authorized update and record the action | Handle reports from a structured queue |
| ADU-05 My report details | Student | In Progress | Original report; Current progress status; Submitted date | Back to my reports | Return after the administrator update | Show the latest saved status on page load | Check progress without resubmitting |
| ADU-06 Report outcome | Student | Resolved or Closed | Final recorded status; Original details; Private record | Back to my reports | View after resolution or closure | Show the recorded outcome in the student's history | Recognize the report has reached an outcome |

**Alternate and error paths**
- Required description or category missing: show field errors; do not claim submission succeeded.
- Invalid attachment: explain the type or size restriction.
- Another student guesses the report or attachment URL: deny access.
- No reports yet: show the new-report action and a clear empty state.

**Acceptance checkpoints**
- Reports are not visible to other students.
- The owner is not given complaint-review permission by this storyboard.
- Open, In Progress, Resolved and Closed use consistent visible labels.
- No anonymous reporting, live chat or guaranteed resolution time is added.
- An administrator reply thread is not specified by the proposal's schema; this storyboard does not silently add one.

## Journey 7 Verify and manage accounts

**User goal:** The System Owner reviews registrations and maintains account access without performing MPP workflow decisions.

OWN-01 Owner dashboard → OWN-02 Pending registrations → OWN-03 Registration review → OWN-04 Manage users → OWN-05 Account status → OWN-06 Audit log (all System Owner)

| Scene | State | Screen shows | Primary action | User action | System response | Intended experience |
|---|---|---|---|---|---|---|
| OWN-01 Owner dashboard | Signed in as owner | Pending registrations; Manage users; Audit log | Verify new users | Open the dashboard and select pending registrations | Display the verification queue; do not substitute the admin dashboard | Focus on account governance |
| OWN-02 Pending registrations | Awaiting verification | Name and identity details; Email and requested role; Registered date | Review account | Select a student or administrator registration | Show the account's details for a deliberate review | See which person and role the decision affects |
| OWN-03 Registration review | Pending | Submitted identity details; Requested role; Approve or reject | Confirm decision | Approve or reject based on verified information | Save Active or Rejected and record in the audit log | Know that the decision changes access |
| OWN-04 Manage users | Account updated | Student / Admin / Owner; Active / Rejected / Suspended; Account details | Open user details | Find an account needing an access-status update | Show current role and status before a change | Avoid acting on the wrong account |
| OWN-05 Account status | Status change | Selected user's identity; Current status; Intended access change | Save account status | Review identity and change status when authorized | Apply status and record who changed it and when | Keep access management explicit and accountable |
| OWN-06 Audit log | Recorded action | Account action; Actor and target; Date and time | View log details | Check that the action was recorded | Display the entry without exposing passwords or secrets | Verify what changed and who did it |

**Alternate and error paths**
- No pending accounts: show an empty verification queue.
- Another owner action has already changed the account: show the latest state before another decision.
- Rejected or suspended users attempt login: block dashboard access.
- Student or administrator opens the verification route: deny access.

**Acceptance checkpoints**
- Only the System Owner verifies registrations and manages account status.
- The owner is not automatically granted proposal approval, letterhead issuance or complaint-review actions.
- The first owner account and privileged-role assignment require a separate implementation decision; a public Register as Owner action is not introduced.

## Journey 8 Notifications and accountability

**User goal:** Users return to a relevant record from a notification, and authorized reviewers inspect recorded actions.

SUP-01 Notification list (Student) → SUP-02 Related submission (Student) → SUP-03 Audit log (MPP Administrator) → SUP-04 Account audit entry (System Owner)

| Scene | Actor | State | Screen shows | Primary action | User action | System response | Intended experience |
|---|---|---|---|---|---|---|---|
| SUP-01 Notification list | Student | New status update | Proposal decision; Relevant record title; Read or unread | Open notification | Open a status notification | Show notifications addressed to the signed-in user | Know which submission needs attention |
| SUP-02 Related submission | Student | Current stored status | Submission title; Current decision; Administrator comment | View submission details | Follow the notification to its record | Check ownership and display the latest record, not a stale copy | Act from the original request's context |
| SUP-03 Audit log | MPP Administrator | Authorized audit access | Action and target; User responsible; Date and time | View log details | Open the audit log to check an action | Display authorized audit records | Trace a decision to its actor and time |
| SUP-04 Account audit entry | System Owner | Account decision recorded | Account approval action; Owner and target user; Date and time | Back to audit log | Inspect an account-management entry | Show action metadata without granting unrelated private-record access | Verify governance actions without crossing role boundaries |

**Alternate and error paths**
- No notifications: show a clear up-to-date empty state.
- A related record is no longer available or accessible: show an understandable unavailable state without leaking its content.
- A student opens the audit route: deny access.

**Acceptance checkpoints**
- Status changes appear on page load or refresh; no live push service is implied.
- Notifications link only to records the recipient is allowed to access.
- Administrator and owner audit access does not automatically override private module permissions.
- Email delivery is not a dependency of these journeys; the proposal's SMTP diagram can be resolved during implementation.

## Shared interaction rules

1. Show a clear page title, current status and one primary task action.
2. Validate on the server and explain errors beside the relevant fields; keep safe entered values. Show permitted upload types, size and count before selection.
3. Confirm success only after saving. Do not claim a submission succeeded when validation or saving failed.
4. Pair status colours with words such as Pending, Revision Requested and Approved. Colour alone must not carry meaning.
5. Provide readable keyboard focus, field labels, sufficient contrast and mobile touch targets. Collapse long lists into readable mobile rows without hiding the record title or status.
6. Let users return to the relevant list from detail screens. Empty states show the appropriate next action.
7. Distinguish an unavailable record from a successful outcome. Error pages must not reveal another student's private content.
8. Prevent accidental duplicate submissions and preserve a clear loading state while an action is being processed.
9. Status notifications lead to authorized records. Audit visibility does not override module privacy.
10. The storyboard assumes a signed-in authorized user for protected journeys. Session expiry returns the user to sign in with an understandable message.

## Details to settle during implementation

These are small implementation decisions left open by the accepted proposal, not a request to reopen its scope.

- The supported administrator/owner login identifier when no matric number is assigned.
- Trusted initial System Owner setup and controlled assignment of privileged roles.
- The trigger for the Under Review proposal state and the preservation of revision material.
- Generation versus authorized upload of letterhead PDFs, and persistence of the visible Date Needed field.
- Exact per-module file limits and final error wording.
- Whether status email accompanies in-app notifications.
- Student cancellation / attendance interactions and administrator report replies are not expanded in this version.
- Final approval authority, retention rules and identity-verification evidence follow confirmed MPP/USIM arrangements.

## Development handoff for Claude

Use this storyboard together with MPP_USIM_Portal_FYP_Corrected.docx. Implement one journey at a time. Preserve the proposal's six-module scope and role boundaries. Use the scene identifiers in your implementation checklist and screenshots. Build the normal path and its listed error paths together. Return working screenshots, the implemented scene IDs, validation results and any unresolved implementation decision before starting the next journey. Do not invent institutional authority or research results. Suggested order: account access and owner verification; proposal workflow; announcements; letterhead; volunteering; E-Aduan; shared notification and audit polish.

## Source

Main reference: C:\Users\alif2\OneDrive\Desktop\MPP_USIM_Portal_FYP_Corrected.docx. Section and test-case references above point to that accepted document.
