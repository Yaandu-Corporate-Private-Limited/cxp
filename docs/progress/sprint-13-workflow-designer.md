# Sprint 13.2 visual workflow designer

Organisation administrators can preview a published workflow as a visual map, or copy it into an editable draft. The map groups outgoing paths by ticket state and marks each path enabled or disabled. Selecting a path opens its rules, including allowed roles, required reasons and the resolution summary requirement.

Draft validation and publication share server validation for paths, verification guards, scope and SLA targets. Validation returns feedback without creating a policy version. Existing tickets keep their pinned versions and continue to use their original rules and calendar. The designer edits the workflow state and transition catalogue already supported by casework.

The [workflow API contract](../../contracts/openapi/workflow.yaml) documents the validation endpoint. Enterprise SSO, advanced reports and the integration framework remain separate backlog work.

## Verification

- PHPUnit passed 48 tests and 704 assertions on SQLite and PostgreSQL. Coverage includes valid drafts without a write, invalid workflow paths, permission enforcement and unchanged pinned ticket versions.
- Type checking, Vitest, Vite, Pint and OpenAPI YAML parsing passed. All nine browser checks passed across desktop, tablet and mobile. The staff journey previewed published rules, repaired an invalid draft and published the next version.
- Local Docker passed readiness and served the workflow editor. This increment uses the existing database schema.
