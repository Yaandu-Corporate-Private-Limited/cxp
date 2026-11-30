# Sprint 0 mandatory-ticket closure remediation

## Scope and decision

PostgreSQL now rejects case closure while mandatory work is unresolved and rejects direct writes that introduce unresolved mandatory work into a closed case. The existing application paths acquire the case lock first, preserve scoped authorization and use the existing conflict response. Reopening a mandatory ticket through the workflow reopens its parent in the same transaction when required. The database advances the parent row version when writing unresolved mandatory work so a concurrent close must reconcile with that write. The migration fails if it finds pre-existing violations, leaving remediation to accountable case owners.

The staff form restores the last loaded case status when the save encounters a conflict. It retains the entered reason and shows the server's error using the existing alert. The API response contract is unchanged.

## Verification

- PostgreSQL 17 in a disposable database passed 71 tests and 1,306 assertions. The new test uses two sessions, exercises both close-versus-create orders and two close-versus-reopen orders, checks lock contention, and verifies the final persisted state.
- SQLite passed 70 tests and 1,296 assertions. The PostgreSQL-only concurrency test was skipped as designed. This suite also exercises the authorized parent closure and dependency rules through the API.
- Playwright passed 18 scenarios across desktop, tablet and mobile. Three Standard-edition-only scenarios were skipped under the default edition. The closure journey asserts the conflict alert and restored Open selection. Screenshots for all three viewports were visually reviewed after the fix.
- Both frontend unit tests passed. TypeScript, Vite, PHP formatting and whitespace checks passed.

## Outstanding

The closure concurrency evidence addresses one part of R0.1. The architecture owner must still approve the lifecycle design and full traceability evidence. R0.2 access and isolation, R0.3 privacy lifecycle and R0.4 industry configuration remain open. The recommended next remediation is R0.2 scope and revocation evidence, with Sprint 1 held until the architecture gates pass and sponsor approval is recorded.
