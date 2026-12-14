# Repository instructions

- Build the Yaandu CX platform as a standalone single-organisation product. Start with the approved sprint and its acceptance criteria. Record scope changes and architectural decisions before adopting them.
- Preserve pre-existing user work. Inspect Git status before editing. Use codex/ feature branches and scoped commits. Stage explicit paths. Treat kmch-pilot as a local reference area and keep its review payload out of product fixtures, commits, CI, and deployments.
- Use Laravel modules with explicit application services, scoped query builders and Policies. Authorise actions, resource queries, exports and broadcasts server-side. Include cross-branch, cross-department and customer isolation tests.
- Use PostgreSQL constraints and transactions for invariants, an outbox for durable side effects, versioned workflow and SLA policies, and repeatable database migrations. Never run destructive reset commands against shared or production databases.
- Use synthetic fixtures, including English and Tamil feedback. Keep secrets, contact data, feedback bodies, credentials, and provider payloads out of logs and test artifacts. Use local or rules-based AI by default and retain human control of consequential actions.
- Keep Google disabled pending approved capabilities. Do not scrape, import pilot reviews, or send restricted source content to AI. See docs/integrations/google-feasibility.md.
- Update OpenAPI, test evidence, operational guides and sprint status with changes. Record actual commands and results. Screens require role-aware desktop, tablet and mobile checks, accessibility checks, and visual review.
- External deployments, production access, integration activation and outbound actions require explicit authorisation. Sprint 1 requires approval of Sprint 0.
- Server-database CI runs PHP tests with `--fail-on-skipped` and allows zero skips. For a local SQLite suite, omit that flag. The two case-closure concurrency tests intentionally skip on SQLite because they require separate transactions on a server database.
