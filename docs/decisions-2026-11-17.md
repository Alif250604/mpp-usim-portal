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
| — | SUS benchmark source | Mean SUS of 68 as the benchmark (Sauro, J. 2011. *A Practical Guide to the System Usability Scale*. Denver, CO: Measuring Usability LLC) | UAT pack, workbook |

**Still to fill in by the researcher** (personal details, or not yet decided):
- **UAT pack part B:** researcher name, programme and faculty; the researcher's USIM e-mail; the researcher's name on the consent form (part C).
- **Part J1:** the name of the previous semester.
- **Part J2:** how the portal processing-time exercise runs: how many sample proposals, who submits, who decides, and over what period.
- **Still external:**
  - a real server, domain and certificate;
  - an SMTP account, needed to verify real e-mail delivery;
  - the go-ahead to publish.
