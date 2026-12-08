# Standalone deployment

Ship a versioned Compose bundle for customer-owned cloud, on-premises and Yaandu-managed dedicated infrastructure. Private networks hold PostgreSQL, Redis, S3, workers and optional AI. Expose only NGINX TLS. Run PHP application, Horizon, Scheduler and Reverb as separate process roles from the same application image. In disconnected sites mirror images, dependency artifacts, approved model weights and fonts, use local DNS and SMTP if available, and exercise the network-restricted runbook.

Per installation provision a database user, Redis ACL and instance isolation, private bucket, application encryption and signing material, secret mounts, independent backups and audit retention. Use a dedicated object identity and private network paths. Introduce no mandatory shared telemetry, central billing or licence heartbeat.

Use signed digest-pinned release images, SBOM and vulnerability checks. Rehearse migration on restored data, apply compatible expand/contract changes, verify readiness, queue drain, scheduler leases and synthetic workflows. Roll back application images only when their schema is compatible. Restore database and objects as a controlled incident procedure when required. Schedule immutable encrypted backups with coordinated application and object manifests, and run restore drills.

## Foundation and release profiles

Establish a minimal reproducible Compose foundation with edge, app, PostgreSQL and Redis. Enable worker/scheduler processes where the feature requires them. Reverb, scanning, private object storage and local model services have explicit feature prerequisites and independently tested failure modes. Production evidence uploads require approved private storage, scan and restore controls before accepting traffic. Document when an approved single-node private volume is sufficient and when object storage is required for multiple app replicas. Provision installation-specific keys, networks, stores and backup destinations and demonstrate isolation using two synthetic installations.
