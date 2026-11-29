# Sprint implementation roadmap

Work is gated by Sprint 0 approval. Weeks are elapsed planning windows after Sprint 1 starts. The 16-week commercial MVP target assumes parallel execution by a backend/domain pair, frontend engineer, QA/SRE engineer, and fractional UX, AI, product and privacy owners. It assumes access to an agreed pilot environment, local delivery services and weekly reviews. Re-estimate after a real container build and first-sprint velocity. S12–13 are beyond pilot.

| Sprint | Window | Dependency and release increment |
|---|---|---|
| S0 Discovery | Current | Scope, repo inspection, architecture, feasibility and evidence plan |
| S1 Foundation | W1–2 | Approved runtime. Compose, authentication, shell, settings, audit, CI |
| S2 Identity and scopes | W2–3 | S1 identity interface. Organisation tree, grants and healthcare configuration |
| S3 Intake | W3–5 | S2 branch and taxonomy contracts. First-party collection and review inbox |
| S4 Intelligence | W5–7 | S3 intake contract. Local classification, fallback and manual queue |
| S5 Cases and tickets | W5–8 | S2 permissions and S3 intake. Start with manual triage |
| S6 Workflow and SLA | W8–10 | S5 tickets and versionable transitions. Timers, escalation and delivery |
| S7 Responses and resolution | W9–11 | S5 case activity and S6 approval contract. Corrective evidence and communications |
| S8 Portal validation | W11–12 | S7 approved resolution and customer contact projection |
| S9 Reporting | W11–13 | S3–8 metric event contracts. Scoped dashboards and exports |
| S10 Hardening | W13–15 | Release candidate. Recovery, upgrade and integration approvals |
| S11 Pilot | W15–16 | S1–10 tested. QA, UAT, training and separately authorised deployment |
| S12 Maturity | 3–5 weeks provisional | Pilot outcomes. CAPA, recognition, recurrence and additional approved channels |
| S13 Advanced | 4–6 weeks provisional | Stable metrics, security review, assistant, SSO and workflow builder |

Critical path runs through scope, intake, casework, resolution, customer validation and pilot acceptance. Work on AI can proceed against synthetic intake contracts. Independent security and UX evidence should be gathered along the path. A supported Laravel runtime is mandatory at pilot. The AI provider, storage licensing, notification delivery, RPO/RTO and deployment access require owner confirmation. Google capability approval is independent of pilot timing.
