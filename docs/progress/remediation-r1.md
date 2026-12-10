# Remediation R1

Branch `codex/remediation-r1`, cut from main `26e121215d45070a32630fad8457839d2d8e437d`. The existing checkout and its uncommitted work were preserved in place. The database matrix used new loopback-only Docker containers with PostgreSQL 17, MySQL 8.4 and MariaDB 10.11. The SQLite and browser databases were disposable. No production action was taken.

## A02 resource authorization review

The registry in `config/route_authorization.php` keys exact HTTP method sets and URI templates to scope and ability. The feature test rejects unknown, duplicate and stale entries, verifies Sanctum on the staff inventory, and checks the organisation gate for administrator-only routes. Public shells carry no resource data. The explicit exception list also records Fortify's web-session and password-confirmation boundary, customer case-bound cookies, HMAC webhooks, throttles and public probes.

| Route families | Resource authority and findings |
|---|---|
| Case, customer staff activity and response lifecycle | Case branch from the selected record. Changes check case management or the applicable response permission. Case source feedback and departmental work use separate resource scopes. Case activity and recognition summaries previously exposed metadata outside those scopes. Case detail now uses the ticket and recognition queries and omits activity referencing an invisible ticket. |
| Ticket, assignment, SLA, evidence and CAPA | Ticket or plan branch and department from the selected row. Assigned-only ticket grants also require assignment. Transfer validates the destination scope. Evidence links were reusable by another staff user with scope. Both feedback and ticket download signatures now bind to the issuing user and retain live scope checks. |
| Feedback, analysis, translation and channels | Feedback or channel branch and department from the selected row. Staff intake and channel creation validate the submitted branch/department pair. Contact projections, translation and attachments have separate checks. |
| Structure and recognition | Branch-owned department joins and scoped changes. Recognition resolves its own source and checks nomination/verification/approval permissions before changes. |
| Reports, builder, dashboards and schedules | Report data previously allowed an unrelated reporting grant to unlock records visible via another grant. Report queries now intersect the report grant with the row scope, and explicit department exports check the department. Schedule ownership previously survived branch-grant revocation. Schedule reads and changes now check current branch permission. Saved definitions remain personal metadata. Every preview rechecks live scope. |
| Accounts, operations, integrations and policy management | Installation administrator gate applies without any branch-scoped exception. Self-service settings, password and session endpoints operate on the authenticated actor. |
| Notices, broadcasting and Horizon | Notice delivery already rechecked ticket access. The subscription callback previously checked identity and MFA without a live notice capability check. It now checks a current eligible grant. Broadcasting and Horizon explicitly require Sanctum. Horizon also checks the organisation gate. Unused framework private local storage routes were disabled. |
| Customer, public intake and webhooks | Customer cookie binds to one case. Staff authentication does not grant customer access. Customer sign-in and request-code paths enforce a 100 ms minimum. Feedback intake and webhook routes retain their explicit channel, signature, and throttling rules. |

Tests exercise denied data, totals, filenames and error disclosure. Known and missing customer reference failures use the same body and no-store header. Tests verify a response floor and do not claim network-level constant time. Existing sockets receive only a refresh flag, and the scoped API remains authoritative.

Carbon was updated from 3.15.1 to 3.15.2 using the targeted Composer update. Its two updated polyfills are recorded in the lockfile. No classifier changes were made.

PostgreSQL exposed a repeatability defect when a disposable database was reused. Laravel's table rebuild left two standalone PL/pgSQL functions behind and the migration failed with SQLSTATE 42723. Creation now uses `CREATE OR REPLACE FUNCTION` under the existing locks. The trigger bodies and closure semantics remain identical. The host-network PostgreSQL rerun was terminated after prolonged runtime and superseded by the local container-network proof. The first container runs returned only missing-environment-file warnings despite exit zero. The final proofs use an empty, untracked environment file and driver settings isolated to the test commands.

## Commands and recorded results

[Baseline commands and GitHub evidence](baseline-20261210.md). Remediation command summaries follow.

### Targeted dependency update

