# Sprint 9 reporting and quick actions

**Reports and actions** is the staff reporting workspace. It combines feedback intake and triage, open cases and tickets, verification, SLA breaches, pending response review, reopening requests and customer validation. Users can filter by UTC dates, branch and department. Each metric opens a paginated list from the same query definition and links to the operational record where the user has access.

## Metric definitions

- The default period covers the last 30 UTC calendar days. Feedback, case and ticket cohorts use record creation dates and current states. Feedback counts exclude expired feedback. The breached deadline queue counts unresolved tickets with one or more running timers at or past deadline.
- Department filtering applies directly to feedback and tickets. For case and validation metrics it selects cases linked to a visible ticket in the selected department.
- Validation metrics use the latest invitation per visible case with a private release date in the period. Expired and superseded invitations are excluded. The response coverage numerator is confirmed plus rejected decisions. The denominator includes all eligible invitations, including pending and unverified closure. Satisfaction averages explicit ratings from customers who made a decision.
- Figures use live operational data. A record updated between viewing a card and opening its drill-down may legitimately leave or enter that result.

## Access and export

Executive management has organisation-wide reporting metadata with operational links only where separately authorised. Branch, department, CX and quality users see the feedback, case or ticket records their grants permit. Assigned-only users keep that restriction. Exports require a separate grant held by organisation administrators and branch managers. A mixed-role report exports only the rows within the export grant. Rows contain references and reporting metadata, with spreadsheet formula prefixes neutralised. Each successful export is recorded in the audit trail. The maximum is 10,000 rows per export.

The [reporting API contract](../../contracts/openapi/reporting.yaml) covers summary, drill-down and export endpoints. Scheduled reports, historical snapshots and advanced analytics remain later work.

## Verification

- `php artisan test` passed 37 tests and 518 assertions on SQLite and PostgreSQL. Report tests reconciled the cards and drill-downs, checked one ticket with multiple overdue timers, separated unanswered cases and unrated decisions from satisfaction, and verified branch, department, assigned-only, executive and export permissions. CSV formula neutralisation and audit records were tested.
- Type checking, Vite, Vitest, Pint and the OpenAPI YAML parse passed. Chromium passed all nine cases at desktop, tablet and mobile sizes. The staff flow applied a branch filter, opened its reopening queue, downloaded an authorised CSV and followed the link to the source case.
- Local Docker rebuilt the app and NGINX images, passed the readiness probe, served `/reports`, and returned HTTP 401 for the unauthenticated reporting API. Sprint 9 uses the existing schema.
