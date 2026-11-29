# Functional and non-functional requirements

Use the [24-module inventory](module-inventory.md) and [task backlog](product-backlog.md) for implementation traceability.

- **FR01 Configuration.** Single organisation profile with logo, terminology, locale, contact and feature settings. Branch and department hierarchy, calendars, holidays, time zone, mappings, supervisory and backup roles. Version templates and preserve historical labels on records. Seed the healthcare department and category sets in the brief. Allow an administrator to configure an equivalent template for a different industry.
- **FR02 Identity.** Support invitations, deactivation, session revocation, lockout, recovery, MFA, scoped and multiple memberships, preferences and time-bound delegation. Check scope during API requests, queue execution, downloads and broadcasts.
- **FR03 Intake.** Mobile-first first-party forms with consent revision, configurable questions, service ratings, optional evidence, anonymous option, verified identified option, QR links and an embeddable website form. Staff intake covers manual and telephone channels. Store provenance, delivery status and idempotency. Provide inbox list, board, advanced filters, search, notes, duplicate suggestions and bulk triage.
- **FR04 Intelligence.** Separate multilingual aspect recommendations from accepted human corrections. Support sentiment, summaries, service and taxonomy mapping, priority and severity, actionability, privacy flags, confidence and recognition. Classification has a manual path and a rules fallback. Retain processing metadata and correction history.
- **FR05 Operations.** Create one parent case and multiple scoped tickets. Record responsible owners, assignments, dependencies, investigation findings, evidence, comments, changes, escalation and closure decisions. Route by configurable mappings, priority, keywords, availability, round robin or workload with explicit reassignment history.
- **FR06 Time and workflow.** Version rules, transitions, calendars and SLA timers. Require appropriate permissions, fields and approvals. Track acknowledgement, first response, investigation, containment, corrective action, resolution and follow-up. Pause with reason, alert before breach and notify each escalation level idempotently.
- **FR07 Resolution.** Separate private messages, internal notes, corrective actions and public drafts. Support versioned approval and publication history. Customers can track, reply, attach, validate and request reopening using a scoped verified grant. Record response attempts and unverified administrative closure.
- **FR08 Management.** Role-specific dashboards and action centre with drill-down, export controls and denominator definitions. Measure service improvement by comparing pre/post rates with stated windows and volume. Later CAPA includes Five Whys, preventive actions and scheduled evidence reviews. Recognition requires human verification and approval.
- **FR09 Governance and operation.** Setup wizard, retention, consent, deletions and holds, audit and support access, service health, backup and restore, upgrades and rollback. External adapters require capability-by-capability approval. Editions use local flags with an optional future offline licence.
- **FR10 Assistant.** Later authorised read-only retrieval over scoped records. Cite permitted records, surface uncertainty, and audit tool access without retaining sensitive prompt text.

## Proposed measurable non-functional targets

| Area | Pilot planning baseline | Evidence |
|---|---|---|
| Performance | Staff list p95 ≤ 750 ms and intake p95 ≤ 1 s at 50 concurrent sessions with 100,000 synthetic feedback records. Measure on agreed pilot sizing with AI asynchronous | Repeatable load run and query plans |
| Recovery | Initial RPO ≤ 24 h and RTO ≤ 4 h, subject to customer agreement | Timed recovery to a clean environment |
| Availability | Proposed 99.5% monthly at the edge, tracked per installation with a documented maintenance policy | Probe history and operating agreement |
| Accessibility | WCAG 2.2 AA target with keyboard, screen reader and responsive checks | Automated and manual evidence |
| Isolation | One environment's credentials and data cannot reach another. All record access and aggregates follow scoped authorisation | Negative tests and deployment inspection |
| Restricted network | First-party intake and staff workflows with local dependencies and no public egress. External channels depend on customer infrastructure | Network-restricted acceptance exercise |
| Observability | Per-installation metrics, liveness/readiness, queue lag and backup alerts with minimal data. Telemetry disabled by default | Redaction and egress checks |
