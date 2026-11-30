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

## Product editions

The application supports three local edition profiles and individual feature overrides. Enterprise remains the default for existing installations. The API and UI enforce the same availability rules. The scheduler pauses report generation and delivery when scheduled reports are disabled. Enterprise SSO still requires explicit provider configuration.

- 59 backend tests and 982 assertions passed on SQLite and disposable PostgreSQL. Pint, TypeScript and Vite passed.
- Playwright passed three Standard edition checks across desktop, tablet and mobile. They exercised core reports and checked that restricted links and direct workspace access were unavailable.
- Rebuilt the local Compose app and edge with the default edition. The readiness endpoint returned `{"status":"ok"}`.

## Guided setup

Installation administrators can step through account security, organisation settings, structure, feedback channels, deployment services, workflow and SLA, and a final review. Each step uses existing permission-checked pages and offers a return link that refreshes its state. The guide starts after administrator bootstrap and MFA.

- 59 tests and 993 assertions passed on SQLite and disposable PostgreSQL. Pint, TypeScript, Vite and OpenAPI parsing passed.
- Playwright passed 12 browser tests at desktop, tablet and mobile widths. The setup journey checked keyboard focus, the configuration round trip, active step state and no horizontal overflow. Setup screenshots were reviewed at all three sizes.
- The local Docker app and edge were rebuilt and the readiness endpoint returned `{"status":"ok"}`.

## Reporting and action queues

Reports use one scoped grouped query for the sentiment chart. Each category drills down through the existing report interface. The new critical feedback queue includes urgent feedback and unreviewed safety flags. The pending validation queue uses the existing eligible customer-validation cohort. A branch-scoped test exposed ambiguous feedback columns in the shared report query after joins. The scope now qualifies those columns.

The chart, queues, dedicated role dashboards and advanced report builder have separate acceptance scope. This increment adds the chart and both queues.

- 60 tests and 1,027 assertions passed on SQLite and isolated PostgreSQL, including source-to-report scope and the chart and queue drill-downs. Pint, TypeScript, Vite and the OpenAPI syntax check passed.
- Playwright passed 12 tests at desktop, tablet and mobile widths. The browser opened a sentiment drill-down, verified both action queues and captured chart screenshots for visual review.
- The rebuilt local Compose stack returned a healthy readiness result.

## Notification template editor

MFA-verified installation administrators can edit and reset eight staff notice messages. Each edit records a revision and an audit event. New notices snapshot the effective wording. Previously queued notices retain their original text and event idempotency.

- 61 backend tests and 1,050 assertions passed on SQLite and disposable PostgreSQL. Pint, TypeScript, Vite and OpenAPI syntax checks passed.
- Nine browser tests passed at desktop, tablet and mobile sizes, with save, reload and restore verified at every size. Screenshots were reviewed.
- The additive migration applied to the local Compose stack and readiness returned `{"status":"ok"}`.

## Report builder

The Professional and Enterprise editions can save personal report definitions with a rolling UTC date window, scoped selectors and up to 12 catalogue metrics. Previews recalculate live counts under current permissions. Results link to regular report drill-downs and exports. Definitions are owner-scoped and revision checks prevent overwriting a newer edit.

- 62 backend tests and 1,069 assertions passed on SQLite and isolated PostgreSQL. Access, ownership, revoked scope, and stale updates were tested. Pint, TypeScript, Vite and OpenAPI syntax checks passed.
- Nine browser tests passed across desktop, tablet and mobile, including saving, reloading, running and removing a report. Result screenshots were reviewed at each size.
- The saved-report migration applied successfully and the local Compose stack passed readiness.

## Bilingual response draft starters

Staff with case drafting access can request an English or Tamil starter. The application selects approved local wording. Public suggestions are generic. Private suggestions can use one permitted topic from an accepted or corrected feedback analysis. The service excludes the original feedback text and reviewer notes. Requesting a suggestion creates no response record. Draft saving and approval use the existing workflow.

This delivers a local drafting aid. General translation, free-form model drafting and the clinical safety evaluation of future model-assisted text remain outside this increment.

- 63 backend tests and 1,081 assertions passed on SQLite and isolated PostgreSQL. Pint, TypeScript, Vite and OpenAPI checks passed.
- Playwright passed 12 tests across desktop, tablet and mobile. The staff journey selected Tamil, inserted a starter and proceeded through the existing response workflow. Screenshots were reviewed at all three sizes.
- The local Compose stack was rebuilt and returned a healthy readiness response.

## Open master-prompt scope

