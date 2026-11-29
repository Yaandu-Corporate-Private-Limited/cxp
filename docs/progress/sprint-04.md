# Sprint 4 private feedback classification report

**Objective** Classify first-party feedback privately and provide a scoped human review workflow.

## Delivered

- New first-party intake creates durable analysis work. Laravel Scheduler dispatches IDs to Horizon with urgency sorting, deduplication and reclaimable job leases. Analysis remains separate from intake and manual triage.
- Internal FastAPI/Pydantic service, default deterministic rules, an optional private Ollama adapter and a PHP rules fallback. Laravel applies conservative identifier redaction and safeguards for safety, sensitive data and embedded instructions before any model call.
- Versioned results with language, sentiment, confidence, priority and aspect-level department or category suggestions. Invalid service output or out-of-scope taxonomy falls back to rules. Source policies exclude Google data and fixtures.
- MFA-based review queue and detail screen. Staff can accept, correct, dismiss and retry failed analysis where permitted. Corrections and dismissals require reasons. Original output and encrypted revision history remain available to permitted reviewers.
- Additive analysis and review tables with retention cascades, private network service, Python dependency lockfiles, the evaluation corpus and a CI job. The [review API contract](../../contracts/openapi/feedback-analysis.yaml) documents four staff paths.

Core code is in app/Modules/Intelligence, services/feedback-ai and resources/ai. **AI classification review** is available from the feedback inbox.

## Decisions and scope

Rules are the default private provider. Classification is advisory and does not write original feedback fields or create tickets. Safety flags keep urgent review priority. Existing eligible feedback can be queued with the explicit operator backfill command. The older records are not queued automatically. Ollama transport is tested with mocks, and a real local model is not provisioned. External providers, billing or token telemetry, clinical pilot validation, and case assignment are future work.

The baseline used 18 synthetic English, Tamil or mixed-language examples. It detected three of four labelled safety cases and flagged one of 14 noncritical cases. View the [complete evaluation and limitations](../qa/ai-evaluation.md).

Git branch is `codex/sprint-4-private-ai`. Sprint 5 uses these recommendations when designing cases and departmental tickets.

## Verification

- Laravel passed 20 tests and 197 assertions on both SQLite and PostgreSQL. Tests cover idempotent work, service failure and circuit opening, redaction and safety guards, scoped review, stale revisions and retention cascades. The Redis round trip passed.
- Six Python tests passed, including strict request validation, risk bypass, model timeout fallback and rejection of unpublished taxonomy IDs. The reproducible evaluation ran separately.
- TypeScript, Vite, both Vitest tests, Pint and the OpenAPI YAML parse passed. All nine Playwright tests passed across desktop, tablet and mobile. The expanded journey confirms a correction and its visible history.
- Local migration, application readiness, scheduler and Horizon checks passed. The private FastAPI container is healthy with no published port. An isolated worker request classified a synthetic sample through the rules provider.
