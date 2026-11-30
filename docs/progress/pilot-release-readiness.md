# Pilot release readiness follow-up

## Completed locally

- Added the read-only `feedback:retention-preview` command. The local application returned aggregate counts, and the backend tests verified that preview leaves records intact and that the existing purge detaches an eligible case link while preserving the case.
- Automated encrypted recovery in Compose CI. The local rehearsal restored the migrated PostgreSQL schema, verified readiness against the restored database, and followed the restored case and ticket link to the expected encrypted attachment in the evidence archive. The test decrypted the expected synthetic payload.
- Signed a release archive of local app, edge and classifier images with a disposable key and verified it. Verification rejected the archive after it was modified.
- Sent 200 successful requests to the local readiness endpoint at concurrency 8. Median was 50.3 ms and p95 was 189.3 ms on this workstation. The app rebuild briefly returned 502 during upstream address refresh and subsequently recovered without an edge restart.
- Added the expanded 18-record synthetic classifier benchmark to CI. The current rules detected five of nine critical cases, with one false alarm among nine noncritical cases. All eight Python classifier tests passed. [Expanded safety evaluation](../qa/ai-evaluation.md#expanded-release-readiness-set)
- All 15 synthetic Playwright checks passed across desktop, tablet, mobile, wide and compact viewports. This covered keyboard navigation and the staff-to-customer journey.
- SQLite and isolated PostgreSQL each passed 56 tests and 863 assertions. Pint passed on the changed PHP files. The isolated Redis check passed.

## Outstanding pilot decisions

- Privacy and operations owners must approve case and evidence expiry, retention holds, and backup lifecycle and erasure replay before coordinated deletion can run against pilot data.
- Release owners must provide production signing credentials, an approved image scan method, representative load and recovery targets, and a cutover environment.
- Safety and accessibility owners must adjudicate the evaluation and approve release thresholds and screen-reader coverage. Pilot sponsor and workflow owners must sign off UAT, handover and live deployment.
- Provider activation needs the chosen staging identity provider and the separate Google, SMS and WhatsApp approvals.
