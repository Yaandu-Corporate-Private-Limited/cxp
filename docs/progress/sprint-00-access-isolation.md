# Sprint 0 authorization and installation isolation

## Changes and evidence

Pending ticket notices now recheck the recipient's live ticket scope before email or Reverb delivery. The API hides notices for tickets the current staff member can no longer open and denies marking them read. Executive level-four breach notices remain available under their dedicated permission with no ticket link unless the recipient also has ticket access. Reverb messages contain a refresh flag. Persisted notice claims suppress retries after denied delivery.

Feature checks cover revoked department access to a previously issued signed download, ticket detail and ticket mutation, revoked branch access to report rows and export, attempted customer validation of a different case, denied queued notice delivery, and preserved executive escalation. Existing scheduled-report tests verify cancellation after approver revocation. Existing broadcast tests deny another staff member's channel.

The two-instance browser check launches separate disposable fixture apps with distinct SQLite databases and encryption keys. Both seed the same staff identity. An authenticated cookie from the first installation receives HTTP 401 at the second, and each installation can update and retain its own settings independently. CI enables the check on a second loopback port using `YAANDU_ISOLATION_PORT`.

## Verification

- PostgreSQL passed 71 tests and 1,329 assertions.
- SQLite passed 70 tests and 1,319 assertions, with one PostgreSQL-only test skipped.
- Playwright passed 22 browser checks, including the two-instance scenario and staff workflows at all three viewport sizes. Five checks were skipped by design (three Standard-edition checks and two duplicate viewport runs of the isolation test).

## Outstanding gate evidence

The browser fixture proves application session and record isolation. Production-equivalent database, Redis, private evidence storage and backup isolation still require a rehearsal using separate deployment resources. Security and platform owners must approve the access matrix and evidence before closing R0.2. Sprint 1 remains on hold.
