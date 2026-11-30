# Sprint 13.2 report comparisons

Each metric drill-down in **Reports and actions** can compare the applied UTC date range with the immediately preceding period of equal length. The comparison shows the two totals, their difference, and daily counts including days with zero records. Percentage change is available when the previous total is nonzero. Both periods use the same report permissions, branch and department filters and metric definition.

The comparison groups live records by their existing cohort date. Metrics such as open cases apply today's status to each cohort. Use **View current records** or **View previous records** to inspect the corresponding records through the ordinary drill-down.

Enterprise SSO and the integration framework remain separate backlog items.

## Verification

PHPUnit passed 49 tests and 715 assertions on SQLite and PostgreSQL. The new test covers permission scope, UTC boundaries, zero-filled days and a zero baseline. Type checking, the Vite build, Pint and the OpenAPI parse passed. All nine Chromium checks passed across desktop, tablet and mobile, including the comparison and daily breakdown. The local Docker stack passed readiness. This increment uses the existing schema.
