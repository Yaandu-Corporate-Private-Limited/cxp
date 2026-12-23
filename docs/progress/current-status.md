# Sprint 0 status

**HOLD.** Sprint 0 exit and Sprint 1 continuation require sponsor approval. The repository contains later product code whose acceptance remains subject to the gate.

## Built and verified

[Post-deployment cached comparison](../qa/post-deployment-navigation.md) covers 72 staff navigations and scoped header previews with a report-outage fallback.

[Cached navigation](../qa/cached-navigation.md) covers 72 authenticated page loads, earlier staff session checks and concurrent organisation reads.

[Hostinger performance audit](../qa/hostinger-performance.md) records authenticated timings for 24 staff views at three widths and the follow-up work on startup, notices, dashboards and feedback analysis.

[API performance and pagination](../qa/api-performance.md) reduced six local navigation samples from 66 requests to 27. The preview uses the existing PostgreSQL database. Production timings remain unverified.

22 December 2026 · [Organisation onboarding and ongoing configuration](../qa/organisation-onboarding.md) separated and verified on the local preview.

- The committed baseline includes scoped staff roles, first-party feedback and classification, cases and tickets, escalation, customer tracking and reports.
- [Baseline evidence](baseline-20261210.md) lists the tested commit, commands, results, skips and classifier mismatches.
- [Remediation R1](remediation-r1.md) records the route inventory, scoped access fixes and negative tests. The inventory covers 149 Sanctum routes and 41 reviewed exceptions. Foundation CI runs it through the Laravel feature suite. The final PostgreSQL suite passed 99 tests, and the focused A02 and concurrency run passed 25.
- No production operation or third-party integration activation forms part of this remediation.

## Independent review findings

| Finding | Disposition |
|---|---|
| A01 | Mandatory-child closure and creation/reopen serialization exercised on the three database engines. Dependency mutation and remaining scope/design decisions still need acceptance. |
| A02 | Exact route inventory and targeted denial evidence added for staff, customer, attachment, report and asynchronous boundaries. Security owner approval of the authorization model and a full storage/log/consent review remain open. |
| A03 | Existing expiry and restore evidence is partial. Retention ownership, legal hold precedence, derived data, erasure verification and restore approval remain open. |
| A04 | Existing healthcare and hospitality evidence is partial. Approve versioned industry policy separation and rollback evidence. Classifier rules were outside this remediation. |
| A05 | Branch-owned scope is the current implementation. Canonical model approval and a full activity/workflow/lineage constraint review remain open. |
| A06 | Existing versioning and resolution tests cover parts of the lifecycle. Exact revision, silence, DST and replay acceptance still need consolidated evidence and sign-off. |
| A07 | Current main CI includes disposable recovery and isolation checks. Production workload, queue pressure and external-store recovery acceptance remain open. |
| A08 | Google stays disabled. Capability-specific access and data rights require explicit approval. |
| A09 | The baseline includes responsive browser tests. Full screen-reader, consent, versioning, reporting and commercial upgrade evidence remains open. |

## Known limits

The route inventory verifies classification and middleware coverage. Exhaustive behavior tests across route, input and grant combinations remain open. Credential timeboxing provides a response floor. Infrastructure-specific timing equivalence remains unverified. Existing WebSocket subscriptions persist after a grant change. Ticket delivery and future subscriptions recheck live grants, and refresh events carry only a refresh flag.

[Archived pre-remediation status](archive/pre-remediation-r1-status.md)

## Console refresh · 17 December 2026 (in progress)

Apply the supplied HTML and PNG references to existing Vue workflows. Use bundled Inter for the default interface, preserve saved font choices and retain role-aware controls. Use existing scoped API responses only. Prototype-only controls and sample records are not product data. Local database verification and database-backed tests require MySQL per the current request. No schema or contract changes.

Local preview clarification, 17 December 2026. Use the existing PostgreSQL Compose service locally and MySQL on the server. Local preview of 24d7d36 verified at http://localhost:8080/login. See staff-redesign-parity.md for deployment limits.

## Full console reference review · 17 December 2026

Extend the refresh to all 62 supplied reference states, including authentication, portal, system settings and operational actions. Preserve existing permissions and supported workflows. Use live read-only summaries for configuration owned by deployment. Do not invent approval actions, data or external integrations. Use a private disposable PostgreSQL cluster for synthetic QA and the existing Compose PostgreSQL service for the local preview.

