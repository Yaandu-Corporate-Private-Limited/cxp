# Sprint 11 technical pilot rehearsal

The workspace now moves keyboard focus to the main content after route changes. The skip link jumps directly to content without creating a history entry. Navigation starts at the top of a new page and restores the saved position on history traversal. Browser coverage exercises skip-link activation and report navigation at five viewport sizes.

Backend regressions cover manual staff triage and ticket creation during classifier failure. A critical input containing untrusted instructions creates neither a case nor a ticket and publishes no response. The AI evaluation adds a separate synthetic pilot set and reports instruction-flag outcomes. Reviewers can reproduce the synthetic journey with the [pilot UAT and operator handover](../qa/pilot-uat.md).

## Mandatory journeys

| Journey | Technical evidence |
|---|---|
| E01 | Casework test produces two tickets and one recognition from reviewed aspects |
| E02 | Workflow test records one escalation and notice despite replay |
| E03 | Casework and resolution tests block closure with mandatory work outstanding |
| E04 | Resolution and evidence tests enforce scanned input, independent review and release gating |
| E05 | Customer portal test and browser journey verify rejection and parent reopening, with reassignment tested on the backend |
| E06 | Customer portal test records follow-ups and an unverified closure |
| E07 | Casework, reporting and evidence tests constrain cross-branch, department and file access |
| E08 | AI outage regression proves manual intake processing, triage, case and ticket creation |
| E09 | Operations test rejects altered webhook requests and deduplicates signed event replay |
| E10 | AI and workflow tests reject untrusted action instructions and require human decisions |
| E11 | Resolution tests block public review of text containing sensitive details |
| E12 | Retention tests prove cascading expiry for feedback, indexes and analysis. Coordinated deletion of linked private objects, case data and recovery media remains open |
| E13 | Workflow tests verify publication, version pinning and verification safeguards |

## Pilot gates

The initial supplemental rules evaluation detected one of three critical examples. The [classification follow-up](pilot-safety-classification.md) records the updated results. The missed reports described another person’s medication indirectly in English and Tamil. Keep human review and obtain approval of the safety benchmark and threshold before live use. Google access remains disabled. External image scanning, full screen-reader review, site-specific retention and recovery tests, signed UAT and deployment authorisation remain open.

## Verification

- PHPUnit passed 40 tests and 559 assertions on SQLite and PostgreSQL. The isolated Redis round trip also passed.
- Type checking, Vitest, Vite and Pint passed. Chromium passed 15 checks at five viewport sizes with synthetic accounts, including keyboard focus and the staff-to-customer workflow.
- The six Python service tests passed, and both synthetic evaluations ran in the locked local environment.
- The updated local Compose stack passed database, queue and HTTP readiness checks. This rehearsal used local development and disposable fixtures.
