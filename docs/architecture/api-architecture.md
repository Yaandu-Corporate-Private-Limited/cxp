# API architecture

Define OpenAPI 3.1 contracts in contracts/openapi before publishing endpoints and export a Postman collection for the completed core journeys. Planned REST namespace is /api/v1. Staff uses same-origin Sanctum session cookies and CSRF controls. Approved machine clients use expiring revocable scoped tokens with principal-specific rate limits. Customer access uses a separate short-lived case-bound session created after OTP or possession of an anonymous high-entropy credential. Exchange secrets using POST and exclude them from URLs and telemetry.

| Planned resource or command | Access and mechanics |
|---|---|
| GET /branches, /departments, /feedback, /cases, /tickets | Scope before filtering. Allowlisted filters and sorts. Cursor pagination uses stable ordering and a unique tie-breaker. |
| POST /public/feedback | Validate form version, branch and channel context. Apply rate controls, body limits, consent and idempotency. |
| POST /tickets/{id}/transitions | Policy and version check, required fields, workflow version, history and outbox in one transaction. |
| POST /cases/{id}/validation-requests | Scoped case owner, verified resolution and verified or anonymous customer delivery. |
| POST /portal/access and GET /portal/cases/{reference} | Generic access errors. Return explicitly approved customer-facing fields. |
| POST /portal/cases/{reference}/validations | Bound grant and request eligibility, replay-safe outcome. |
| POST /integrations/{connection}/events | Verify signature on exact raw request where provider supports it, validate replay window and event identifier, persist the inbox record and acknowledge. |
| GET /health/live and /health/ready | Minimal service health. Detailed diagnostics available to operators only. |

Return problem+json with status, stable error code, correlation identifier and safe validation details. Adopt 401 for missing staff authentication, 403 for forbidden actions on visible resources, 404 for inaccessible records, 409 for stale versions or conflicting idempotency keys, 422 for invalid input and 429 with retry guidance. Audit sensitive reads, exports and configuration. Protect export jobs at both creation and retrieval. Version breaking contract changes explicitly and test server compatibility against generated client types.
