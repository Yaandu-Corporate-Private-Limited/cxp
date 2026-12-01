# Sprint 0 privacy lifecycle verification

Extended the existing internal Compose recovery rehearsal with a pre-purge snapshot, synthetic English and Tamil feedback, an inline database attachment, and a private evidence deferral. The app purges the original eligible record, restores the earlier backup into quarantine, and reruns expiry there. The test confirms that search terms, events and the inline attachment disappear, the case link detaches, and the separate case and both private evidence paths remain recoverable. A second quarantine purge deletes zero eligible records.

The rehearsal uses the current expiry command and makes no changes to production retention periods or disposal logic. Existing private-object deferral is exercised independently of legal holds. The privacy decision inventory now identifies the sources, stores and rules requiring owner approval.

## Remaining R0.3 evidence

Privacy and operations owners must approve case, contact, evidence and backup retention, legal-hold precedence and erasure marker lifetime. Coordinated object deletion, storage failure and retry, hold-versus-delete contention, and replay of approved early erasure after restoring an older backup require implementation and verification against that approved policy. The Sprint 1 hold stays in place.

## Verification

The rehearsal passed both with the prebuilt local image and with a fresh image built from the current checkout. The fresh run applied migration 000022, restored the earlier snapshot, reproduced the one eligible deletion and one evidence deferral in quarantine, and removed the disposable project and volumes. Shell syntax and Git whitespace checks passed. The existing CI recovery step runs the expanded script.
