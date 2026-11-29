# Role and scope matrix

A grant is role plus scope plus optional expiry. O is installation-wide, B is branch, D is branch and department, C is assigned case, and P is a customer grant bound to one case. Each operation requires both an action permission and a matching resource scope. Base scope can be narrower than the listed maximum.

| Role | Scope | View | Create / edit / investigate | Assign / transfer / escalate | Approve / reject | Publish | Close / reopen | Export / configure |
|---|---|---|---|---|---|---|---|---|
| System Administrator | O | Health and security metadata | Platform maintenance | — | — | — | — | System configuration, backup |
| Organisation Administrator | O | Organisation configuration | Users, grants, settings | — | — | — | — | Organisation configuration |
| Executive Management | O | Scoped aggregates and approved drill-down | — | Request review | Explicit exception grant | — | — | Separate authorised reports |
| Branch Manager | B | Branch casework | Branch operational records | Branch transfers and escalations | Designated exceptions | — | Explicit override grant | Separate scoped reports |
| Customer Experience Manager | B/C | Assigned case and approved child projections | Intake, cases, approved communications | Within branch with destination authority | Separate approval role | — | Governed by workflow | Separate scoped reports |
| Quality Assurance Manager | B/D | Assigned approval and evidence | Verification and investigation | Escalate high risk | Independent evidence approval | — | Escalate or request reopen | Separate quality reports |
| Department Head | D | Department tickets | Investigate and submit evidence | Within department, request transfer | Independent low-risk approval where configured | — | Ticket transitions per policy | Separate scoped reports |
| Department Supervisor | D | Department tickets | Investigate and edit | Assign within department, escalate | — | — | Ticket transitions per policy | — |
| Department Executive | D/C | Assigned ticket and scoped context | Investigate, comment, submit evidence | Request escalation or reassignment | — | — | Assigned ticket transitions | — |
| Response Approver | B/D | Assigned drafts | Revision notes | Escalate privacy concerns | Exact draft version | Separate grant and prior specific consent | — | — |
| Auditor | O/B/D | Approved records and audit | — | — | — | — | — | Separate audited export grant |
| Customer | P | Approved case projection | Submit private messages and validation | Request escalation | Confirm or reject own resolution | — | Request reopening | — |

Combine matching grants only for the action and resource at hand. A different branch grant for the same user does not widen this request. Case owner visibility into other departments is limited to the coordination projection unless also granted detailed access. Negative tests must cover scoped list queries, single resources, aggregates, downloads, background work and Reverb subscriptions. Record delegation issuer, reason, permitted actions and expiry. Enforce no self-approval for high-risk verification and public drafts. Define a separate, expiring and audited break-glass grant for permitted support.
