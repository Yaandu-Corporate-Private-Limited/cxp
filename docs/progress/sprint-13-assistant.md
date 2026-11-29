# Sprint 13.1 read-only management assistant

The staff **Management assistant** answers a fixed catalogue of English questions using the existing scoped report counts and saved improvement plan reviews. Supported questions cover open cases and tickets, unassigned work, overdue deadlines, verification, feedback triage, response coverage, satisfaction and improvement effectiveness. The same reporting date limits and branch and department scopes apply. Reports use live data, so later updates can change a cited count.

Each reporting answer links to the filtered source report and opens the corresponding metric. Improvement answers cite the saved plan and up to five related tickets the staff member can open. The plan answer uses the saved counts and outcome. Questions outside the supported catalogue receive a prompt to choose a supported question.

Answers are assembled locally using deterministic templates. The endpoint is read-only and rate-limited. The application stores neither question history nor prompt data. Approval for a broader model-backed assistant remains a separate design and access decision.

The [management assistant API contract](../../contracts/openapi/management-assistant.yaml) documents the staff endpoints.

## Verification

- PHPUnit passed 48 tests and 697 assertions on SQLite and PostgreSQL. Assistant coverage includes branch and department boundaries, unsupported commands, agreement with report counts, and improvement citations filtered through live ticket access.
- Type checking, Vitest, Vite, Pint and the OpenAPI parse passed. All nine browser checks passed across desktop, tablet and mobile. The browser exercised the plan shortcut, filtered answer and direct link to the cited metric.
- The local Docker stack passed readiness and served the assistant. This increment uses the existing database schema.
