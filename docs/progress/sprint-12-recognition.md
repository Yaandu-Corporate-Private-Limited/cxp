# Sprint 12.2 verified recognition

The **Recognition** workspace lists positive recommendations recorded during case creation, within the caller’s branch and department scope. A nominator selects an active eligible staff recipient and records a rationale. The verifier checks the source feedback and records a decision. An approver can release a verified nomination or reject it with a reason.

Verification and approval both exclude the nominator and recipient. Verification requires scoped access to the underlying feedback. Branch and organisation managers with both permissions may independently verify and then approve. At approval, the source must still be available and the recipient active and eligible. Rationale and decision notes are encrypted and remain in the scoped management view.

Approval records the event and queues one generic notice per recipient in the same transaction. **My recognition** shows the recipient their approved topics and approval dates. The notice uses the existing in-app and optional Reverb flow. Email, SMS and WhatsApp delivery are outside this increment.

The [recognition API contract](../../contracts/openapi/recognition.yaml) describes the staff endpoints. Scheduled reporting and approved outbound delivery adapters are the next backlog item.

## Verification

- PHPUnit passed 44 tests and 632 assertions on SQLite and PostgreSQL. Tests cover restricted branches, independence, source access, expired feedback, ineligible staff, and one notice after approval.
- Type checking, Vitest, Vite, Pint and OpenAPI YAML parsing passed. All nine Chromium cases passed on desktop, tablet and mobile. Separate browser sessions nominated, verified, approved and opened the recipient’s notice.
- The existing local Docker database applied the migration. The application returned OK from readiness and served the Recognition workspace.
