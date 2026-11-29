# Sprint 6 workflow policies, deadlines and escalation

Administrators can publish immutable policies by department and priority. Ticket actions and required reasons come from the pinned version. Prerequisite checks, independent high-risk verification and parent case closure checks still apply. Unresolved legacy tickets enrol in batches and start timing at enrolment. Reopened tickets start a new timer cycle with the same policy and calendar.

The deadline engine uses working hours, branch time zones and holidays for seven milestones. Pause and resume requests require an independent decision. The scheduler records a reminder and up to four escalating breach events per timer. Notices route to scoped department, branch, quality and executive staff, with the case owner as fallback. Acknowledging a breach records who saw it. Later escalation levels remain due while the milestone is overdue.

Verification requests and decisions use persisted in-app notices. The notices page refreshes through polling and can subscribe to a private Reverb channel. Email delivery honours the recipient’s preference. A delivery claim prevents a replay from repeating an ambiguous SMTP send. Customer communications and publication review are Sprint 7 work. Customer validation is Sprint 8 work.

The [workflow API contract](../../contracts/openapi/workflow.yaml) describes the new staff endpoints. The [administrator guide](../user/admin-guide.md) covers policy publication.

## Development operation

The scheduler runs `workflow:tick` and `workflow:deliver` each minute. To enable the optional local Reverb service, set `BROADCAST_CONNECTION=reverb`, provide matching `REVERB_APP_ID`, `REVERB_APP_KEY` and `REVERB_APP_SECRET`, and set `REVERB_HOST=reverb`, `REVERB_PORT=8080` and `REVERB_SCHEME=http`. Start Compose with the `realtime` profile. The browser port defaults to 8082 on loopback. Review the WebSocket origin and TLS settings when deploying beyond localhost.

## Verification

- `php artisan test` passed 30 tests and 314 assertions on SQLite and isolated PostgreSQL. The PostgreSQL run exposed a connection time zone mismatch. The connection now uses UTC while calendars calculate working time in the branch time zone. The isolated Redis round trip passed.
- `npm run typecheck`, `npm test`, `npm run build`, Pint and both OpenAPI YAML parses passed. Chromium passed all nine Playwright cases at desktop, tablet and mobile sizes. The staff flow published a version, recorded follow-up, marked a workflow notice as read and opened the scoped ticket.
- The broadcast authorisation test accepted the recipient’s verified session and rejected another user’s channel. An isolated Reverb server delivered a refresh-only event on a signed private channel. Email dispatch replay produced one message through the test mail transport.
- The local Docker migration ran against the existing volume. The readiness probe returned OK, and `php artisan schedule:list` showed both workflow jobs running every minute. The default local setup uses in-app polling and Mailpit.
