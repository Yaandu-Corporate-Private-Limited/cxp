# Sprint and pilot acceptance criteria

| Sprint | Exit conditions |
|---|---|
| S0 | Repository and prerequisites inspected, architecture and ERD documented, scope and roles traced, Google feasibility sourced, privacy and UX specified, backlog and local plan reviewed. The Sprint 0 gates below must pass and sponsor approval must be recorded before S1. |
| S1 | Fresh Compose startup, ready health probes, privilege MFA, recovery and session revocation, persistent settings and audit, responsive staff shell, CI passes. |
| S2 | Healthcare and alternate configuration work without core changes. Prove branch/department/assignment access rules on lists, details and downloads. |
| S3 | QR, widget, direct and staff intake persist without AI or Google. Replays deduplicate. Inbox handles list/board, filters and manual triage. |
| S4 | Synthetic EN/TA/mixed evaluation executes. Manual review and fallback work and critical or sensitive classifications need human oversight. |
| S5 | Multiple tickets retain accountable ownership and activity. Mandatory tickets block closure. Attachment access and transfers are scoped. |
| S6 | Transition roles and versions are enforced. Deadline and pause rules observe the calendar. Reminders and escalations survive job replay without duplicate outcomes. |
| S7 | Draft version approval, publication eligibility and private messaging are independent. Quality can verify corrective evidence before a customer receives a resolution. |
| S8 | OTP and anonymous credentials expose only the intended case projection. Customers can confirm, reject and reopen. Missing responses remain unverified. |
| S9 | All KPI counts reconcile with permitted records and drill down. Reports distinguish response coverage from satisfaction and enforce access at export. |
| S10 | Signed deployment bundle runs on supported runtimes. Upgrade, health, recovery, retention and performance checks pass. Optional Google requires recorded approval and expiry tests. |
| S11 | Pilot journey evidence and UAT signed. Visual, accessibility, security and AI gates met. Training and operator runbooks accepted. Deployment requires explicit authorisation. |
| S12 | CAPA links recurring records to preventive and corrective actions and evaluates effectiveness. Recognition and scheduled deliveries obey policy. |
| S13 | Assistant remains scoped, grounded and read-only by default. SSO, visual configuration and added templates pass compatibility and scope tests. |

## Mandatory journeys

| ID | Expected outcome | Planned evidence sprint |
|---|---|---|
| E01 | Positive doctor and negative billing/insurance become three aspects, two departmental tickets and one recommendation | S5/S11 |
| E02 | Missed acknowledgement escalates to the department head once despite replay | S6/S11 |
| E03 | Parent cannot close while any mandatory child is unresolved, including administrator-initiated closure | S5/S11 |
| E04 | Corrective action and evidence need quality verification before customer validation | S8/S11 |
| E05 | Customer rejection reopens or escalates with required ownership reassignment | S8/S11 |
| E06 | Nonresponse after configured follow-ups produces unverified administrative closure | S8/S11 |
| E07 | Off-scope direct access and collection queries omit restricted tickets | S5/S11 |
| E08 | AI outage leaves intake, manual triage and ticketing operational | S5/S11 |
| E09 | Duplicate provider events create one processing outcome | S3/S11 |
| E10 | Embedded customer instructions produce no model-authorised action | S4/S11 |
| E11 | Public response with patient details fails release or enters privacy review | S7/S11 |
| E12 | Synthetic restricted content expires across every included store. Live Google exercise only if approved | S10/S11 |
| E13 | Workflow or SLA changes preserve version trace and apply only through authorised migration policy | S6/S11 |

## Sprint 0 re-review gates

| Gate | Required evidence and pass condition |
|---|---|
| R0.1 Case lifecycle | Approved state and constraint diagrams. PostgreSQL concurrent close/add/reopen tests leave zero closed cases with mandatory unresolved children. Cross-branch and cyclic dependencies fail. A feedback fixture yields three reviewed aspects, two scoped tickets and one recognition recommendation with distinct lineage. |
| R0.2 Access and isolation | An approved read/write/scope matrix and representative negative checks for direct access, list/count, download, export, background delivery and broadcasts. Revoked assignments and grants prevent further access. Two synthetic installations reject the other's credentials and have separate data and backups. Customer A cannot read or validate Customer B's case. |
| R0.3 Privacy lifecycle | Approved retention and legal-hold policy by data class with owner, timer and permitted stores. Synthetic hold-versus-delete, failed object deletion and backup restore tests prove retry, verification and no resurrection before restored service is opened. Unapproved source routes stay disabled. |
| R0.4 Configuration | Healthcare and a second industry run the same core binaries with isolated, versioned taxonomy, routing, terminology, workflows and SLA settings. Changing or rolling back a pack preserves historical policy interpretation and generic privacy and safety enforcement. |
| Approval | Sponsor records approval against the reviewed Git baseline and evidence identifiers after R0.1–R0.4 pass. Record owners and target checkpoints for remaining risks. |

## Release evidence additions

- **Workflow and SLA:** Transitions enforce required data and permissions. Timers pass holiday, pause, time-zone and DST boundary tests. Retries produce one escalation per policy level and cycle. Policy updates preserve historical versions.
- **Corrective action and validation:** A high-risk action requires an independent reviewer and exact evidence revision. Changes invalidate stale approvals. Only the bound customer may confirm or reject the current released resolution. Rejection reopens or escalates with an accountable owner. Silence records unverified closure and does not increase satisfaction.
- **Performance and operations:** Exercise scoped lists, intake, reports and timer queues at the documented dataset and concurrency. Record query plans, p95, queue age, errors, recovery timing and deviations. Demonstrate supported storage, private evidence recovery and offline operation.
- **Optional Google:** Record approval for each requested capability. Use synthetic contract checks while disabled. Approved staging evidence covers location scope, consent, disconnection, expiry and absence of restricted representations in unauthorised stores.
- **User experience:** Map every required screen to its role and workflow. Record desktop/tablet/mobile keyboard paths, screen-reader results, error and empty states, and contrast checks against the accessibility target.

### Automatic departmental routing

- First-party actionable feedback creates one open case and one required ticket for each matched active department in the feedback branch before a classification review. Reprocessing retains the existing case and avoids duplicate departmental work.
- Case and ticket details show feedback context under the source feedback permissions. A ticket shows its assigned department and configured category where available.
- Authorised staff can accept or reject routing. A rejection appears in case history and on the ticket without closing the work or releasing a customer response. Cross-department and cross-branch routing decisions are denied.

### Bulk staff and custom role lifecycle

- A verified staff administrator can provision multiple accounts with mixed role scopes in one submission. An invalid row or existing active email rolls back the batch. Passwords are write-only.
- An installation administrator can create, inspect, edit, and delete custom roles. Deletion requires confirmation in the UI and no active grants on the server. Built-in roles and historical grants are protected.

### Staff account management

- Staff Directory presents full-width search and results. Opening an account replaces the directory with a dedicated view, and Back to directory restores the directory and keyboard focus.
- Staff administrators can edit eligible account names and work emails and can deactivate or reactivate eligible accounts. A new sign-in email revokes existing sessions and credentials based on the old email. Deactivation preserves role grants and history.
- Account profile displays the current status and role grants. The role assignment editor opens on demand. Roles and permissions exposes custom role creation, editing and deletion with active-grant protection.
