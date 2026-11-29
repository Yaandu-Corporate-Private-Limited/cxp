# Sprint 12.1 corrective and preventive action

**Improvement plans** records a root cause, links scoped tickets in the same branch, department and category, and tracks corrective and preventive actions. Managers can revise the plan until monitoring starts. Monitoring requires at least one completed action of each type. A scoped reviewer who did not create the plan, start its monitoring or contribute an action records the final review.

The app compares two equal UTC windows of 7 to 90 days. The implementation day is excluded and the monitoring window starts the next day. The numerator is tickets in the selected category and the denominator is all tickets in the same branch and department. The review saves both counts, the rates and the calculated direction of change. At least five tickets are required in each window to classify the direction. The denominator measures department ticket activity. Interpretation requires considering changes in ticket classification and volume.

The [CAPA API contract](../../contracts/openapi/improvement.yaml) documents the workspace. The next backlog items are verified recognition and approved delivery adapters with scheduled reporting. The live-pilot approvals remain open.

## Verification

- PHPUnit passed 42 tests and 594 assertions on SQLite and PostgreSQL. Coverage includes scope, plan revision, locked actions, review independence, both measurement windows and insufficient-volume outcomes.
- Type checking, Vitest, Vite, Pint and the OpenAPI YAML parse passed. All nine Chromium checks passed across desktop, tablet and mobile. The browser journey created a plan, linked a ticket, completed both action types and started monitoring.
- The additive migration applied to the local Docker database. The readiness probe returned OK, and NGINX served the improvement workspace.
