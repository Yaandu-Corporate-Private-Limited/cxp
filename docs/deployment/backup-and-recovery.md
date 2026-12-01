# Backup and recovery plan

Keep encrypted PostgreSQL backups and private object versions with a shared recovery manifest and independently managed key recovery. Exclude temporary restricted content and transient queue state. Rebuild dispatch state from durable outbox records. Restore into a quarantined isolated deployment, apply deletions and expiry, verify case and evidence links, rehearse secrets recovery, then authorise cutover. Measure RPO and RTO on representative data. Sprint 10 owns backup scripts, restoration automation and recorded drill results.

## Sprint 10 container snapshot

While writes are quiesced, run `scripts/backup-snapshot.sh NEW_DIRECTORY RECOVERY_CERTIFICATE_PEM` from the Compose project. The script captures the PostgreSQL custom-format dump and the private evidence volume as separate AES-256-GCM CMS files. A completion marker is written after both commands succeed. Store the recovery private key and the Laravel application key independently from the backup.

Unseal in a quarantine area using `scripts/unseal-snapshot.sh BACKUP_DIRECTORY CERTIFICATE_PEM PRIVATE_KEY_PEM NEW_QUARANTINE_DIRECTORY`. Restore the authenticated dump with `pg_restore --exit-on-error` into an empty database on an isolated project. Review and extract the evidence tar into the isolated evidence volume. Verify the recovered content with the original application key and apply retention before cutover. Remove quarantine plaintext according to your operating procedure.

## Automated recovery rehearsal

After building the application image, run `bash scripts/rehearse-recovery.sh` from the repository. The script uses a disposable Compose project with internal networking and temporary database, application and recovery credentials. It migrates a fresh database, seeds a synthetic case and an encrypted ticket attachment, then takes and unseals a snapshot. It restores to a fresh database, checks application readiness against the restored schema, and decrypts the object selected through the restored case and attachment records. CI runs the same rehearsal.

Before pilot cutover, repeat recovery with approved representative volumes, key custody and recovery procedures. Record measured recovery time and the oldest recoverable data point. Apply the approved erasure and hold rules in quarantine before returning any restored data to service.

## Two-installation rehearsal

Run `bash scripts/rehearse-isolation.sh` using an already-built local application image and locally available PostgreSQL and Redis images. Use `REHEARSAL_APP_IMAGE` to select a specific application image. The rehearsal starts two randomly named Compose projects on private networks, writes synthetic markers using the same database, Redis key and evidence path in both instances, and checks they each retain their own values. It uses independent backup directories and recovery certificates, restores the two databases, compares the encrypted evidence archives and checks that either recovery key fails on the other backup. The script removes its temporary containers, volumes and keys. It does not need an edge service or published ports.

## Retention replay in quarantine

The recovery rehearsal now snapshots synthetic expired feedback before purging the source, then restores the earlier snapshot to a private database. Re-running the existing feedback expiry command removes the eligible record, search terms, events and inline attachment. It detaches the feedback link from the case, while preserving the case, ticket evidence and feedback deferred for a private object. A second run deletes zero eligible records. This tests replay of stored expiry timestamps. Early erasure requests and legal holds require the separately approved replay process before a pilot restore can return to service.