```text
COMMAND composer update nesbot/carbon --with-dependencies --no-interaction --prefer-dist
Lock file operations: 0 installs, 3 updates, 0 removals
  - Upgrading nesbot/carbon (3.15.1 => 3.15.2)
  - Upgrading symfony/polyfill-mbstring (v1.43.3 => v1.44.1)
  - Upgrading symfony/polyfill-php83 (v1.43.0 => v1.44.1)
  - Upgrading symfony/polyfill-mbstring (v1.43.3 => v1.44.1): Extracting archive
  - Upgrading nesbot/carbon (3.15.1 => 3.15.2): Extracting archive
  - Upgrading symfony/polyfill-php83 (v1.43.0 => v1.44.1): Extracting archive
No security vulnerability advisories found.
EXIT 0
```

### Composer audit after update

```text
COMMAND composer audit
No security vulnerability advisories found.
EXIT 0 DURATION 3s
```

### Pint final

```text
COMMAND vendor/bin/pint --test
{"tool":"pint","result":"passed"}
EXIT 0
```

### Scoped feature checks and inventory

```text
COMMAND php artisan test --filter=RouteAuthorizationInventoryTest\|CaseworkTest\|ReportingTest\|WorkflowTest\|FeedbackIntakeTest\|CustomerPortalTest
{"tool":"phpunit","result":"passed","tests":43,"passed":43,"assertions":1674,"duration_ms":11756}
EXIT 0 DURATION 14s
```

### Schedule regression check

```text
COMMAND php artisan test --filter=ScheduledReportsTest
{"tool":"phpunit","result":"passed","tests":2,"passed":2,"assertions":39,"duration_ms":4048}
EXIT 0 DURATION 14s
```

### SQLite concurrency comparison

```text
COMMAND env DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --filter=CaseClosureConcurrencyTest --display-skipped
{"tool":"phpunit","result":"passed","tests":1,"passed":0,"assertions":0,"duration_ms":1295,"skipped":1}
EXIT 0 DURATION 12s
```

### Superseded host PostgreSQL run stopped for local overhead

```text
COMMAND env DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=55431 DB_DATABASE=yaandu_test DB_USERNAME=yaandu_test DB_PASSWORD=ci-test-only php artisan test --display-skipped
  16  artisan:16
      Illuminate\Foundation\Application::handleCommand(Object(Symfony\Component\Console\Input\ArgvInput))

EXIT 1 DURATION 866s
```

### MySQL suite before final case projection fix

```text
COMMAND env DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=55432 DB_DATABASE=yaandu_test DB_USERNAME=root DB_PASSWORD=ci-test-only php artisan test --display-skipped
{"tool":"phpunit","result":"passed","tests":98,"passed":98,"assertions":2548,"duration_ms":383710}
EXIT 0 DURATION 387s
```

### MariaDB suite before final case projection fix

```text
COMMAND env DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_PORT=55433 DB_DATABASE=yaandu_test DB_USERNAME=root DB_PASSWORD=ci-test-only php artisan test --display-skipped
{"tool":"phpunit","result":"passed","tests":98,"passed":98,"assertions":2548,"duration_ms":251066}
EXIT 0 DURATION 254s
```

### PostgreSQL container proof before environment-file check

```text
COMMAND docker run --rm --network container:yaandu-r1-pg --workdir /remediation -v /Users/santo/.codex/worktrees/remediation-r1/Health:/remediation -e DB_CONNECTION=pgsql -e DB_HOST=127.0.0.1 -e DB_PORT=5432 -e DB_DATABASE=yaandu_r1_focus -e DB_USERNAME=yaandu_test -e DB_PASSWORD=ci-test-only --entrypoint php yaandu-cx-app:local artisan test --filter='a02|CaseClosureConcurrencyTest|RouteAuthorizationInventoryTest|FeedbackIntakeTest' --display-skipped
  Tests:    25 warnings (1197 assertions)
  Duration: 32.84s
EXIT 0 DURATION 41s
```

### PostgreSQL full suite before repeatability fix

```text
COMMAND docker run --rm --network container:yaandu-r1-pg --workdir /remediation -v /Users/santo/.codex/worktrees/remediation-r1/Health:/remediation -e DB_CONNECTION=pgsql -e DB_HOST=127.0.0.1 -e DB_PORT=5432 -e DB_DATABASE=yaandu_r1_full -e DB_USERNAME=yaandu_test -e DB_PASSWORD=ci-test-only --entrypoint php yaandu-cx-app:local artisan test --display-skipped --compact --no-ansi
  Tests:    99 warnings (2558 assertions)
  Duration: 41.29s
EXIT 0 DURATION 50s
```

