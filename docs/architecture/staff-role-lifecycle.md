# Existing staff role lifecycle

Installation administrators can edit existing roles in place. A built-in edit stores an override keyed by the original role identifier, which preserves active grants and their scope. System administrator remains protected. Existing role scopes stay fixed.

Removal requires all active grants to be moved or revoked. The server serializes removal with grant changes. A retired built-in role stays recorded so the default configuration cannot recreate it. Historical grants retain their role identifiers.

## Verification

`DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --compact --filter 'OrganisationAccessTest|RouteAuthorization'` passed 16 tests and 1,019 assertions. The staff bulk Playwright spec passed on desktop, tablet and mobile using disposable databases. The migration also ran on the local PostgreSQL installation and the application readiness check passed.
