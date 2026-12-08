# Threat model

Assets include feedback, contact and health-adjacent data, case notes, evidence, approvals, configuration, private keys and availability. Trust boundaries are public browser to edge, staff and customer sessions, system to providers, AI and object storage, and operators to backups. Review design and evidence with the pilot customer's security owner before introducing live data.

| Threat | Planned control and validation |
|---|---|
| Cross-scope access and enumeration | Scoped query plus Policy, opaque references, case-specific customer grants, generic access failures, access tests for each data surface |
| Credential abuse and OTP flooding | Privileged MFA, short sessions, recovery controls, CSRF, rate limits by account, destination and source, revocation and monitored attempts |
| Malicious uploads | Upload to quarantine with byte and MIME limits. Scan and verify before issue of short-lived signed download after access check. Test quarantine, rejected files and expired URLs. |
| Injection, unsafe rendering and egress | Parameterised queries, allowlisted filters, escaped output, CSP, validated configured provider origins, controlled outbound networking and no arbitrary URL fetching. Test with safe negative inputs. |
| AI prompt instructions and overreach | Schema limits, data-only prompt context, no write authority, model-output validation and human release gates. Verify adversarial synthetic text cannot cause privileged actions. |
| Tampered integration and duplicate actions | Authenticated events, replay limits, idempotency and transactional outbox. Recheck version and permission before sensitive delivery. |
| Accidental patient data disclosure | Separate private and public flows, typed projections, redaction and independent approval. Scan logs, exports and notification bodies using synthetic canaries. |
| Operator misuse, data loss and supply chain | Least privilege, secrets mounts, immutable backups, quarterly restoration proposal, signed releases, pinned dependencies, SBOM and CI audit. |

## Sprint 0 review additions

Treat queued exports and notifications, broadcast subscriptions, signed object access and customer validation as separate authorization surfaces. Define the revocation interval for each. Check scope on execution or delivery and limit signed URL lifetime. Validate expiry and grant binding for every customer decision. Include session-context confusion, stale privileges, cross-installation credentials, race conditions at case closure and restore of erased content in the negative evidence matrix. See [the Sprint 0 access and privacy gates](../product/acceptance-criteria.md#sprint-0-re-review-gates).
