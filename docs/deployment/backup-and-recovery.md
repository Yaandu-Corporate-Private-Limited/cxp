# Backup and recovery plan

Keep encrypted PostgreSQL backups and private object versions with a shared recovery manifest and independently managed key recovery. Exclude temporary restricted content and transient queue state. Rebuild dispatch state from durable outbox records. Restore into a quarantined isolated deployment, apply deletions and expiry, verify case and evidence links, rehearse secrets recovery, then authorise cutover. Measure RPO and RTO on representative data. Sprint 10 owns backup scripts, restoration automation and recorded drill results.
