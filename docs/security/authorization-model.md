# Staff and customer authorization model

**Review status:** awaiting security-owner signature. This document records implemented behavior and decisions still needed. A02 and the other Sprint 0 findings remain open.

## Staff identity and grants

Staff APIs require Sanctum and use the staff session. Scoped access requires an active account, enrolled MFA and a matching session MFA fingerprint. Installation administrators can administer the organisation through its separate gate. For other staff, StaffAccess reads current grants and role permissions, including active branches and departments, expiration, revocation and the current delegation source. An administrator or grant must still satisfy the resource and operation rules in the controller. Record-specific queries match the resource's actual branch and, where applicable, its actual department. Assigned-only ticket grants also require the actor to be the current assignee. Reports intersect the reporting grant with resource visibility. Export requires the additional export scope.

Cases are branch-scoped. When a department-restricted grant carries the requested permission and a case query supplies only a branch column, the query matches **all cases in that branch**. The current built-in department roles do not grant case.view or case.manage, and department custom roles cannot assign them. The branch-only projection is broader than ticket scope and should be revisited before enabling case permissions on department roles. Case feedback, tickets, recognition and ticket-referencing activity use separate scoped projections. Department-qualified grants require a branch at the database boundary; the composite foreign key also binds the correct department to that branch.

## Branch-only scope call inventory

The following list covers literal null and the report builder’s conditional null. Branch rows have no child department column. Directory projections can show a parent branch from a department grant; that is a navigation projection and should not be used to infer branch-wide write authority.

| Caller | Branch-only scope call and reason |
|---|---|
| CaseController::scope, ::index, ::index create_branches | Parent cases use branch ownership. Response-review filter and creation options use their respective branch-level abilities. |
| TicketController::create | The parent case is branch-scoped and case.manage precedes the separate department validation. |
| CaseResponseController::scope | Response and resolution are attached to the branch-owned case. |
| CustomerCaseController::staff | Staff view resolves the branch-owned case before reading that case's customer activity. |
| StructureController::index (three calls), ::showBranch, ::export | Branch edit options, export capability, branch directory, branch detail and branch part of export. Department rows and categories are queried separately. |
| InboxController::index (four calls) | Branch options and capability indicators for intake, case creation, bulk triage and feedback channels. Mutations authorize the record’s actual branch and department. |
| ChannelController::index | Branch directory for channel filters. Channel records and departments have department scope. |
| ManagementAssistantController::branches | Branch directory for report navigation. Assistant evidence uses scoped records. |
| ReportBuilderController::index and ::definition | Branch filter choices and validation for a branch filter. Preview also scopes the record and department. |
| ReportController::index and ::export | Branch filter directory and explicit branch export authorization. A selected department is checked against department scope separately. |
| ReportQueries::allowed | Capability discovery over branches. It answers whether any reporting scope exists. |
| ReportQueries::build (response review) | Applies response.review to the parent-case branch. |
| ReportQueries::build (view and export) | Case and validation metrics have no department column. Other metric kinds pass their department column. Case detail visibility or the executive aggregate policy also applies. |
| ReportScheduleController::index and ::visible (two calls) | Branch schedule directory and current owner/approver grants. A schedule belongs to one branch, and the scheduled job rechecks eligibility. |

**Candidates for narrower policy:** case/response and case/validation report projections if department-level case access is approved, and branch-level exports or capability projections if department-scoped grants for those permissions are introduced. Parent branch labels are currently visible for navigation to an authorized department. Confirm that distinction at sign-off.

## Customer realm and asynchronous effects

Customer APIs use a case-bound, expiring cookie issued after tracking-code or OTP verification. Guessing a reference cannot switch the case bound to a session. Released messages, own replies and current validation are separate from staff notes. Valid-shaped unknown-reference and bad-credential requests use a generic failure and a minimum response time. Network-level timing equivalence remains unverified.

Ticket notice delivery checks the recipient’s current grants, scope and active status at execution. Scheduled reports check current owner and approver eligibility. New private-channel subscriptions require the verified staff identity and current notice capability, and the channel is bound to that staff ID. The event contains only a refresh flag. Subsequent record requests recheck authorization.

**Residual WebSocket window:** revocation does not disconnect an already subscribed socket. Reverb ping and activity timeouts detect inactive peers; the application has **no enforced maximum lifetime for an active connection**. An active subscription can therefore remain open indefinitely. A finite maximum connection lifetime or explicit disconnect-on-revocation is a security-owner decision.

Reverb v1.14.0 exposes ping interval and activity timeout in its app configuration. The installed connection implementation evaluates activity against the last-seen timestamp. It exposes no absolute connection age setting. The security owner can approve an absolute age limit at a WebSocket-aware proxy or in the Reverb server, with clients reconnecting and reauthorizing subscriptions. The control must disconnect continuously active clients and reject a revoked user's resubscription. Verify both cases with a shortened limit in integration tests before setting a production value. The owner must select the limit and decide whether grant revocation also needs immediate disconnection.

Security owner ____________________   Date ____________________

Approved baseline SHA ____________________   Exceptions and follow-up owners ____________________
