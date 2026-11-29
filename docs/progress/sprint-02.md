# Sprint 2 organisation and access report

**Objective** Establish organisation hierarchy and scoped identities for later feedback and casework.

## Delivered

- Branch and department creation, editing, activation, parent selection and list and hierarchy views. Branch records include an IANA time zone, address, working hours and holidays. Department records can override working hours. Cross-branch parents and hierarchy cycles are rejected.
- Branch-specific service category mappings and repeatable Healthcare and Hospitality templates. The Healthcare template defines 20 departments. Applying a template adds missing records and preserves existing entries.
- MFA-backed installation, branch and department role grants, a staff role matrix, scope-constrained record lookups and CSV export, and audited updates. An explicit grant is required for each branch. A hierarchy link does not confer access.
- One-time staff email invitations, resend, account activation/deactivation, session revocation, scoped role assignment and revocation, temporary delegation, and saved language and email preferences.
- Staff workspace display name and accent colour in Organisation settings. Administration screens are at /organisation and /staff, invitation acceptance is at /accept-invitation, and preferences are under /account.

The additive migration creates branches, departments, category mappings, grants and invitations and adds organisation branding and user lifecycle columns. Existing organisation settings and users carry forward. The [API contract](../../contracts/openapi/organisation-access.yaml) documents 19 new paths. Implementation is under app/Modules/Organisation, app/Modules/Access and resources/js/views. Role definitions and templates are installation configuration in config/staff_roles.php and config/industry_templates.php.

## Decisions and remaining scope

Roles are configured in version-controlled installation files. Staff administrators assign and delegate existing roles through the UI. Each department belongs to one branch. Delegations depend on a live source grant and end within 30 days. Calendar entries support one interval per day. Logo uploads, customer branding, notification delivery based on staff preferences, and case-specific permissions will need their corresponding later modules. This sprint introduces no production integration activation. GitHub-hosted CI awaits an authorised push.

Git branch is `codex/sprint-2-organisation-access`. Sprint 3 can use the branch and taxonomy APIs for first-party feedback intake and inbox scoping.

## Verification

- Laravel passed 11 tests and 100 assertions on SQLite and PostgreSQL. Coverage includes scope denial on lists and direct lookups, scoped CSV output, validation of hours and ancestry, template reapplication, one-time invitation acceptance, session revocation and delegate expiry or revocation.
- TypeScript, Pint, Vite build and both Vitest tests passed. Both OpenAPI YAML files parsed successfully.
- Playwright passed all nine checks at desktop, tablet and mobile sizes. The expanded happy path creates a branch, applies Healthcare, switches hierarchy view, invites synthetic staff, and assigns a branch-scoped role. An initial browser run timed out on an exact label locator. The corrected run selects controls by their accessible combobox roles.
- The local PostgreSQL migration applied successfully. The app readiness endpoint and Horizon status passed after restart. Browser-created records and invitation tests use disposable fixtures and an in-memory mail transport.
