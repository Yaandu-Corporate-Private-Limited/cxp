# Sprint 0 case and industry traceability

## Review lineage

The case form carries the current review ID and the original aspect indexes returned by the suggestions API. Creating a case rejects a stale review and rejects a negative-ticket link to a positive or missing aspect. Suggested tickets and recognition recommendations reference the exact immutable review revision and aspect position. Manual tickets remain available without a source aspect. Later review corrections preserve existing links to earlier revisions. Feedback expiry removes the review history and nulls the foreign keys while preserving independently retained case records. Existing tickets have no inferred lineage.

## Industry workflows and model provenance

The healthcare and hospitality templates run through the same case and workflow APIs. A synthetic journey published different acknowledgement budgets and different reason requirements for the two imported departments. The service verified the corresponding deadlines, recorded the healthcare breach once across job replay, and applied each transition rule.

New recommendations for classification persist the acknowledged rule version and the provider version in the existing encrypted record. A test stored a synthetic model recommendation under the general profile, then restored the healthcare profile and read back the unchanged provenance. Model responses without an acknowledged rule version fall back to the deterministic classifier. Earlier records retain the provenance available when they were created.

## Outstanding decisions

- R0.1 requires domain-architecture sign-off on lifecycle and lineage.
- R0.2 requires security and platform sign-off and checks against any managed services chosen for the pilot.
- R0.3 requires a signed retention and hold schedule, coordinated deletion and early-erasure replay.
- R0.4 requires safety and product approval for the industry profiles.
- Live integrations, bilingual writing evaluation, accessibility sign-off, representative performance and recovery targets, and production release still require their approved environments or owners. Sprint 1 remains on hold.

## Verification

PostgreSQL passed 74 tests and 1,380 assertions. SQLite passed 73 tests and 1,370 assertions, with the PostgreSQL-only concurrency test skipped. Playwright passed 22 checks across desktop, tablet and mobile. Five edition or viewport-specific checks were skipped by design. The case creation flow loaded the reviewed ticket suggestion at all three sizes and captured screenshots. TypeScript, Vite, PHP formatting and both OpenAPI YAML files passed validation.