Local preview updated at http://localhost:8080/login using compose.preview.yaml. See [the reference review](../qa/console-reference-review.md) for screen mappings, QA results, mocked states and differences from the prototype. The existing backend limits some actions and configuration to read-only views. No external release.

18 December 2026. Compared 62 reference pairs and revised the staff, account entry and portal layouts. Restored the local web preview with existing PostgreSQL and verified the served frontend. See [review notes](../qa/console-reference-review.md#side-by-side-review-18-december-2026) for visual differences and test coverage.

18 December 2026 · C0 audit complete against 55a87fd. [62 references](../design/redesign-audit-2.md) mapped to 41 alignment tasks, 12 evidence gaps and 9 dependencies. [Implementation plan](../design/redesign-plan-2.md) starts with shared tokens. [Baseline and limitations](ui-redesign-2.md). No application change or release in C0.

18 December 2026 · C1 shared tokens deployed locally. [C1 measurements and follow-ups](ui-redesign-2.md#c1--18-december-2026) cover the six requested examples and mobile workspace. C2 is the next planned batch.

18 December 2026 · C2 shared controls deployed locally. See [verification and remaining differences](ui-redesign-2.md#c2--18-december-2026).

18 December 2026 · C3 staff shell and screen 48 deployed locally. See [verification and scope](ui-redesign-2.md#c3--18-december-2026).

18 December 2026 · C4 authentication screens 27–30 deployed locally. See [checks and reference differences](ui-redesign-2.md#c4--18-december-2026).

18 December 2026 · C5 customer screens 31–38 deployed locally. See [test coverage and deployment notes](ui-redesign-2.md#c5--18-december-2026).

19 December 2026 · C6 Tamil feedback deployed locally. Native review is pending. See [screen 62 evidence and launch checks](ui-redesign-2.md#c6--19-december-2026).

19 December 2026 · C7 workspace, dashboard and notices deployed locally. See [scope, fixture setup and evidence](ui-redesign-2.md#c7--19-december-2026).

19 December 2026 · C8 feedback inbox, classification review and channels deployed locally. See [visual differences and verification](ui-redesign-2.md#c8--19-december-2026).

19 December 2026 · C9 case and ticket queues and ticket detail deployed locally. See [scope, visual differences and checks](ui-redesign-2.md#c9--19-december-2026).

19 December 2026 · C10 assignment, creation and confirmation dialogs deployed locally. See [scope, visual differences and checks](ui-redesign-2.md#c10--19-december-2026).

21 December 2026 · [Final responsive review](../qa/final-responsive-review.md) covered all 62 screens and the reopening attachment fix on the local preview.

21 December 2026 · Eight post-C19 workflows deployed locally and reviewed at three widths. See [workflow checks and operating limits](../qa/backend-screen-gaps.md).

21 December 2026 · C19 local release review completed at `fe41268`. See [current decisions and all 62 screens](../qa/c19-release-review.md). External release remains on hold.

21 December 2026 · C18 responsive review and keyboard scrolling deployed locally. See the [comparison register](../qa/c18-responsive-review.md). See C19 above for the current review.

21 December 2026 · C17 mobile workspace and ticket detail screens 60–61 deployed locally. See [verification and differences](ui-redesign-2.md#c17--mobile-workspace-and-ticket-detail--2026-12-21).

21 December 2026 · C16 role editor and account security screens 58–59 deployed locally. See [checks and API limitations](ui-redesign-2.md#c16--roles-and-account-security).

21 December 2026 · C15 organisation, operations and recognition screens 49–55 deployed locally. See [checks, API limitations and container notes](ui-redesign-2.md#c15--administration-and-recognition).

21 December 2026 · C14 setup, deadlines and improvement screens 45–47 deployed locally. See [mapping, checks and API limitations](ui-redesign-2.md#c14--21-december-2026).

21 December 2026 · C13 administration screens 19–25 deployed locally. See [verification and fixture limitation](ui-redesign-2.md#c13--21-december-2026).

21 December 2026 · C12 reporting screens 12–18 deployed locally. See [checks and schedule limitations](ui-redesign-2.md#c12--21-december-2026).

19 December 2026 · C11 case resolution, validation and ticket queues deployed locally. See [scope, remaining dependencies and checks](ui-redesign-2.md#c11--19-december-2026).

## Reports performance follow-up

[Production baseline and verification procedure](../qa/reports-latency.md) for the scoped Reports summary and compact notices. Sprint approval status is unchanged.
