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

## Sprint 2 enforced permissions

The implementation uses the catalogue in config/staff_roles.php. Organisation administrators can manage settings, scoped staff grants, templates and the full structure after MFA. Branch managers can edit assigned branch details and manage departments and service categories in that branch. They need installation authority to change branch placement or activation. Department roles read their assigned departments and parent branch metadata. Branch managers and auditors can export their assigned branches. Hierarchy placement does not cascade access to children. Later case permissions and customer grants remain planned.

Delegation uses a verified organisation administrator to issue one level of branch or department access. It expires within 30 days and cannot extend the source grant. Revocation or deactivation of the source immediately stops delegated access. Active accounts still need an MFA-verified session for organisational features. Directory detail lookups use the same query scopes as collection and export access.

## Sprint 3 feedback permissions

Branch managers, customer experience managers and organisation administrators can view, triage, record and manage feedback channels within their grants. Department heads and supervisors can view and triage feedback assigned to their own departments and record feedback there. Department executives and quality assurance managers have scoped feedback read access. Contact email requires the separate feedback contact permission, is omitted from list responses, and access is audited. Duplicate candidates, timeline events and writes inherit the feedback-record scope. Bulk actions roll back if any requested record is unavailable or forbidden. Public submitters receive a receipt reference and have no staff read access.

## Sprint 5 casework permissions

The parent case and cross-department coordination view require branch-level case permission. Department staff work through the departmental ticket projection. Department executives see tickets assigned to them in an authorised department. Department heads and supervisors can participate more widely within their department. Transfers require assignment permission in both the current and destination departments. Signed attachment links recheck current ticket access at download. High-risk verification requires a reviewer distinct from both the recorded assignee and resolution submitter.

## Workflow notice access

Ticket-linked notices follow current ticket scope for listing, marking read and background delivery. The sender rechecks active grants and assignment separately before email or Reverb delivery. Executive level-four SLA escalations may expose generic notice text under the explicit escalation permission. The ticket reference still requires ticket access. Existing private Reverb subscriptions receive a refresh flag and fetch current notice scope through the API.
