# Functional module inventory

| ID | Module | Initial delivery | Key dependencies |
|---|---|---|---|
| M01 | Organisation settings and branding | S1–2 | Auth, singleton settings |
| M02 | Branches and locations | S2 | M01, scoped identity |
| M03 | Departments and hierarchy | S2 | M02, calendar and assignment defaults |
| M04 | Staff lifecycle and delegation | S1–2 | Identity, scoped grants |
| M05 | Role and resource authorisation | S1–2 | Staff, branches, departments |
| M06 | Source adapters and integration health | S3, S10, S12 | Intake, retention, approval |
| M07 | Unified feedback inbox | S3–4 | Intake, scope, taxonomy |
| M08 | AI feedback intelligence | S4; recognition in S12 | Inbox, taxonomy, policy, human queue |
| M09 | Taxonomy, services and templates | S2–3 | Departments and branch mapping |
| M10 | Parent cases and department tickets | S5 | Triage, scoped users |
| M11 | Assignment | S5–6 | Ticket creation, availability, workload |
| M12 | Versioned workflow | S6, visual tooling S13 | Cases, roles, transitions |
| M13 | SLA and escalation | S6 | Calendars, workflow events |
| M14 | Business responses | S7, optional publishing S10 | Approvers, redaction, provider gates |
| M15 | First-party collection | S3 | Public routes, branch and locale settings |
| M16 | Customer resolution portal | S8 | Case ownership, verified access, projections |
| M17 | Satisfaction validation | S8 | Verification, follow-up policy |
| M18 | Notifications | S6–8, expanded S12 | Outbox, content controls |
| M19 | Executive dashboard and action centre | S9 | Scoped records and metric definitions |
| M20 | Scoped dashboards and reporting | S9, expanded S12–13 | Authorisation, exports, metric definitions |
| M21 | Root cause and CAPA | S12 | Recurrence cohorts, cases, evidence |
| M22 | Positive recognition | S4 recommendation, S12 full workflow | Positive aspects and approver |
| M23 | Management assistant | S13 | Stable metrics, retrieval authorisation |
| M24 | Administration, privacy and audit | S1–11 | Identity, governance, operations |
