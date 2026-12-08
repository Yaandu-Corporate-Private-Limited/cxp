# Prioritised implementation backlog

P0 is pilot core or a release gate, P1 is a planned pilot enhancement or conditional capability, P2 follows the pilot. Each row is independently assignable once its named interface or prerequisite is available. Every task includes its automated evidence and corresponding documentation update.

| Task | Priority | Work package | Depends on | Acceptance artifact |
|---|---|---|---|---|
| S1.1 | P0 | Pin runtime, initialise Laravel/Vue and Compose with NGINX, PostgreSQL and Redis | S0 approval, ADR 0003 | Clean reproducible build and readiness evidence |
| S1.2 | P0 | Sanctum login, recovery, MFA, revocation and login limits | S1.1 | Authn feature and negative tests |
| S1.3 | P0 | Staff shell, design primitives and organisation profile/setup bootstrap | S1.1 | Responsive browser and settings tests |
| S1.4 | P0 | Audit ledger, CI and PHP, TypeScript and browser test gates | S1.1 | Audited mutation and green CI |
| S2.1 | P0 | Branch hierarchy, hours, holiday and department mapping | S1.3 | Hierarchy tests |
| S2.2 | P0 | User invitations, lifecycle, sessions, preferences and delegation | S1.2 | Lifecycle and revocation suite |
| S2.3 | P0 | Scoped role matrix, policies and safe query patterns | S2.1, S2.2 | Denial suite across scopes |
| S2.4 | P0 | Industry templates, configurable taxonomy/service mapping and branding | S2.1 | Healthcare and alternate template tests |
| S3.1 | P0 | Feedback, consent, events, retention and private evidence metadata | S2.4 | Schema and intake idempotency suite |
| S3.2 | P0 | Portal form, QR, widget, manual and telephone entry | S3.1 | Mobile intake and accessibility journey |
| S3.3 | P0 | Inbox list/board, search, filters, bulk and manual triage, notes and duplicate review | S3.1, S2.3 | Scoped inbox suite |
| S3.4 | P0 | Source adapter contract, health metadata and synthetic Google fixture | S3.1 | Adapter capability and offline tests |
| S4.1 | P0 | FastAPI contract plus providers, redaction, versions and resilience | S3.1 | Schema, timeout and fallback tests |
| S4.2 | P0 | Aspect recommendations, route/legal boundaries, manual queue and corrections | S4.1, S3.3 | Review and critical routing tests |
| S4.3 | P0 | Synthetic EN/TA/mixed corpus, baseline and high-risk evaluation | S4.1 | Reproducible evaluation report |
| S5.1 | P0 | Cases, tickets, ownership, scoped list/board and detail | S3.3, S2.3 | Multi-ticket invariant tests |
| S5.2 | P0 | Assignment rules, workload/round-robin, backup and audited transfers | S5.1 | Concurrency and scope tests |
| S5.3 | P0 | Investigation, comments, activities, dependencies and scanned attachments | S5.1 | Lifecycle and evidence access tests |
| S6.1 | P0 | Versioned workflow and policy-driven transition form | S5.1 | History and transition suite |
| S6.2 | P0 | Calendar/SLA engine, deadlines, pauses, escalation and reminders | S6.1 | Calendar and duplicate escalation suite |
| S6.3 | P0 | Outbox notices, templates, approval routing, in-app/email and Reverb | S6.1 | Delivery and channel authorisation suite |
| S7.1 | P0 | Public/private separation, drafting, review, rework and approval history | S6.3 | Sensitive content and version tests |
| S7.2 | P0 | Corrective action, supporting evidence, independent verification, case closure checks | S5.3, S6.1 | Evidence and parent closure tests |
| S7.3 | P0 | Private customer communication and permitted resolution projection | S7.2 | Projection contract |
| S8.1 | P0 | OTP and anonymous tracking, case-bound sessions and customer messaging | S7.3 | Access and abuse tests |
| S8.2 | P0 | Surveys, follow-ups, validation, reopening and unverified closure | S8.1 | Customer decision and silent-close tests |
| S9.1 | P0 | Shared metric definitions, reusable drill-down and quick action views | S5.1–S8.2 event contracts | Reconciled metrics tests |
| S9.2 | P0 | Executive, branch, department, CX and quality reporting and exports | S9.1 | Role scope and export access tests |
| S10.1 | P1 | Separately approved Google reads or publish, gated by capability | Google decision, S3.4, S7.1 | Approval record and expiry/disconnect test |
| S10.2 | P0 | API and webhooks, monitoring, retention jobs and audited deletion | S3.4, S8.2 | Contract, signature, purge and restore tests |
| S10.3 | P0 | Supported runtime, image signing and scans, performance, installation, upgrade and rollback | S1.1, stable data contracts | Release rehearsal evidence |
| S11.1 | P0 | E2E, accessibility, visual QA, AI evaluation and technical hardening closure | S1–S10 | Pilot acceptance report |
| S11.2 | P0 | Synthetic demo, UAT, training and authorised pilot deployment | S11.1, pilot approvals | Signed UAT and operator handover |
| S12.1 | P2 | CAPA, recurrence cohort, root cause and volume-based effectiveness | S9.1 | Pre/post effectiveness verification |
| S12.2 | P2 | Verified recognition and approved notifications | S4.2 | Approval tests |
| S12.3 | P2 | Approved email, SMS and WhatsApp adapters and scheduled reports | S6.3, S9.2 | Provider and permission tests |
| S13.1 | P2 | Read-only assistant and evidence linking | S9.2, S12.1 | Scoped retrieval and grounding tests |
| S13.2 | P2 | Enterprise SSO, visual workflow designer, advanced reports and integration framework | S6.1, S9.2 | Config and upgrade tests |
| S13.3 | P2 | Additional industry templates and offline licence evaluation | S2.4 | Cross-industry and disconnected acceptance |