### Reused PostgreSQL database exposed non-repeatable trigger functions

```text
COMMAND docker run --rm --network container:yaandu-r1-pg --workdir /remediation -v /Users/santo/.codex/worktrees/remediation-r1/Health:/remediation -e DB_CONNECTION=pgsql -e DB_HOST=127.0.0.1 -e DB_PORT=5432 -e DB_DATABASE=yaandu_r1_focus -e DB_USERNAME=yaandu_test -e DB_PASSWORD=ci-test-only --entrypoint php yaandu-cx-app:local artisan test --filter='a02|CaseClosureConcurrencyTest|RouteAuthorizationInventoryTest|FeedbackIntakeTest' --display-skipped --display-warnings
  Tests:    24 failed, 1 passed (816 assertions)
  Duration: 22.50s
EXIT 2 DURATION 25s
```

### Final PostgreSQL full suite on reused database

```text
COMMAND docker run --rm --network container:yaandu-r1-pg --workdir /remediation -v /Users/santo/.codex/worktrees/remediation-r1/Health:/remediation -e DB_CONNECTION=pgsql -e DB_HOST=127.0.0.1 -e DB_PORT=5432 -e DB_DATABASE=yaandu_r1_full -e DB_USERNAME=yaandu_test -e DB_PASSWORD=ci-test-only --entrypoint php yaandu-cx-app:local artisan test --display-skipped --display-warnings
  Tests:    99 passed (2558 assertions)
  Duration: 47.13s
EXIT 0 DURATION 51s
```

### Final PostgreSQL A02 and concurrency proof on reused database

```text
COMMAND docker run --rm --network container:yaandu-r1-pg --workdir /remediation -v /Users/santo/.codex/worktrees/remediation-r1/Health:/remediation -e DB_CONNECTION=pgsql -e DB_HOST=127.0.0.1 -e DB_PORT=5432 -e DB_DATABASE=yaandu_r1_focus -e DB_USERNAME=yaandu_test -e DB_PASSWORD=ci-test-only --entrypoint php yaandu-cx-app:local artisan test --filter=a02\|CaseClosureConcurrencyTest\|RouteAuthorizationInventoryTest\|FeedbackIntakeTest --display-skipped --display-warnings
  Tests:    25 passed (1197 assertions)
  Duration: 15.87s
EXIT 0 DURATION 21s
```

### Case projection regression on SQLite

```text
COMMAND php artisan test --filter=CaseworkTest
{"tool":"phpunit","result":"passed","tests":7,"passed":7,"assertions":103,"duration_ms":6414}
EXIT 0
```

### MySQL final concurrency proof

```text
COMMAND env DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=55432 DB_DATABASE=yaandu_test DB_USERNAME=root DB_PASSWORD=ci-test-only php artisan test --filter=CaseClosureConcurrencyTest --display-skipped
{"tool":"phpunit","result":"passed","tests":1,"passed":1,"assertions":10,"duration_ms":293561}
EXIT 0 DURATION 301s
```

### MariaDB final concurrency proof

```text
COMMAND env DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_PORT=55433 DB_DATABASE=yaandu_test DB_USERNAME=root DB_PASSWORD=ci-test-only php artisan test --filter=CaseClosureConcurrencyTest --display-skipped
{"tool":"phpunit","result":"passed","tests":1,"passed":1,"assertions":10,"duration_ms":61553}
EXIT 0 DURATION 69s
```

## Disposition

- Final reused PostgreSQL full suite passed 99 tests without skips; the separate A02, attachment, route inventory and closure evidence passed 25 without skips.
- MySQL and MariaDB baseline runs had zero skips. Their later full suites preceded the final case projection change. Each engine's separate closure proof passed. SQLite explicitly skipped CaseClosureConcurrencyTest.
- The clean Playwright run and both mobile retries reached the stock 120-second timeout on this host. Two retries failed at different points in the long workflow. This is recorded as a local baseline limitation. The earlier overlapping run was green but is excluded as clean-source evidence. Current main's hosted Foundation workflow was green.
- No classifier rules changed. Baseline evaluation mismatches and the design/approval gaps in current status remain open.
