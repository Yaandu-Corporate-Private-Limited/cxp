# Sprint 8 customer tracking and validation

Customers can use the receipt from a first-party feedback form to open a case once staff link the feedback. Submissions without an email receive a private tracking code. Submissions with a consented email can request a single-use code when email sign-in is enabled. Both access methods establish an expiring, case-bound customer session.

The portal exposes released private messages, the customer's own replies, and the latest validation and rating. Staff see replies and reopening reasons within case scope. The organisation can publish a new private response after rework to ask for a new decision. Rejection reopens the parent and replaces the owner when another active scoped case manager is available. Cases without a replacement flag the reassignment for staff.

The scheduler records two in-portal follow-ups at 48-hour intervals by default. After the final interval, eligible cases close as unverified if the closure guards pass. The process records no satisfaction score for silence. A customer can still request reopening. Each validation pins its follow-up cadence and survey version. An approved release for feedback with no usable credential stays in staff preview until access is available.

The [customer API contract](../../contracts/openapi/customer.yaml) describes the separate customer session and the staff projection. Customer attachments and outbound follow-up delivery remain future work. Email sign-in is opt-in by installation.

## Verification

- `php artisan test` passed 35 tests and 446 assertions on SQLite and PostgreSQL. Coverage includes intake replay, credentials bound to one case, cross-site mutation denial, OTP cooldown and single use, private projection, sign-out, reply replay, reassignment, survey ratings and unverified closure blocked by unresolved work. Email-code testing used the test mail transport.
- Type checking, the Vite build, Vitest, Pint and the customer OpenAPI YAML parse passed. Chromium passed all nine cases at desktop, tablet and mobile sizes. The browser flow linked an anonymous receipt to a case, released an approved response, signed in as the customer, replied, requested reopening, signed out and confirmed the reply in the staff workspace.
- The local Docker migration applied to the existing database. The readiness probe returned OK, `/track` loaded through NGINX, and `php artisan schedule:list` listed the customer follow-up job.
