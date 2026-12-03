# Sprint 12.3 scheduled reporting and delivery

Staff with branch scheduling permission can request a daily or weekly metric for their own account. A different authorised staff member approves the schedule. The first run occurs at 08:00 UTC on the next day for daily schedules or seven days after approval for weekly schedules. The scheduler uses the latest due slot and counts records in the preceding complete UTC days for that cadence. It uses the shared reporting definitions and excludes the personal response-review queue.

Each run stores one aggregate count for the selected branch. Current owner and approver grants are checked before generation. The owner must have an active account and an enrolled authenticator. A removed grant disables future runs. Only the owner can read their report snapshots, while their branch permission remains valid. Scoped approvers can inspect schedule metadata.

Every successful run queues a generic in-app notice. Email reminders are optional and disabled by default. They use the configured mail transport, honour staff notification preferences and require a verified account address. Approval binds that address, and the dispatcher rechecks it before sending. The reminder contains a sign-in link to the staff workspace. Ambiguous sends stay recorded for operator review. SMS and WhatsApp remain pending provider and channel approval.

The [scheduled reports API contract](../../contracts/openapi/scheduled-reports.yaml) describes the staff endpoints. The local scheduler runs `php artisan reports:scheduled` every minute.

## Verification

- PHPUnit passed 46 tests and 665 assertions on SQLite and PostgreSQL. Coverage includes independent approval, branch isolation, revoked grants, replay-safe snapshots and internal notices, and suppression when the approved email destination changes. Email delivery was exercised through the test mail transport.
- Type checking, Vitest, Vite, Pint and the OpenAPI parse passed. All nine Chromium checks passed across desktop, tablet and mobile. Separate staff sessions requested and approved a daily report.
- The additive migration applied to the existing local Docker database. NGINX served the scheduled reporting workspace, readiness returned OK, and the scheduler listed the new job.
