# Sprint 1 foundation report

**Objective** Establish the Laravel 13 single-organisation foundation after Sprint 0 approval.

## Delivered

- Laravel 13, Sanctum and Fortify for same-origin staff sessions, password recovery and MFA. Organisation changes require a verified administrator session. The installer creates the first account interactively and takes the password through a hidden prompt.
- Vue 3, TypeScript, Vite, Pinia, Router and Tailwind. Staff sign-in, recovery, reset, MFA challenge, account, workspace and organisation settings. Initial components use native form controls and the project design tokens.
- PostgreSQL and Redis development configuration, PHP-FPM and NGINX images, local mail sink, Horizon, scheduler and optional Reverb configuration.
- Organisation settings transaction and redacted audit ledger. Framework migrations cover users, sessions, cache and jobs. The foundation migration adds MFA columns, installation settings and audit events.
- Liveness, readiness, current staff identity, other-session revocation, and organisation settings read and update. The [foundation API contract](../../contracts/openapi/foundation.yaml) documents these endpoints.
- Composer and npm lockfiles, GitHub Actions verification workflow, backend integration tests, frontend unit and browser tests, and operating instructions.

The implementation is in app, bootstrap, config, database, routes, resources, infra, contracts and tests. The manifest and CI files are at the repository root and under .github. The runtime decision, installation instructions and administrator guide were updated. The original KMCH pilot remains local and excluded from build context.

## Decisions and limits

Laravel 13 is approved and resolved. Fortify is the identity backend to retain the REST and Vue Router architecture. Basic administrator authority is a foundation grant. Branch/department RBAC and staff invitations belong to Sprint 2. The setup command and settings are the initial bootstrap. Full branding, provider selections and broader onboarding are scheduled in later sprints. Realtime has no product event consumers yet. Local email uses a development sink. Google is disabled and no external integrations or production deployments were performed.

Git branch is `codex/sprint-1-foundation`. Sprint 2 should build branch/department scope on top of the foundation after this sprint's exit gates are met.

## Local verification

- PHPUnit and Laravel feature tests passed on SQLite and an isolated PostgreSQL 17 instance, seven tests and 41 assertions on each. Coverage includes MFA approval of the current session, refusal of a password-only administrator session, scoped settings audit, generic password recovery, reset and session revocation.
- Laravel's Redis adapter completed a temporary local Redis round trip. On arm64, both development images built and all four migrations applied to a fresh Compose PostgreSQL database. NGINX served the login screen, readiness returned OK, and Horizon and Scheduler started. The local stack is available on loopback port 8080.
- Vue TypeScript check, two Vitest tests, Vite production build, Composer manifest validation and Pint passed. Composer and npm registries reported no advisories for the locked packages at the time of checking.
- All nine Playwright cases passed across desktop, tablet and mobile. The run produced 21 screenshots. Manual spot checks covered desktop and mobile settings, tablet workspace, mobile account and mobile sign-in and reset. A rerun under concurrent image compilation passed after adjusting the browser test timeout and test-only password hashing cost.
- The GitHub Actions workflows are configured. GitHub-hosted results require an authorised push.