Provider-specific sync tooling and verification are open. Local model translation and drafting are implemented as opt-in previews and await model validation and activation. Provider-specific email, SMS, WhatsApp and Google capabilities require the corresponding access and approval. Coordinated deletion requires approved retention and hold rules. See the [pilot release gates](pilot-release-readiness.md#outstanding-pilot-decisions) for production release and acceptance.

## Email verification at feedback submission

Public forms can require a verification code when the customer provides an email address. Anonymous submissions still receive their tracking code. Verification binds a ten-minute challenge to an email address and a single scoped submission key. Identical retries return the same receipt while the challenge is valid. Database storage uses keyed digests and expired challenges are pruned. The queue job is encrypted. The feature ships disabled and case-tracking OTP has its own setting.

- SQLite passed 65 tests and 1,117 assertions, including email delivery through the in-memory transport. Isolated PostgreSQL passed the verification and replay tests with 1,114 assertions. Pint, TypeScript, Vite and OpenAPI parsing passed.
- Playwright passed all 15 checks across desktop, tablet and mobile. Code inputs were masked in the screenshots reviewed.
- The local Compose migration applied successfully. Readiness returned `{"status":"ok"}` with verification disabled.

## Role dashboards

Added layouts for executive management, branch management, customer experience, department management, department executives and quality assurance. The choices come from active reporting grants. Administrators can inspect all six. Counts and record links reuse live reporting scope and the last 30 UTC calendar days.

- 66 backend tests with 1,133 assertions passed on SQLite and isolated PostgreSQL, including branch and assigned-ticket isolation. Pint, the frontend build and OpenAPI parsing passed.
- Playwright passed 15 checks across desktop, tablet and mobile. The staff flow switched roles and opened a linked metric. The layouts were reviewed at each size.
- Rebuilt the local Compose stack and verified readiness.

## Managed webhook delivery history

Installation administrators can inspect a managed connection's daily delivery outcomes for the last 30 UTC calendar days. The counters separate accepted submissions, duplicate retries, signed rejections and conflicts. Unsigned and invalidly signed requests never add history. The scheduler prunes older days. The sender can retry using a fresh timestamp and the same event ID and payload. The history retains no payload, event ID or signing material.

- SQLite and isolated PostgreSQL each passed 66 tests and 1,145 assertions. The new checks cover all four counters, authentication isolation, redaction and expiry. Pint, TypeScript, Vite and OpenAPI parsing passed.
- Playwright passed 15 tests across desktop, tablet and mobile. The history panel was reviewed at all three sizes.
- The additive migration applied to the local Compose stack and readiness returned `{"status":"ok"}`.

## Customer feedback attachments

The public form can accept one scanned PDF, PNG or JPEG when the operator enables attachments and configures the approved scanner. Accepted bytes and the filename are encrypted in PostgreSQL and removed with the feedback record. Sensitive feedback access and a short-lived signature are both verified at download. The attachment is outside classifier input and the download is audited.

- 67 backend tests and 1,168 assertions passed on SQLite and isolated PostgreSQL, including disabled uploads, rejected scans, replay, signed downloads, branch isolation and cascade expiry.
- Playwright passed 18 checks across desktop, tablet and mobile. Multipart upload controls and the synthetic file submission were reviewed visually. Pint, TypeScript, Vite and OpenAPI YAML checks passed.
- The local Compose migration and readiness check passed with public uploads disabled. The deployed app reached the local scanner with a harmless synthetic file.

## Outcome measures

Reports now include business response and customer-confirmed resolution rates, first-cycle SLA compliance, average elapsed acknowledgement and resolution times, and average feedback rating. The rates use explicit numerator and denominator cohorts. Each card links to scoped records. SLA calculations use the recorded effective deadline and exclude reopened cycles.

- 68 backend tests and 1,201 assertions passed on SQLite and isolated PostgreSQL. Tests cover denominators, elapsed time, reopened cycles and branch scope. Pint, TypeScript, Vite and OpenAPI parsing passed.
- Playwright passed 18 checks across desktop, tablet and mobile. Outcome cards and report drill-downs were exercised and screenshots reviewed.
- The rebuilt local Compose stack returned a healthy readiness response.

## Optional local model writing

Eligible first-party anonymous feedback can be translated after a permitted staff member approves the source for local processing. Input guards block sensitive matches, critical flags and embedded instructions. Model drafting uses only the approved bilingual starter. Both tools produce unsaved previews and keep the existing independent response approval flow.

- SQLite and isolated PostgreSQL passed 69 backend tests and 1,215 assertions. The enabled-path tests used synthetic HTTP responses and verified model access, source restrictions and private and public draft behavior.
- All 11 Python tests passed. The local writing case exercised the opt-in switch, refused prompt-like input before the model call, and rejected an invalid structured model response.
- Playwright passed 18 checks across desktop, tablet and mobile. The translation path used a synthetic model response. Screenshots, TypeScript, Vite, Pint and both OpenAPI YAML contracts were checked.
- The local app reached the internal writing endpoint and confirmed it is unavailable in the default rules configuration. Live English and Tamil model output remains unverified pending model selection and setup.

## Operational KPI catalogue

Added actionable grievances, recurring complaints, reopened cases, escalated tickets, approved recognition and pending corrective-action plans to the applicable reports and queues. The measures use current record access. Recognition and corrective action use their source-workspace permissions. Scheduled reporting excludes these two permission-specific measures and the existing personal response-review queue.

- SQLite and isolated PostgreSQL passed 70 tests and 1,259 assertions. Scoped fixtures verified all six counts and their source links. TypeScript, Vite, Pint and OpenAPI YAML parsing passed.
- Playwright passed nine desktop, tablet and mobile staff checks, including the recurring complaint drill-down and corrective-action entry.
- The updated local Docker stack passed readiness.

## Sender-side webhook retries

A standalone standard-library client sends or retries one signed feedback event. It uses the original event ID and exact payload bytes, re-signs at each attempt, honours bounded retry delays and reports accepted, already accepted, rejected and retry-later outcomes. It does not follow redirects.

Three loopback tests verified signature input, exact payload replay, terminal conflicts and redirects, transient exhaustion and redacted command output. CI includes the tests. External provider sync and retries still depend on provider access and approval.

## Dashboard charts

Reports now include 12 additional charts alongside the sentiment distribution. Charts use existing report permissions and open scoped record lists with the selected dates and grouping. Reviewed aspect charts count positive and negative topic labels from staff-reviewed analyses. A migration and backfill project those labels into reporting without storing review text.

- SQLite and isolated PostgreSQL each passed 70 tests and 1,296 assertions. PHP formatting, TypeScript, Vite and OpenAPI parsing also passed.
- Playwright passed nine checks across desktop, tablet and mobile, plus three mobile checks after the final layout update.
- The local Docker stack applied the migration and ran the aspect backfill. The rebuilt stack passed readiness.