## Sprint 0 review work packages

These items govern the architecture review baseline. Existing implementation can supply evidence.

| Task | Priority | Owner | Work package and acceptance artifact |
|---|---|---|---|
| R0.1 | P0 | Product and domain architecture | Approve strict case closure, aspect lineage and versioned resolution contract. Supply transaction and race evidence for PostgreSQL. A01, A05, A06 |
| R0.2 | P0 | Security and platform | Approve grant semantics, negative matrix, independently scoped customer credentials and two-installation isolation. Supply revocation and boundary evidence. A02 |
| R0.3 | P0 | Privacy and operations | Approve data map, holds, evidence/derived-store deletion and quarantined restore. Supply a synthetic lifecycle rehearsal. A03 |
| R0.4 | P0 | Product and safety | Approve generic safety floor and industry pack ownership. Supply healthcare and non-healthcare contract evidence. A04 |
| R10.1 | P1 | Integration and privacy | Resolve Google project, capability and derived-data policy. Supply written decisions and conditional activation evidence. A08 |
| R10.2 | P0 | Platform and QA | Prove scoped list, intake, report and timer workload at pilot sizing. Record supported storage, signed upgrade and recovery results. A07 |
| R11.1 | P0 | Product and QA | Trace mandatory journeys, configuration changes, service reporting and accessibility to tests, owners and release evidence. A06, A09 |

R0.1 implementation evidence is recorded in the [case closure remediation report](../progress/sprint-00-case-closure.md). The [traceability follow-up](../progress/sprint-00-traceability.md) verifies review-to-ticket lineage. Architecture sign-off remains open.

R0.2 has [application-level revocation and two-instance evidence](../progress/sprint-00-access-isolation.md). Local Compose evidence covers PostgreSQL, Redis, private storage and backup isolation. Security and platform sign-off and any site-specific managed-service verification remain open.

R0.3 has [synthetic quarantine expiry replay evidence](../progress/sprint-00-privacy-lifecycle.md). Approved retention durations and hold precedence, coordinated object deletion with retries, and early-erasure replay remain open.

R0.4 has [versioned industry classifier evidence](../progress/sprint-00-industry-rules.md). The [traceability follow-up](../progress/sprint-00-traceability.md) verifies two-industry workflows and model-assisted provenance. Safety and product sign-off remain open.

R10.2 has a [100,000-record PostgreSQL query baseline](../progress/postgres-workload-rehearsal.md). Local authenticated inbox, staff intake and queue measurements are recorded. Both p95 targets were exceeded. Production-equivalent public intake, queue and recovery tests remain open.

### Automatic routing follow-up

- Implemented locally: open cases and departmental tickets from actionable first-party classification, with scoped feedback context, category labels, and routing acceptance or rejection.
- Pending deployment: apply the routing decision migration and verify scheduled classification and department mappings on the deployment target with synthetic feedback. The migration does not infer an automatic origin for existing tickets without recorded routing provenance.
