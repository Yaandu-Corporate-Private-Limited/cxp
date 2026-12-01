# Upgrade and rollback plan

Status is design only. Sprint 10 will deliver tested scripts. Record current version and compatibility, save and verify an encrypted recovery point, and rehearse the migration in a quarantined restore. Drain workers, protect the scheduler from overlap, apply forward migrations, start the signed release, then run readiness and synthetic workflow checks. Roll back the image only with a compatible schema. For incompatible failure, freeze writes and use the approved coordinated restore and reconciliation procedure.

## Sprint 10 release bundle

Create a signed archive using `scripts/release-bundle.sh create RELEASE.tar.gz PRIVATE_KEY_PEM APP_IMAGE EDGE_IMAGE AI_IMAGE`. Use platform-appropriate images identified by release tags. Verify the archive with `scripts/release-bundle.sh verify RELEASE.tar.gz TRUSTED_PUBLIC_KEY_PEM` before loading it. Distribute the public key through a trusted channel independently of the archive and signature. Import verified images with `gzip -dc RELEASE.tar.gz | docker image load`.

Take and verify a recovery snapshot before an upgrade. Apply forward migrations with `docker compose run --rm -T app php artisan migrate --force` and start the release. Check `/health/ready`, `php artisan yaandu:health` and the worker. For a backwards-compatible schema, restart the previous signed images if needed. For an incompatible schema, keep writes quiesced and follow the coordinated recovery runbook.

## Gateway recovery during app replacement

The Compose edge refreshes the PHP application address through Docker DNS every five seconds. With the updated edge image running, an app-only replacement can pick up a different address without an edge restart. Requests can fail while a single app replica is being replaced or while the edge refreshes the address. Wait for `/health/ready` before starting the synthetic workflow checks. Install the updated edge image when upgrading from a release that resolves the app address only at startup.

## Local readiness load check

With the local Compose edge running, use `python3 scripts/readiness-load.py --requests 200 --concurrency 8`. The script only connects to the local readiness endpoint and prints successes, failures and latency percentiles for successful requests. It exits with status 1 if a request fails. The Compose CI smoke test uses 24 requests and four workers. Representative pilot testing still requires approved traffic, a staging environment and agreed acceptance targets.

## Dependency inventory

Run `python3 scripts/dependency-inventory.py > dependency-inventory.json` with Python 3.11 or newer to generate an offline inventory from the Composer, npm and classifier lockfiles. It reports package names and locked versions. Capture OS packages and perform vulnerability scanning separately when preparing a production image. Set `APP_VERSION` to the release label to display it in Operations, and record changes in the [changelog](../../CHANGELOG.md).

## Mandatory ticket closure constraint

The PostgreSQL migration inspects existing cases before installing the write guards. Schedule it in the migration window because it takes write locks on cases and tickets. If it rejects existing data, review the affected cases with the accountable owners. Reopen the parent or complete and verify the required work through the authorized workflow before retrying. The migration makes no data correction automatically.

## Reviewed aspect lineage

The additive casework migration gives new suggested tickets and recognition recommendations nullable references to review history. Apply the migration before enabling the updated case creation flow. Existing rows retain null lineage. Normal feedback expiry clears the review foreign key while leaving the independent operational record.
