# Staff passwords and custom roles

The installation administrator retains full access to enabled modules after MFA. Organisation-specific roles are stored in the installation database and assigned using the existing scoped grants. Built-in role definitions remain available. Custom roles use the existing permission catalogue for their scope and cannot grant organisation administration. Scope is fixed when a role is created so existing assignments retain their intended boundaries. Permission edits apply to current grants and are audited.

An MFA-verified staff member can change their password with their current password. The change revokes database sessions and outstanding password reset tokens and rotates the remember token. Reset-link requests remain account-neutral. Production installations using the log or array mail transport show that reset email is unavailable. Hostinger password reset email still needs an approved SMTP configuration.

Verification uses synthetic staff and fixture data. SQLite passed 76 tests with one database concurrency test skipped. MariaDB passed all 76 tests before the final reset-mail guard regression check was added. TypeScript, frontend unit tests, Vite build, OpenAPI YAML parsing, and Pint passed.

The staff Playwright suite passed all nine desktop, tablet, and mobile checks. Screenshots of the custom role editor and password form were captured at each viewport and visually reviewed.
