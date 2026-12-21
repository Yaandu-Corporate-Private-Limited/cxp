# Reviewed route exceptions

Scope is the 41 exact exceptions declared in the route registry. A dash in the throttle column means no per-route throttle was declared. Global edge controls are outside this inventory.

| Method | Route | Mechanism | Safety rationale | Throttle | Data exposed |
|---|---|---|---|---|---|
| DELETE | `/api/v1/customer/session` | same-origin + tracking code or OTP at sign-in + throttle on sign-in | Case-bound cookie or a verified credential controls disclosure. | — | Generic response or own receipt after valid sign-in and case cookie. |
| DELETE | `/user/two-factor-authentication` | staff web session + CSRF + recent password confirmation where required | Fortify targets the authenticated account. Sensitive factor endpoints require password confirmation. | — | Own factor status or enrolment data where applicable. |
| GET / HEAD | `/api/v1/customer/case` | case-bound customer cookie + same-origin + throttle | Case-bound cookie or a verified credential controls disclosure. | 60,1 | Own case status, released replies and validation. |
| GET / HEAD | `/api/v1/public/feedback/{key?}` | throttle + active channel or configured direct intake | Public channel policy restricts intake. Verification requires an email challenge. | 60,1 | Form configuration, intake acknowledgement or challenge acknowledgement. |
| GET / HEAD | `/feedback` | public feedback shell only | Public shell retrieves protected records only from separate APIs. | — | Shell markup and public assets. |
| GET / HEAD | `/feedback/channel/{key}` | public feedback shell only | Public shell retrieves protected records only from separate APIs. | — | Shell markup and public assets. |
| GET / HEAD | `/feedback/widget/{key}` | active public widget channel + allowed embed origin | Only an active configured public channel is served. | — | Public widget shell and embed policy. |
| GET / HEAD | `/forgot-password` | public shell or CSRF + throttle + reset email on POST | Public shell retrieves protected records only from separate APIs. | — | Shell markup and public assets. |
| GET / HEAD | `/health/live` | public minimal probe | Probe omits resource records and credentials. | — | Readiness or liveness only. |
| GET / HEAD | `/health/ready` | public minimal probe | Probe omits resource records and credentials. | — | Readiness or liveness only. |
| GET / HEAD | `/login` | public shell or CSRF + password + login throttle on POST | Public shell retrieves protected records only from separate APIs. | — | Shell markup and public assets. |
| GET / HEAD | `/reset-password/{token}` | reset shell only | Public shell retrieves protected records only from separate APIs. | — | Shell markup and public assets. |
| GET / HEAD | `/sanctum/csrf-cookie` | same-origin CSRF bootstrap cookie | Cookie is used for same-origin CSRF checks. | — | CSRF cookie. |
| GET / HEAD | `/sso/callback` | OIDC state + nonce + code validation + throttle | OIDC callback validates the provider transaction and local challenge. | 30,1 | Redirect, challenge shell or authentication result. |
| GET / HEAD | `/sso/challenge` | pending OIDC challenge session | OIDC callback validates the provider transaction and local challenge. | — | Redirect, challenge shell or authentication result. |
| GET / HEAD | `/sso/start` | configured OIDC provider + throttle | OIDC callback validates the provider transaction and local challenge. | 20,1 | Redirect, challenge shell or authentication result. |
| GET / HEAD | `/track` | customer tracking shell only | Public shell retrieves protected records only from separate APIs. | — | Shell markup and public assets. |
| GET / HEAD | `/up` | framework minimal health probe | Probe omits resource records and credentials. | — | Readiness or liveness only. |
| GET / HEAD | `/user/confirmed-password-status` | staff web session + CSRF + recent password confirmation where required | Fortify targets the authenticated account. Sensitive factor endpoints require password confirmation. | — | Own factor status or enrolment data where applicable. |
| GET / HEAD | `/user/two-factor-qr-code` | staff web session + CSRF + recent password confirmation where required | Fortify targets the authenticated account. Sensitive factor endpoints require password confirmation. | — | Own factor status or enrolment data where applicable. |
| GET / HEAD | `/user/two-factor-recovery-codes` | staff web session + CSRF + recent password confirmation where required | Fortify targets the authenticated account. Sensitive factor endpoints require password confirmation. | — | Own factor status or enrolment data where applicable. |
| GET / HEAD | `/user/two-factor-secret-key` | staff web session + CSRF + recent password confirmation where required | Fortify targets the authenticated account. Sensitive factor endpoints require password confirmation. | — | Own factor status or enrolment data where applicable. |
| GET / HEAD | `/{path?}` | constrained SPA shells only + separately authenticated APIs | Public shell retrieves protected records only from separate APIs. | — | Shell markup and public assets. |
| POST | `/api/v1/customer/code` | same-origin + throttle + verified prior contact | Case-bound cookie or a verified credential controls disclosure. | 6,1 | Generic acceptance. |
| POST | `/api/v1/customer/decision` | case-bound customer cookie + same-origin + throttle | Case-bound cookie or a verified credential controls disclosure. | 15,1 | Own case action acknowledgement. |
| POST | `/api/v1/customer/replies` | case-bound customer cookie + same-origin + throttle | Case-bound cookie or a verified credential controls disclosure. | 15,1 | Own case reply acknowledgement. |
| POST | `/api/v1/customer/session` | same-origin + tracking code or OTP at sign-in + throttle on sign-in | Case-bound cookie or a verified credential controls disclosure. | 12,1 | Generic response or own receipt after valid sign-in and case cookie. |
| POST | `/api/v1/integrations/feedback/events` | HMAC signature + timestamp + replay protection + throttle | Signature binds the sender and request and replay checks reject duplicates. | 30,1 | Intake acknowledgement or generic rejection. |
| POST | `/api/v1/integrations/feedback/{connection}/events` | connection HMAC signature + timestamp + replay protection + throttle | Signature binds the sender and request and replay checks reject duplicates. | 30,1 | Intake acknowledgement or generic rejection. |
| POST | `/api/v1/public/feedback/email-code` | same-origin + throttle + email OTP issuance | Public channel policy restricts intake. Verification requires an email challenge. | 6,1,feedback-email-code | Form configuration, intake acknowledgement or challenge acknowledgement. |
| POST | `/api/v1/public/feedback/{key?}` | throttle + active channel or configured direct intake | Public channel policy restricts intake. Verification requires an email challenge. | 10,1 | Form configuration, intake acknowledgement or challenge acknowledgement. |
| POST | `/api/v1/staff/invitations/accept` | single-use invitation token + throttle | Single-use invitation token authorizes account activation. | 10,1 | Activation acknowledgement. |
| POST | `/forgot-password` | public shell or CSRF + throttle + reset email on POST | Same response for known and unknown account. | 10/min per IP middleware | Generic reset acknowledgement. |
| POST | `/login` | public shell or CSRF + password + login throttle on POST | Fortify validates credentials or the pending login or reset session. | 30/min per IP and 5/min per account | Authentication outcome or session cookie. |
| POST | `/logout` | staff web session + CSRF | Fortify validates credentials or the pending login or reset session. | — | Authentication outcome or session cookie. |
| POST | `/reset-password` | CSRF + throttled single-use reset token | Fortify validates credentials or the pending login or reset session. | — | Authentication outcome or session cookie. |
| POST | `/two-factor-challenge` | pending staff session + recovery code or TOTP + throttle | Fortify validates credentials or the pending login or reset session. | 20/min per IP and 5/min per challenge | Authentication outcome or session cookie. |
| POST | `/user/confirm-password` | staff web session + CSRF + recent password confirmation where required | Fortify targets the authenticated account. Sensitive factor endpoints require password confirmation. | — | Own factor status or enrolment data where applicable. |
| POST | `/user/confirmed-two-factor-authentication` | staff web session + CSRF + recent password confirmation where required | Fortify targets the authenticated account. Sensitive factor endpoints require password confirmation. | — | Own factor status or enrolment data where applicable. |
| POST | `/user/two-factor-authentication` | staff web session + CSRF + recent password confirmation where required | Fortify targets the authenticated account. Sensitive factor endpoints require password confirmation. | — | Own factor status or enrolment data where applicable. |
| POST | `/user/two-factor-recovery-codes` | staff web session + CSRF + recent password confirmation where required | Fortify targets the authenticated account. Sensitive factor endpoints require password confirmation. | — | Own factor status or enrolment data where applicable. |

