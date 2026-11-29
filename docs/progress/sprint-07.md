# Sprint 7 resolution and response approval

Staff can draft private customer messages and public responses from a case. Each audience has its own version sequence. Saving an edit keeps the previous version and creates a new draft. An independent reviewer can approve the exact version or return it with a reason. The case list can filter to responses the signed-in employee can review. Public text must pass a sensitive-content check and the reviewer must confirm they reviewed it for personal and clinical information.

Ticket workers can attach scanned evidence to an internal corrective-action submission. A high-risk ticket needs an independent verifier, and a response can only be released when the newest approved verification for each high-risk ticket contains supporting evidence. Required tickets must also be resolved. Open response reviews block parent closure until they are returned or released.

Releasing a private response adds it to a limited case projection. The staff preview contains only the released text, version and release time. Public release records publication readiness inside Yaandu CX. External publication adapters and customer sessions are later work. The scanner and staff roles apply their existing branch and department scope. The [resolution API contract](../../contracts/openapi/resolution.yaml) describes the three staff paths.

## Scope decisions

Branch managers review and release responses in their branches. Organisation administrators can do so across branches, subject to independent review. Departmental quality staff continue to verify corrective work in their ticket scope. A dedicated assigned-draft reviewer grant, customer access, and external publication consent remain to be implemented. Automated checks catch common sensitive patterns in public text. The independent reviewer remains responsible for recognising details that require contextual judgment.

High-risk tickets verified before this release can be reopened and resubmitted with scanned evidence when a response needs to be released. Existing stored case and ticket states need no migration beyond the additive tables.

## Verification

- `php artisan test` passed 32 tests and 375 assertions on SQLite and PostgreSQL. Coverage includes sensitive public text, independent approval, stale revisions, rework and version history, branch isolation, closure checks, high-risk evidence and the customer projection.
- Type checking, the Vite build, Vitest, Pint and the OpenAPI YAML parses passed. The isolated Redis round trip passed.
- Playwright passed all nine desktop, tablet and mobile cases. The staff journey created a draft, opened it from a second reviewer’s queue, confirmed release was blocked, verified the remaining ticket, and previewed the released private message.
- Docker applied the additive migration to the existing local volume. All services reported healthy, and the application registered all four new resolution routes.
