# Upgrade and rollback plan

Status is design only. Sprint 10 will deliver tested scripts. Record current version and compatibility, save and verify an encrypted recovery point, and rehearse the migration in a quarantined restore. Drain workers, protect the scheduler from overlap, apply forward migrations, start the signed release, then run readiness and synthetic workflow checks. Roll back the image only with a compatible schema. For incompatible failure, freeze writes and use the approved coordinated restore and reconciliation procedure.

## Sprint 10 release bundle

Create a signed archive using `scripts/release-bundle.sh create RELEASE.tar.gz PRIVATE_KEY_PEM APP_IMAGE EDGE_IMAGE AI_IMAGE`. Use platform-appropriate images identified by release tags. Verify the archive with `scripts/release-bundle.sh verify RELEASE.tar.gz TRUSTED_PUBLIC_KEY_PEM` before loading it. Distribute the public key through a trusted channel independently of the archive and signature. Import verified images with `gzip -dc RELEASE.tar.gz | docker image load`.

Take and verify a recovery snapshot before an upgrade. Apply forward migrations with `docker compose run --rm -T app php artisan migrate --force` and start the release. Check `/health/ready`, `php artisan yaandu:health` and the worker. For a backwards-compatible schema, restart the previous signed images if needed. For an incompatible schema, keep writes quiesced and follow the coordinated recovery runbook.