## Deny matrix exclusions

Every scoped entry has a guest request. The matrix generates authenticated requests only for its resource fixtures. Rows below are the explicit exclusions from that generated dataset. Some have authenticated evidence in a dedicated feature suite, as indicated. A validation response does not count as a denial.

The three generated collections (cases, feedback and tickets) assert zero rows, no remaining page, and no protected identifiers. The same-branch department executive cannot open the target department’s ticket or its branch-owned case. The executive lacks case permission. The two branch-option routes retain their cross-branch tests and are outside the same-branch scenario.

| Method and URI | Why omitted from authenticated matrix |
|---|---|
| `POST api/v1/tickets/{reference}/sla/exceptions` | Seed a ticket timer and exception request in the correct state to distinguish authorization from an unknown exception or invalid timer. |
| `POST api/v1/tickets/{reference}/sla/milestones` | Seed an open ticket timer at a recordable milestone and provide the milestone key. |
| `PUT api/v1/tickets/{reference}/sla/events/{event}` | Seed an escalation event bound to the target ticket and assert that its acknowledgement remains unchanged. |
| `PUT api/v1/tickets/{reference}/sla/exceptions/{exception}` | Seed a ticket timer and exception request in the correct state to distinguish authorization from an unknown exception or invalid timer. |
| `POST api/v1/branches` | Creating a branch has no existing branch resource. Exercise the installation-level write gate and assert that no directory record was created. |
| `PUT api/v1/branches/{id}` | Provide a full existing branch update with valid name, code and timezone and assert the target row is unchanged. |
| `POST api/v1/improvement-plans` | ImprovementTest supplies the linked category, ticket, plan and action records and exercises this endpoint as a wrong-branch manager. The generated fixture does not build a plan workflow. |
| `GET/HEAD api/v1/improvement-plans` | ImprovementTest supplies the linked category, ticket, plan and action records and exercises this endpoint as a wrong-branch manager. The generated fixture does not build a plan workflow. |
| `GET/HEAD api/v1/improvement-plans/{reference}` | ImprovementTest supplies the linked category, ticket, plan and action records and exercises this endpoint as a wrong-branch manager. The generated fixture does not build a plan workflow. |
| `PUT api/v1/improvement-plans/{reference}` | ImprovementTest supplies the linked category, ticket, plan and action records and exercises this endpoint as a wrong-branch manager. The generated fixture does not build a plan workflow. |
| `POST api/v1/improvement-plans/{reference}/actions` | ImprovementTest supplies the linked category, ticket, plan and action records and exercises this endpoint as a wrong-branch manager. The generated fixture does not build a plan workflow. |
| `PUT api/v1/improvement-plans/{reference}/actions/{action}` | ImprovementTest supplies the linked category, ticket, plan and action records and exercises this endpoint as a wrong-branch manager. The generated fixture does not build a plan workflow. |
| `POST api/v1/improvement-plans/{reference}/monitor` | ImprovementTest supplies the linked category, ticket, plan and action records and exercises this endpoint as a wrong-branch manager. The generated fixture does not build a plan workflow. |
| `POST api/v1/improvement-plans/{reference}/tickets` | ImprovementTest supplies the linked category, ticket, plan and action records and exercises this endpoint as a wrong-branch manager. The generated fixture does not build a plan workflow. |
| `POST api/v1/improvement-plans/{reference}/review` | ImprovementTest supplies the linked category, ticket, plan and action records and exercises this endpoint as a wrong-branch manager. The generated fixture does not build a plan workflow. |
| `POST api/v1/cases` | Requires a valid case title, branch and eligible owner. Assert that an unauthorized branch receives no case. |
| `POST api/v1/cases/{reference}/tickets` | Requires a valid ticket title and department linked to the parent case, with no ticket inserted on denial. |
| `PUT api/v1/cases/{reference}/responses/{response}` | Requires a linked draft response and valid review or publication transition input. |
| `POST api/v1/cases/{reference}/responses` | Requires a valid authored response payload and assertion that the unauthorized case received no draft. |
| `POST api/v1/branches/{branch}/categories` | Requires a category definition tied to an existing branch department. |
| `PUT api/v1/branches/{branch}/categories/{id}` | Seed a service category connected to the target department and supply category update fields. |
| `POST api/v1/branches/{branch}/departments` | Requires a valid department name and code and a check that no department was added to the target branch. |
| `PUT api/v1/branches/{branch}/departments/{id}` | Requires a valid department update and a check that target department metadata is unchanged. |
| `GET/HEAD api/v1/feedback-channels` | Seed an active channel owned by the target department and supply channel type and settings for writes. The list also exposes branch and department filter choices. |
| `POST api/v1/feedback-channels` | Seed an active channel owned by the target department and supply channel type and settings for writes. The list also exposes branch and department filter choices. |
| `PUT api/v1/feedback-channels/{id}` | Seed an active channel owned by the target department and supply channel type and settings for writes. The list also exposes branch and department filter choices. |
| `POST api/v1/feedback/staff` | Provide a valid intake payload, idempotency key and target department set. Assert no feedback or analysis job is produced. |
| `GET/HEAD api/v1/feedback-analysis` | Seed an analysis and supported state. Queue cards and review or retry actions need different state and payload assertions. |
| `GET/HEAD api/v1/feedback-analysis/{reference}` | Seed an analysis and supported state. Queue cards and review or retry actions need different state and payload assertions. |
| `GET/HEAD api/v1/cases/suggestions/{reference}` | Seed reviewed routing aspects on the source feedback so an empty suggestions projection cannot pass by default. |
| `POST api/v1/feedback/{reference}/translation` | Requires source-language content, a translation target and a writing-provider fixture to prove scope wins over provider availability. |
| `POST api/v1/feedback-analysis/{reference}/retry` | Seed an analysis and supported state. Queue cards and review or retry actions need different state and payload assertions. |
| `PUT api/v1/feedback-analysis/{reference}/review` | Seed an analysis and supported state. Queue cards and review or retry actions need different state and payload assertions. |
| `PUT api/v1/feedback/bulk` | Requires selected references and an allowed bulk status or priority operation, with unchanged state checked across both branches. FeedbackIntakeTest exercises atomicity. |
| `POST api/v1/feedback/{reference}/notes` | Provide a valid internal note and assert no feedback event was inserted. |
| `PUT api/v1/feedback/{reference}/triage` | Supply valid status, department and category fields and assert both the record and event log remain unchanged. |
| `POST api/v1/branches/{branch}/template` | Template application needs a valid template key and must assert that no target branch departments or categories were generated. |
| `POST api/v1/recognition/{suggestion}/decision` | RecognitionTest supplies a recognition suggestion, source and recipient and exercises this endpoint as a wrong-branch manager. |
| `POST api/v1/recognition/{suggestion}/nomination` | RecognitionTest supplies a recognition suggestion, source and recipient and exercises this endpoint as a wrong-branch manager. |
| `GET/HEAD api/v1/recognition` | RecognitionTest supplies a recognition suggestion, source and recipient and exercises this endpoint as a wrong-branch manager. |
| `GET/HEAD api/v1/recognition/{suggestion}` | RecognitionTest supplies a recognition suggestion, source and recipient and exercises this endpoint as a wrong-branch manager. |
| `GET/HEAD api/v1/report-schedules` | ScheduledReportsTest supplies actual schedule and run records and exercises this endpoint outside the permitted branch. The generated fixture has no schedule owner or approver. |
| `POST api/v1/report-schedules` | ScheduledReportsTest supplies actual schedule and run records and exercises this endpoint outside the permitted branch. The generated fixture has no schedule owner or approver. |
| `PUT api/v1/report-schedules/{schedule}` | ScheduledReportsTest supplies actual schedule and run records and exercises this endpoint outside the permitted branch. The generated fixture has no schedule owner or approver. |
| `GET/HEAD api/v1/management-assistant` | Projects templates and available branch choices. Check allowed branch ids and template metadata independently. |
| `POST api/v1/management-assistant/answer` | Requires an allowed question and branch/period filters, plus assertions on answer citations and underlying counts. |
| `GET/HEAD api/v1/reports` | Report responses contain branch choices, dated aggregates, drill-down rows or CSV. ReportingTest supplies dated records and checks isolation in metric counts, detail destinations, export, and period comparisons. A denial-only assertion is insufficient here. |
| `GET/HEAD api/v1/reports/charts/{chart}` | Report responses contain branch choices, dated aggregates, drill-down rows or CSV. ReportingTest supplies dated records and checks isolation in metric counts, detail destinations, export, and period comparisons. A denial-only assertion is insufficient here. |
| `GET/HEAD api/v1/reports/comparison/{metric}` | Report responses contain branch choices, dated aggregates, drill-down rows or CSV. ReportingTest supplies dated records and checks isolation in metric counts, detail destinations, export, and period comparisons. A denial-only assertion is insufficient here. |
| `GET/HEAD api/v1/reports/{metric}` | Report responses contain branch choices, dated aggregates, drill-down rows or CSV. ReportingTest supplies dated records and checks isolation in metric counts, detail destinations, export, and period comparisons. A denial-only assertion is insufficient here. |
| `GET/HEAD api/v1/role-dashboards` | ReportingTest covers branch dashboard counts and assigned-only ticket presets. The dashboard returns multiple independently scoped counters. |
| `GET/HEAD api/v1/reports/{metric}/export` | Report responses contain branch choices, dated aggregates, drill-down rows or CSV. ReportingTest supplies dated records and checks isolation in metric counts, detail destinations, export, and period comparisons. A denial-only assertion is insufficient here. |
| `GET/HEAD api/v1/report-builder` | ReportingTest covers cross-branch definition validation, preview, and another owner’s saved definition. The generated fixture does not create saved definitions or a report query payload. |
| `POST api/v1/report-builder` | ReportingTest covers cross-branch definition validation, preview, and another owner’s saved definition. The generated fixture does not create saved definitions or a report query payload. |
| `POST api/v1/report-builder/preview` | ReportingTest covers cross-branch definition validation, preview, and another owner’s saved definition. The generated fixture does not create saved definitions or a report query payload. |
| `PUT api/v1/report-builder/{reference}` | ReportingTest covers cross-branch definition validation, preview, and another owner’s saved definition. The generated fixture does not create saved definitions or a report query payload. |
| `DELETE api/v1/report-builder/{reference}` | ReportingTest covers cross-branch definition validation, preview, and another owner’s saved definition. The generated fixture does not create saved definitions or a report query payload. |
| `GET/HEAD api/v1/organisation/structure/export` | Seed in-scope and out-of-scope branch, department and category values and parse exported CSV sections using an actor with scoped export grants. |
| `GET/HEAD api/v1/organisation/structure` | Requires a directory projection assertion across separate branch, department and category arrays. A visible branch label can be valid for a department grant. |
| `PUT api/v1/ticket-assignment/{department}` | Requires an assignment rule with a valid eligible staff member and a check that the department rule stays unchanged. |
| `GET/HEAD api/v1/workflow-notices` | ReportingTest seeds a notice addressed to the actor but linked to an inaccessible ticket and checks the list and update individually. |
| `PUT api/v1/workflow-notices/{notice}` | ReportingTest seeds a notice addressed to the actor but linked to an inaccessible ticket and checks the list and update individually. |
| `POST api/v1/tickets/{reference}/escalate` | CaseworkTest uses a running timer and eligible second reviewer to assert permission and replay denial. |
| `PUT api/v1/tickets/bulk-assignment` | CaseworkTest covers mixed departments, rollback, assignment and staff denial. |
| `GET/HEAD api/v1/cases/{reference}/customer/evidence/{validation}` | Requires case-bound scanned validation evidence. CustomerPortalTest exercises the validation boundary. |
| `POST api/v1/cases/{reference}/customer/close` | Requires a trackable case and complete follow-up history. Covered by the customer validation suite. |
