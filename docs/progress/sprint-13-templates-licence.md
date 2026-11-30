# Sprint 13.3 industry templates and offline licence evaluation

Retail, Education and Financial services extend the configurable template catalogue. Organisation administrators apply a template to a selected branch. Existing department codes are reused, existing department names are preserved and reapplying a template adds no duplicate categories.

The local `yaandu:licence-check` command evaluates a signed manifest against a trusted RSA public key, an expected installation ID and the deployment clock. The result is informational and edition access continues to use local feature flags. The [administrator guide](../user/admin-guide.md#offline-licence-evaluation) documents the signature format and independent trust inputs.

## Verification

- `php artisan test --compact` passed 55 tests and 835 assertions on SQLite. The isolated PostgreSQL run passed the same tests and completed a Redis round trip.
- Pint passed on the touched PHP files. `npm run typecheck` passed.
- The app and edge images were rebuilt and the local Compose readiness endpoint responded with `{"status":"ok"}`.
- `docker run --rm --network none` evaluated a synthetic signed licence successfully inside the rebuilt application image with networking disabled. The automated command tests also covered signature tampering, mismatched installation IDs, expiry, future issuance, invalid dates and remote input paths.
- Playwright passed all nine desktop, tablet and mobile tests. The administrator flow applied Retail through the template picker and verified the new department on each viewport. Keyboard sign-in checks passed and organisation structure screenshots were reviewed.
