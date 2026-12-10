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

The guest matrix checks the primary method of every scoped route. The authenticated matrix covers only rows with a valid resource fixture and syntactically valid payload. Collections can legitimately return a scoped empty projection with HTTP 200. Other excluded routes need valid linked state, file upload or signature fixtures, route-specific preconditions, or a scoped collection assertion. A validation failure is not used as authorization evidence. The exact omitted rows follow.

| Method and URI | Why omitted from authenticated matrix |
|---|---|
| `POST api/v1/tickets/{reference}/attachments` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/tickets/{reference}/sla/exceptions` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/tickets/{reference}/sla/milestones` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/tickets/{reference}/sla/events/{event}` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/tickets/{reference}/sla/exceptions/{exception}` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/branches` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/branches/{id}` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/improvement-plans` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/improvement-plans` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `GET/HEAD api/v1/improvement-plans/{reference}` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/improvement-plans/{reference}` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/improvement-plans/{reference}/actions` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/improvement-plans/{reference}/actions/{action}` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/improvement-plans/{reference}/monitor` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/improvement-plans/{reference}/tickets` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/improvement-plans/{reference}/review` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/cases` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/cases/{reference}/tickets` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/cases` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `PUT api/v1/cases/{reference}/responses/{response}` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/cases/{reference}/responses` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/branches/{branch}/categories` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/branches/{branch}/categories/{id}` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/branches/{branch}/departments` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/branches/{branch}/departments/{id}` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/feedback-channels` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `POST api/v1/feedback-channels` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/feedback-channels/{id}` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/feedback/staff` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/feedback` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `GET/HEAD api/v1/feedback-analysis` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `GET/HEAD api/v1/feedback-analysis/{reference}` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/feedback/{reference}` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/cases/suggestions/{reference}` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/feedback/{reference}/attachment/download` | Requires a valid, recipient-bound signed URL and attachment fixture. |
| `GET/HEAD api/v1/feedback/{reference}/attachment/link` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/feedback/{reference}/translation` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/feedback-analysis/{reference}/retry` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/feedback-analysis/{reference}/review` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/feedback/bulk` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/feedback/{reference}/notes` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/feedback/{reference}/triage` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/branches/{branch}/template` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/recognition/{suggestion}/decision` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/recognition/{suggestion}/nomination` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/recognition` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `GET/HEAD api/v1/recognition/{suggestion}` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/report-schedules` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `POST api/v1/report-schedules` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/report-schedules/{schedule}` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/management-assistant` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `POST api/v1/management-assistant/answer` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/reports` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `GET/HEAD api/v1/reports/charts/{chart}` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/reports/comparison/{metric}` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/reports/{metric}` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/role-dashboards` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `GET/HEAD api/v1/reports/{metric}/export` | Requires valid export parameters and a scoped row and header assertion. |
| `GET/HEAD api/v1/report-builder` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `POST api/v1/report-builder` | Needs endpoint-specific valid payload or linked fixture. |
| `POST api/v1/report-builder/preview` | Needs endpoint-specific valid payload or linked fixture. |
| `PUT api/v1/report-builder/{reference}` | Needs endpoint-specific valid payload or linked fixture. |
| `DELETE api/v1/report-builder/{reference}` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/organisation/structure/export` | Requires valid export parameters and a scoped row and header assertion. |
| `GET/HEAD api/v1/organisation/structure` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `PUT api/v1/ticket-assignment/{department}` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/tickets` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `GET/HEAD api/v1/tickets/{reference}/attachments/{attachment}/download` | Requires a valid, recipient-bound signed URL and attachment fixture. |
| `GET/HEAD api/v1/tickets/{reference}/attachments/{attachment}/link` | Needs endpoint-specific valid payload or linked fixture. |
| `GET/HEAD api/v1/workflow-notices` | Collection or account projection may legitimately return HTTP 200. Requires field- and count-level projection checks. |
| `PUT api/v1/workflow-notices/{notice}` | Needs endpoint-specific valid payload or linked fixture. |
