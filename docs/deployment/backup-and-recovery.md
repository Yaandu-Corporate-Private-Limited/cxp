# Backup and recovery plan

Keep encrypted PostgreSQL backups and private object versions with a shared recovery manifest and independently managed key recovery. Exclude temporary restricted content and transient queue state. Rebuild dispatch state from durable outbox records. Restore into a quarantined isolated deployment, apply deletions and expiry, verify case and evidence links, rehearse secrets recovery, then authorise cutover. Measure RPO and RTO on representative data. Sprint 10 owns backup scripts, restoration automation and recorded drill results.

## Sprint 10 container snapshot

While writes are quiesced, run `scripts/backup-snapshot.sh NEW_DIRECTORY RECOVERY_CERTIFICATE_PEM` from the Compose project. The script captures the PostgreSQL custom-format dump and the private evidence volume as separate AES-256-GCM CMS files. A completion marker is written after both commands succeed. Store the recovery private key and the Laravel application key independently from the backup.

Unseal in a quarantine area using `scripts/unseal-snapshot.sh BACKUP_DIRECTORY CERTIFICATE_PEM PRIVATE_KEY_PEM NEW_QUARANTINE_DIRECTORY`. Restore the authenticated dump with `pg_restore --exit-on-error` into an empty database on an isolated project. Review and extract the evidence tar into the isolated evidence volume. Verify the recovered content with the original application key and apply retention before cutover. Remove quarantine plaintext according to your operating procedure.
