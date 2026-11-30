# Operations and feedback questions

This increment covers the read-only operations console, public single-choice questions, and release inventory tooling from the master prompt.

- MFA-verified installation-wide organisation administrators can view database and queue readiness, Horizon state, configured classifier settings, release version, redacted audit metadata and recent purge runs. Branch-scoped managers are denied. The public readiness endpoint still returns only its aggregate status.
- Operators configure English and Tamil questions in `config/feedback.php`. The public form validates the question revision and option IDs. Submitted labels are encrypted with the feedback record, visible through its scoped detail, and removed by the existing feedback purge. The release ships with an empty questions list. Installations can enable questions without changing their existing channels.
- The dependency inventory command reads lockfiles offline. The changelog collects the current unreleased changes.

## Local verification

- PHPUnit and Pint passed on the changed PHP files. The feature tests cover authorisation and stale MFA, audit action and cursor filters, audit payload redaction, question localisation and validation, stale question versions, idempotency, scoped reads and expiry.
- Type checking, Vite and OpenAPI YAML parsing passed.
- The dependency inventory was generated and verified to include representative packages from all four groups.
- SQLite and isolated PostgreSQL passed 58 tests and 964 assertions each. PostgreSQL verification included the isolated Redis round trip.
- Playwright passed 12 tests at desktop, tablet and mobile widths. Operations and the Tamil feedback form had no horizontal overflow, and their screenshots were reviewed.
- The local app and edge were rebuilt. The question-answer migration applied successfully and the readiness endpoint returned `{"status":"ok"}`.
