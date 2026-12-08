# System architecture

NGINX terminates TLS, serves the Vue application and proxies Laravel REST and authorised Reverb channels. Staff and customer views have separate authentication contexts and response projections. One modular monolith owns PostgreSQL. Horizon uses Redis to deliver queue work. Laravel Scheduler dispatches time-based reminders, escalations, retention and monitoring tasks. S3-compatible private storage holds quarantined and approved objects. FastAPI is an internal, optional classification boundary. No installation uses another installation's stores, keys or users.

```mermaid
flowchart LR
    Staff --> Edge[NGINX]
    Customer --> Edge
    Edge --> App[Laravel API and Vue client]
    Edge --> Live[Reverb]
    App --> DB[(PostgreSQL)]
    App --> Storage[(Private S3)]
    App --> Redis[(Redis)]
    DB --> Worker[Horizon and Scheduler]
    Worker --> Redis
    Worker --> AI[Internal FastAPI]
    AI --> Local[Local model]
    Worker --> Live
    Worker --> Channels[Configured outbound adapters]
```

Modules are Identity, Organisation, Intake, Taxonomy, Intelligence, Casework, Workflow and SLA, Resolution, Customer Portal, Notifications, Reporting, Integrations and Governance. Modules expose application commands and queries, publish typed events, and own their tables. Shared primitives cover identity, clocks, scoped policy and object references. Intake commits independent of AI or delivery. A transactional outbox records work, Redis carries job identifiers and PostgreSQL remains the source of durable processing state. Consumers use dedupe keys, locking and bounded retries. Operations surfaces expose lag, failure and retry using redacted metadata. Apply optimistic version checks to staff edits and row locks to transitions and case closure.

Proposed root layout is Laravel at the repository root with modules under app/Modules, Vue under resources/js, FastAPI under services/feedback-ai, deploy definitions under infra, schemas under contracts, and test suites under tests. Existing pilot enterprise gaps include shared identity, server-side authorisation, durable persistence, jobs, audit, and release tooling. Reuse pilot workflow terminology and abstract theme groupings after review. Exclude its localStorage model and bundled data from product runtime.

## Sprint 0 review constraints

Use a single organisation per installation. The physical scope proposed for review is a branch-owned department, with optional shared service taxonomy for cross-branch rollups. Resource permissions resolve from the authenticated principal, capability and branch/department/assignment scope. Lists, aggregate queries, downloads, jobs, broadcasts and customer projections use the same scope semantics and check current grants before sensitive delivery.

One actionable case has one accountable owner and one or more departmental tickets as required by triage. Accepted aspects carry stable identity and lineage to the resulting tickets or recognition recommendations. Closure, reopening and mandatory child mutations share the case serialization boundary. Independent corrective-action verification binds to the exact action and evidence revision. Customer confirmation binds to a specific released resolution round and customer grant. Silence can close administratively as unverified. Publication, internal resolution, and customer satisfaction are separate events.

Keep deterministic privacy and safety minimums active for all industries. Store vertical terminology, taxonomy, routing, clinical critical rules and workflow defaults in versioned, validated configuration. Record the applied version. Template and policy changes must preserve historic interpretation and operate with AI and external providers unavailable. Configure differentiated worker pools or precomputed views only after profiling scoped queries and lag.
