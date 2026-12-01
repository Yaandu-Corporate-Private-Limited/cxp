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

## Classifier and load verification follow-up

The PHP fallback and Python service now use `rules-3`. It detected all 16 critical examples across the three synthetic sets with zero false alarms among 29 noncritical examples. The cases informed the rule changes. They support regression testing and still need an independent clinical evaluation before pilot release. [Updated evaluation](../qa/ai-evaluation.md#rules-version-3-follow-up)

The rebuilt local classifier returned urgent review for a synthetic stretcher fall and normal review priority for a general safety leaflet. There were 10 passing classifier tests and 56 passing backend tests with 908 assertions on each of SQLite and PostgreSQL. Pint and the isolated Redis smoke check passed.

The repeatable load check returned 200 of 200 successful responses at concurrency 8, with p50 of 38.9 ms and p95 of 60.9 ms. The CI-sized run returned 24 of 24 successes. A request to an unavailable local port returned a failure report and exit status 1.

## Local writing acceptance follow-up

Added a container-local acceptance command with six synthetic cases and bilingual review criteria. All six default-mode checks passed against the running classifier. Live acceptance still requires a provisioned model and bilingual review. [Local writing acceptance](../qa/ai-evaluation.md#local-writing-acceptance)

## PostgreSQL workload follow-up

The disposable PostgreSQL workload completed 5,000 queries with 50 database clients and 100,000 synthetic records. This adds inbox and trend plans to the readiness probe results. The follow-up measured authenticated staff inbox, staff intake and asynchronous rule processing locally. Both HTTP p95 targets were missed under mixed load. Public intake and site-equivalent performance and recovery measurements remain pending. [Workload evidence](postgres-workload-rehearsal.md)
