# Sprint 5 cases and departmental tickets report

**Objective** Give staff an accountable parent case and permission-scoped tickets for each department involved.

## Delivered

- Parent cases with explicit owners, branch scope and an optional first-party feedback link. A confirmed staff action creates initial departmental tickets atomically. Already-linked feedback resolves to its existing case.
- Staff-reviewed AI aspects can prefill proposed complaint tickets and positive recognition recommendations. Manual case and ticket creation operates independently of the classifier.
- Case list and detail, departmental ticket list, My Tickets filter and paginated Kanban. Staff can record an investigation, add internal comments, submit a resolution action summary, verify or return work, and view activity.
- Manual and automatic assignment, default and backup staff, least workload and round robin, reasoned transfers and assignment rejection. Automatic decisions take a department lock. Department executives have assigned-only casework access.
- Same-case prerequisites, cycle checks, independent high-risk verification and parent case closure guards. Reopening a mandatory ticket reopens its parent when applicable.
- Private evidence handling with content-type and size validation, an isolated ClamAV adapter, encrypted storage, five-minute signed download paths and live scope checks.

The additive migration creates seven casework tables. The feature is under app/Modules/Cases and resources/js/casework. The [casework API contract](../../contracts/openapi/casework.yaml) covers 18 staff paths. The primary local screen is /casework.

## Decisions and later work

The case and ticket workflow is the Sprint 5 baseline. Versioned SLA and escalation policies, milestone notification, customer-facing resolution, feedback-to-case approval policy and live customer validation remain later work. Local attachments use an encrypted private volume and a configurable scanner profile. Production object storage, retention and signature update operations will need deployment-specific setup. GitHub-hosted CI remains separate from this local verification.

Git branch is `codex/sprint-5-case-ticket-management`. Sprint 6 adds workflows, SLAs and escalation.

## Verification

- Laravel passed 26 tests and 259 assertions on both SQLite and PostgreSQL. Coverage includes multi-ticket closure, prerequisite cycles and resolution order, independent high-risk verification, assigned-only and department data boundaries, round robin, backup assignment, and the reviewed three-aspect example producing two tickets and one recognition recommendation.
- Evidence tests used an injected scanner to verify rejection and clean storage, checked encrypted bytes, and checked signature and staff scope on download. The development ClamAV service also scanned harmless synthetic text across the isolated network. The production profile needs an approved signature refresh and backup policy.
- TypeScript, Vite, both Vitest tests, Pint and the OpenAPI parse passed. Playwright passed all nine desktop, tablet and mobile browser cases, including guarded case closure, investigation, internal comment, verification and refreshed parent status.
- The local database migration and readiness check passed. Casework loaded over local NGINX. ClamAV was verified under amd64 emulation after the original image pull could not match arm64.
