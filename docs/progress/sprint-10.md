# Sprint 10 operational readiness

- Added a first-party feedback webhook that verifies a timestamped signature over the exact payload, scopes intake to an installation-configured branch and deduplicates accepted events. It is disabled by default. The [operations API contract](../../contracts/openapi/operations.yaml) documents the signature and readiness endpoints.
- Added an aggregate audit for retention runs. The purge deletes expired feedback and its cascading event, search and analysis records. Records linked to private objects are counted as deferred for a coordinated deletion.
- Added minimal public readiness checks and a CLI diagnostic for schema and queue connectivity. Added signed image archives and encrypted database and evidence snapshot scripts.

## Local evidence

- PHPUnit passed 40 tests and 553 assertions on SQLite and PostgreSQL. Coverage includes invalid and out-of-window signatures, altered payload bytes, replay, conflicting events, deferred evidence and health failure. Type checking, Vitest, Vite and all nine Chromium checks passed.
- The local Compose upgrade applied the additive audit migration. The database and queue checks passed. Forty localhost readiness requests across four concurrent clients all succeeded, with median 26.0 ms and p95 151.3 ms. This was a health endpoint smoke test.
- An isolated Compose drill recovered a synthetic PostgreSQL record and a synthetic evidence file. A bundle containing the local app, edge and AI images verified and loaded. Changing the archive caused verification to fail. Keys and containers used in the drill were disposable.

## Remaining release gates

Automatic approval review blocked Docker Scout because it could send private image package metadata to an external service. The vulnerability scan requires separate authorisation or an approved offline scanner. Google reads and publishing remain disabled pending provider and deployment approval. Production signing, representative performance testing and a cutover rehearsal remain release gates.
