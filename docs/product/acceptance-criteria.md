# Sprint and pilot acceptance criteria

| Sprint | Exit conditions |
|---|---|
| S0 | Repository and prerequisites inspected, architecture and ERD documented, scope and roles traced, Google feasibility sourced, privacy and UX specified, backlog and local plan reviewed. Sponsor approval gates S1. |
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
| E03 | Parent cannot close with mandatory unresolved children except documented authorised override | S5/S11 |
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
