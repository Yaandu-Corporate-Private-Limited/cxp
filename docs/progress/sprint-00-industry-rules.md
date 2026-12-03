# Sprint 0 industry rule profile verification

Moved clinical classification terms and routing into a versioned healthcare profile shared by PHP and Python. The general profile routes service feedback using general terms while retaining shared safety, sensitive-data and instruction guards. Existing deployments default to the unchanged healthcare policy. The same topic IDs work across both profiles. The internal classifier checks the requested policy version before dispatch, and Laravel rejects mismatched output.

## Verification

- SQLite passed 71 tests and 1,331 assertions with one PostgreSQL-only test skipped.
- Isolated PostgreSQL passed 72 tests and 1,341 assertions.
- All 13 Python classifier tests passed. A separate process started the service with the general profile and verified general routing and mismatch rejection.
- Existing healthcare safety and multilingual regression fixtures passed. PHP formatting and whitespace checks passed.

## Outstanding

This increment verifies classifier configuration and rollback of the selected deterministic profile. The full R0.4 gate still requires approval of the safety floor and industry-pack ownership. The subsequent workflow and provenance evidence is recorded in the [Sprint 0 traceability follow-up](sprint-00-traceability.md). Sprint 1 remains on hold.
