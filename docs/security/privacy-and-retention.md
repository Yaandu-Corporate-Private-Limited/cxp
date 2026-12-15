# Privacy and retention architecture

The [proposed lifecycle contract](data-lifecycle-contract.md) specifies the A03 design. The [counsel decisions](privacy-open-questions-for-counsel.md) and [implementation gaps](data-lifecycle-gap-and-backlog.md) remain open. The sections below record existing behavior and earlier planning assumptions.

Inventory purposes, source, controller and processor responsibilities, notices, permissions, subprocessors, storage locations and expiry per deployment. Record notice or consent version and permitted channel. Separate contact, sensitive text and evidence from operational metadata and encrypt them with customer-owned key material. Use anonymous submission without requiring identity. Limit notifications to generic status and a secure entry point. No feedback, customer contact, OTP, token, or private message belongs in logs or third-party error tools.

| Class | Proposed lifecycle or pre-release decision |
|---|---|
| First-party case content | Pilot customer sets periods from closure and reopening based on purpose, sector requirements and policy. Require a signed schedule before real data. Shorter periods may apply to attachments and contact. |
| Contact, consent and rights | Access and correction through verified requests. Export minimally, route erasure through a tracked workflow, retain documented lawful holds and consent evidence only as needed. |
| OTP and sessions | Technical challenge and session windows are flow-specific. The current customer OTP challenge expires after 10 minutes, and customer session duration uses configuration. Physical removal is a separate lifecycle decision. Store hashed secrets, rate-limit issue and verification, expire abandoned flows. |
| Provider content | Production Google disabled. Any approved transient cache expires within the approved window and is excluded from backups and downstream indexing. |
| Audit and backups | Redacted metadata and dedicated access. Site selects approved retention. Remove expired backups by lifecycle and protect live holds in a separate process. Restore in quarantine, replay erasure tombstones, check restricted expiry, then release. |
| AI and search | Index and process only permitted content. Expire vectors, snippets, transcription and caches together with source data. External AI requires pre-approved purpose, data scope, location and provider retention. |

The proposed retention worker would inventory active storage, private objects, async jobs, search, caches and eligible copies, and consult the shared hold and source controls. The current feedback purge has no general hold check. Record outcomes with minimal identifiers or digests and monitor lag. Legal holds cannot override Google contractual expiry by default. Set measurable purge and verification targets in the deployment schedule.

India's DPDP implementation is phased. The 2025 Act commencement notice and Rules publish different commencement groups. Have qualified privacy and healthcare counsel map the client deployment, consent/notice, rights, incident process, retention and any cross-border obligations to applicable dates and obligations before using live data. No legal assessment has been completed. [Act commencement notice](https://www.meity.gov.in/static/uploads/2025/11/c56ceae6c383460ca69577428d36828b.pdf), [DPDP Rules Gazette](https://www.meity.gov.in/static/uploads/2025/11/53450e6e5dc0bfa85ebd78686cadad39.pdf)

## Sprint 3 feedback implementation

Feedback text, optional contact email and internal notes are encrypted with Laravel's per-installation key. Search stores keyed hashes of up to 500 distinct complete words. Duplicate candidates use a separately keyed normalized message fingerprint, scoped to the same branch and the viewer's access. This index exposes equality of indexed terms to the database but does not store the original words. Plan a controlled index rebuild and preserve deduplication history before rotating the active application key. Staff detail projections audit access to customer contact data. Notes and search indexes inherit the feedback record's expiry.

Retention is snapshotted when a submission is accepted. Deployment defaults are in config/feedback.php and QR and widget channel periods can be customised in the app. Approve local retention periods before accepting real customer data. Expired records disappear from staff queries immediately. The daily purge removes expired records and cascading events and search entries when no private object metadata is attached. Attachment content lifecycle and recovery-side deletion enforcement remain planned work. Synthetic Google fixtures are disabled by default, separately flagged, and available only in local or test environments.

## Sprint 4 analysis data

Analysis rows and encrypted review history cascade with feedback expiry. Analysis job payloads contain IDs, and neither the PHP fallback nor the internal service logs feedback text or contacts. The classified source allowlist excludes Google fixtures. Pattern redaction has limited coverage and does not guarantee de-identification. Detected sensitive inputs and risk signals are handled by local deterministic rules. Model operation remains on the isolated network. Live provider approval, token and cost telemetry, and provider-specific privacy checks remain deployment work.

## Sprint 5 casework data

Case records use an optional feedback reference. When feedback expires, its original data is purged under the feedback policy and the operational case link becomes null. Casework titles should describe the operational issue and omit personal details. Investigation, comments, resolution summaries, attachment names and attachment contents are encrypted. The local evidence volume requires its own coordinated backup and retention procedure.

The optional scanner receives bounded file contents over a dedicated internal network. A clean result is required before durable storage. Accepted files download as attachments through five-minute signed paths with live staff scope checks. Case-specific retention, production object storage, backup restoration, and independent verification evidence are later release gates. [ClamD socket and scan framing](https://docs.clamav.net/manual/Usage/ClamdProtocol.html)

Before a purge or after a quarantined restore, run `php artisan feedback:retention-preview` for aggregate counts at the current cutoff. `eligible` counts expired feedback the existing purge can remove. `deferred_evidence` counts expired feedback with private-object metadata. `case_links_detached` is the subset of eligible feedback whose case link would become null. The preview is read-only. Counts can change as writes and expiry continue. Case records and their ticket evidence require a separate retention policy. The current feedback purge does not dispose of them.

## Lifecycle approval gate

For each data class, record provenance, purpose, owner, permitted copies, retention trigger, disposal method and applicable hold precedence. Include case narratives, encrypted evidence, reporting projections, pending deliveries and snapshots. Obtain privacy and operations approval for the schedule, deletion verification lag and erasure marker expiry. Restore in quarantine, replay approved erasures, reconcile object inventory and verify the restored service before opening access. The feedback-only purge is insufficient evidence for coordinated deletion.

## R0.3 retention decision record

Use the following inventory to record approved durations and disposal rules before accepting pilot data. Existing runtime defaults are implementation inputs for review. The approval record should identify the installation, policy version, accountable owners, effective date, verification deadline and evidence location.

| Data class | Store and current behavior | Decision required |
|---|---|---|
| First-party feedback and contact | PostgreSQL feedback, encrypted contact, consent and inline attachment data. Source and channel determine the expiry timestamp at intake. | Approve or change the periods by source. Specify whether contact and consent evidence can expire separately. |
| Feedback derivatives | PostgreSQL search terms, events, analysis and reviewed aspects follow the feedback record. Queue payloads may reference its ID. | Set verification targets for queued work and any site-specific external search or model stores. |
| Cases, tickets and customer resolution | PostgreSQL case narratives, private messages and validation records survive feedback expiry. Ticket evidence lives in the private evidence store. | Approve independent triggers for closed and reopened cases, messages, and evidence. Specify who may place or release a hold. |
| Restricted provider content | Live Google collection remains disabled. | Record the permitted stores and contract-specific expiry and disconnect obligations before activation. |
| Audit and snapshots | Redacted retention run records, encrypted database snapshots and encrypted evidence archives. | Set backup lifecycle, permitted copies, legal-hold precedence, erasure marker lifetime and quarantine release authority. |

A private-object deferral preserves the record and reports it to the operator. This deferral is distinct from a legal hold. General erasure needs a durable decision that can survive a restore, plus approval for the object-deletion retry and verification process.
