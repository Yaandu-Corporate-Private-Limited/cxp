# Sprint 3 feedback intake report

**Objective** Collect first-party feedback and let scoped staff review and classify it.

## Delivered

- Public English and Tamil feedback with branch selection, optional rating and contact email, explicit versioned consent and a receipt reference. Anonymous submissions work without a staff session.
- Branch- and department-specific QR links with local PNG generation, and an iframe widget restricted to the channel's configured HTTPS origin. Staff can disable channels, set retention for new feedback, and see the most recent retained submission time.
- Manual and telephone staff intake, authenticated using the existing MFA and active branch or department scope.
- Staff inbox with list and paginated Kanban views, scoped keyword or reference search, source, sentiment, status, priority and date filters, classification, transaction-safe bulk status updates, internal notes, activity and possible duplicate review.
- Encrypted feedback text, contact data and notes, contact-access audit, idempotent receipts, source-specific expiry plus scheduled deletion, and private evidence metadata reserved for the attachments sprint.
- Source contract, built-in first-party adapters and an explicitly opt-in synthetic Google adapter for local and test environments. The synthetic adapter generates its own fixture and makes no external requests.

The new migration creates feedback, channels, activity, keyed search indexes and evidence metadata. Existing Sprint 2 scopes and branch data carry forward. The [API contract](../../contracts/openapi/feedback-intake.yaml) covers 10 paths. The new screens are /feedback, /feedback/channel/{key}, /feedback/widget/{key}, /feedback-inbox and /feedback-channels.

## Decisions and remaining scope

Complete-word search stores a keyed index, with up to 500 unique terms per submission and up to eight terms per query. Kanban groups the current result page. Duplicate matching proposes same-branch normalized exact text matches and leaves review to staff. Contact display is limited to installation and branch-level feedback managers. Retention is an intake-time snapshot. Local QR links use the host shown in the browser and a phone needs access to that host.

Private object upload and scan integration, full workflow cases, customer tracking, and AI-assisted classification remain later deliveries. The widget header policy is covered by API tests. Test an external iframe on the deployment's actual HTTPS domain before going live. No production Google integration was activated. GitHub-hosted CI remains separate from the local verification.

Git branch is `codex/sprint-3-feedback-intake`. Sprint 4 starts the private AI classification and human-review flows against first-party feedback.

## Verification

- Laravel passed 16 tests and 157 assertions on SQLite and PostgreSQL. Tests cover consent, encrypted persistence, duplicate request handling, source and scope enforcement, iframe headers, atomic bulk action, retention and synthetic fixture isolation. The Redis smoke check passed.
- Pint, TypeScript, both Vitest cases and the Vite build passed. The OpenAPI YAML parsed successfully. npm reported zero vulnerabilities when the local QR library was added.
- All nine Playwright cases passed at desktop, tablet and mobile widths. The expanded journey creates a QR channel, submits anonymously in a separate browser context, retrieves the feedback by keyword, saves triage, adds an internal note and finds the feedback in the Kanban view.
- The local migration and readiness check passed, the public form endpoint returned the pre-existing active branch, and Laravel listed the daily feedback purge. Tests used disposable synthetic records.
