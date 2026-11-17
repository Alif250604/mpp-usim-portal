# Project decisions (17 November 2026)

On 17 Nov 2026 the student researcher decided to make these decisions personally instead of waiting for supervisor approval. Each one is recorded here as **decided by the researcher**. The supervisor may still review them when assessing the thesis.

| # | Topic | Decision | Applied in |
|---|---|---|---|
| 1 | Performance workload and targets (Table 5.2) | 50 concurrent users; 95 % of requests under 3 s; errors under 1 %. Scenarios: sign-in, announcement feed, proposal submission | `tests/Performance/run.ps1` defaults; the readiness report |
| 2 | UAT sample | **5 MPP executives and 15 USIM students** (the low end of the thesis plan). Volunteers recruited by invitation (convenience sampling) | UAT pack A1; `UatSeeder` run with `UAT_STUDENTS=15`, `UAT_EXECUTIVES=5` |
| 3 | Ethics and consent | **No formal ethics approval sought.** The researcher judged it not required for an anonymous usability test that uses fictional data only. Every participant signs the consent form (part C). *This is the researcher's reading of the rules. If faculty rules require approval, apply for it before the sessions* | UAT pack A1, B (Ethics row) |
| 4 | Where UAT runs | **On the facilitator's laptop, in person**, using the local HTTPS staging. Nothing is published | UAT pack; staging database `mpp_usim_portal_uat` |
| 5 | Manual baseline | **10 past proposals from the previous semester**, from MPP proposal files, e-mail and WhatsApp records. Measured from first receipt to final decision, in calendar days. The researcher collects the real dates; none are estimated or invented | UAT pack J1 (N = 10) |
| 6 | Processing-time target | **At least 50 % reduction** against the median manual time | `UAT_Results.xlsx` Summary!C42 |
| 7 | Consent forms and code list | Paper consent forms in a locked drawer; the code-to-account list in an encrypted folder on the researcher's laptop. **Both destroyed once the FYP is graded and final** | UAT pack A7 and B |
| 8 | Backups on a real server | **Weekly, keeping the last 4 weeks**, with one copy off the server. Up to a week of work could be lost; the researcher accepted that | Deployment guide §11 |
| 9 | Features added after the phone walkthrough (outside the original thesis scope) | (a) Students can cancel their own volunteer registration until the day before the event; the place is released and the record kept as Cancelled. (b) Volunteer programs can have a poster image, plus a message and a WhatsApp group link that only registered volunteers see. (c) The MPP can attach the signed approval document (PDF, JPG or PNG, up to 10 MB) when approving a proposal, or later; the student is notified and can download it. (d) Announcements can have a poster image. Posters: JPG, PNG or WebP, up to 5 MB, never SVG | Migration `2026_11_18_000200`; `PostersCancellationAndApprovalDocumentTest`; database report §8. **The thesis chapters (scope, Table 4.1, schema) need matching updates** |
| 10 | User acceptance testing (18 Nov 2026) | **UAT will not be run.** No sessions, so no participants, consent, task results, SUS scores or portal processing times; none may be estimated or invented. The prepared UAT pack, workbook and seeded staging database are kept unchanged. This replaces the UAT parts of items 2–7 for the evaluation. *The researcher should check that the faculty FYP rules accept an evaluation without UAT* | Readiness report (UAT rows and verdicts); Chapter 5 must report Table 5.2 usability and processing-time criteria as not evaluated |
| 11 | Account approval (18 Nov 2026) | **Student registrations are active at once** and signed straight in; no System Owner approval. **MPP Administrator requests still need System Owner approval** (TC-04 unchanged), so public registration never creates an active administrator. Accepted risk: the portal does not prove ownership of the e-mail or matric number, so an impostor student account works until the Owner notices. Recovery: the Owner suspends it, then releases its identifiers (release now allowed for suspended as well as rejected accounts) so the genuine student can register | `RegisterController`, `AccountService::releaseIdentifiers`; `RegistrationTest`, `ImpersonatedRegistrationTest`. **Thesis: Journey 1 / AUTH-03 and the verification description need updating** |
| — | SUS benchmark source | Mean SUS of 68 as the benchmark (Sauro, J. 2011. *A Practical Guide to the System Usability Scale*. Denver, CO: Measuring Usability LLC) | UAT pack, workbook |

**Still to fill in by the researcher** (personal details, or not yet decided):
- **UAT pack part B:** researcher name, programme and faculty; the researcher's USIM e-mail; the researcher's name on the consent form (part C).
- **Part J1:** the name of the previous semester.
- **Part J2:** how the portal processing-time exercise runs: how many sample proposals, who submits, who decides, and over what period.
- **Still external:**
  - a real server, domain and certificate;
  - an SMTP account, needed to verify real e-mail delivery;
  - the go-ahead to publish.
