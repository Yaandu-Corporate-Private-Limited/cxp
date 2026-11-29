# Backend business invariants

| Rule | Enforcement and evidence |
|---|---|
| BR01–04 | Persist independent aspects. Create multiple child tickets transactionally, assign every actionable case an active owner, and pin workflow and SLA versions on each ticket. |
| BR05–08 | Public response, internal resolution and customer validation are separate state machines. Silence ends in explicit customer-unverified closure after approved follow-ups. Dissatisfaction opens a reopening or escalation action. |
| BR09–13 | Require action summary and evidence where policy applies. High-risk verification requires an independent authorised actor. Lock the parent on closure and check mandatory children. Document authorised exceptions. Transfers append ownership history. Pauses require reasons. |
| BR14–17 | Route critical reports directly to approved safety responders. Classifications can be corrected. Public drafts require a version-pinned approval and privacy checks. Publication workers recheck approval, source permissions and recipient scope. |
| BR18–20 | Preserve positive aspects. Apply neutral intake and solicitation policies. Record security and domain changes in append-only audit history. |
| BR21–25 | Source permissions and expiry govern each storage use. Default-deny optional integrations. Isolate deployments. Support manual operation without AI. Keep workflow and SLA migrations explicit, versioned and auditable. |

Internal verification, outreach, publication and customer satisfaction each have their own timestamps. Require a single effective validation outcome per request while keeping prior history. Reopened work starts a new measurement cycle under its configured policy. Transfers outside a caller's scope require the destination privilege and preserve original branch and department history. Critical patient safety intake links to locally approved safety procedures and must remain supplemental to them.
