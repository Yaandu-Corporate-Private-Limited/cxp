# Remediation R1

Branch `codex/remediation-r1`, cut from main `26e121215d45070a32630fad8457839d2d8e437d`. The existing checkout and its uncommitted work were preserved in place. The database matrix used new loopback-only Docker containers with PostgreSQL 17, MySQL 8.4 and MariaDB 10.11. The SQLite and browser databases were disposable. No production action was taken.

## Final state for sign-off

| Item | Evidence or approval still needed |
|---|---|
| Hosted CI at `93f4be2` | All five jobs passed. Job logs reported Foundation 204 s, Intelligence 8 s, Compose 112 s, MySQL 8.4 38 s, MariaDB 10.11 29 s. [Push run](https://github.com/Yaandu-Corporate-Private-Limited/cxp/actions/runs/48518187079) · [PR run](https://github.com/Yaandu-Corporate-Private-Limited/cxp/actions/runs/48518197483) |
| A01 · Evidence ready · Product sponsor | Closure and dependency invariants exercised on PostgreSQL, MySQL 8.4 and MariaDB 10.11. Server-database CI has a zero-skip gate. |
| A02 · Security lead review | Accept or require remediation for branch-scoped cases, 62 routes without an authenticated matrix row (some have dedicated coverage), the active WebSocket revocation window pending an absolute age control, and the customer sign-in response floor without network-level timing equivalence. Route-registry CODEOWNERS has one account. [Authorization model](../security/authorization-model.md) · [Route exception register](../security/route-exceptions.md) |
| A03 · Open · Privacy counsel and sponsor | Approve the data lifecycle contract. |
| A04–A09 · Open | See the [architecture review](sprint-00-architecture-review.md) for finding-level evidence and outstanding work. |
| Database performance | Suite timing is explained sufficiently for this review. Follow up on Casework required-ticket closure and dependency resolution (14.61 s MySQL, 6.20 s MariaDB, under 1 s PostgreSQL in the recorded comparison). |
| Sprint 0 gate | HOLD. The sign-off states above do not close findings. |

The dated evidence below retains intermediate runs and limitations for traceability.

### CI and positive-control isolation

```text
gh run view 48518187079 --json jobs --jq '.jobs[]|[.name,.conclusion,.databaseId]|@tsv'
mysql (mariadb:10.11, mariadb)   success   149053668672
foundation                     success   149053668931
mysql (mysql:8.4, mysql)         success   149053669199
compose                        success   149053669293
intelligence                   success   149053669478
gh run view 48518187079 --log | rg 'duration [0-9]+s' | tail -8
```

The duration values in the table are from the five emitted log lines. Hosted server-database CI provides R1.3 verification independent of the blocked local rerun.

The comment controller calls CaseActivity::record, which directly inserts a database row and does not send a notification or dispatch a job or event. The upload control deliberately omits its file, so it confirms file validation after authorization and exits before scanning, storage writes, or activity recording. Ticket download reads a file pre-seeded on a fake disk and streams it. Its feedback counterpart reads the encrypted database fixture and records a database audit row. Database writes during the control revert before the denial requests. These conclusions are from source inspection and the matrix checks.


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

## R1.1 verification

### Local checks


```text
COMMAND php artisan test --compact
{"tool":"phpunit","result":"passed","tests":288,"passed":215,"assertions":4089,"duration_ms":7984,"skipped":73}
EXIT 0 DURATION 9s


COMMAND vendor/bin/pint --test
{"tool":"pint","result":"passed"}EXIT 0 DURATION 2s


COMMAND env DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=55542 DB_DATABASE=r11test DB_USERNAME=root DB_PASSWORD=ci-test-only php artisan test --compact --filter=CaseClosureConcurrencyTest
{"tool":"phpunit","result":"passed","tests":2,"passed":2,"assertions":21,"duration_ms":19744}
EXIT 0 DURATION 21s


COMMAND env DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_PORT=55543 DB_DATABASE=r11test DB_USERNAME=root DB_PASSWORD=ci-test-only php artisan test --compact --filter=CaseClosureConcurrencyTest
{"tool":"phpunit","result":"passed","tests":2,"passed":2,"assertions":21,"duration_ms":12060}
EXIT 0 DURATION 13s
```

PostgreSQL concurrency also passed. SQLite skips both concurrency cases because they require independent competing database transactions.


```text
docker run --rm --network container:yaandu-r11-pg --workdir /remediation -v "$PWD:/remediation" -e DB_CONNECTION=pgsql -e DB_HOST=127.0.0.1 -e DB_PORT=5432 -e DB_DATABASE=r11test -e DB_USERNAME=r11test -e DB_PASSWORD=ci-test-only --entrypoint php yaandu-cx-app:local artisan test --compact --filter=CaseClosureConcurrencyTest
Tests: 2 passed (21 assertions)
Duration: 28.76s
```

Targeted grant checks on the host test runner used the MySQL 8.4 port 55542 and MariaDB 10.11 port 55543. The first attempts inside the application container hit `could not find driver`. Both checks were re-run successfully with the host PHP PDO driver.


```text
env DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=55542 DB_DATABASE=r11test DB_USERNAME=root DB_PASSWORD=ci-test-only php artisan test --compact --filter=GrantScopeInvariantTest
{"tool":"phpunit","result":"passed","tests":2,"passed":2,"assertions":5,"duration_ms":9065}
env DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_PORT=55543 DB_DATABASE=r11test DB_USERNAME=root DB_PASSWORD=ci-test-only php artisan test --compact --filter=GrantScopeInvariantTest
{"tool":"phpunit","result":"passed","tests":2,"passed":2,"assertions":5,"duration_ms":5728}
```

### Baseline and guard mutation

The two new grant checks failed on `26e1212`. The exercised route denials already held on that commit. The two PostgreSQL concurrency cases also reached 21 assertions on the baseline without assertion failures, with two runner warnings. These tests guard existing behavior.


```text
COMMAND php artisan test --compact --filter=GrantScopeInvariantTest\|ScopedRouteDenyMatrixTest
{"tool":"phpunit","result":"failed","tests":188,"passed":115,"assertions":1539,"duration_ms":2256,"failed":2,"failures":[{"test":"Tests\\Feature\\GrantScopeInvariantTest::test_a02_permission_is_a_required_scope_argument","file":"tests/Feature/GrantScopeInvariantTest.php","line":20,"message":"Failed asserting that true is false."},{"test":"Tests\\Feature\\GrantScopeInvariantTest::test_a02_database_rejects_department_grants_without_a_branch_on_insert_and_update","file":"tests/Feature/GrantScopeInvariantTest.php","line":35,"message":"A department grant without a branch was accepted."}],"skipped":71}
EXIT 1
```

```text
php artisan test --compact --filter=RouteAuthorizationInventoryTest
Missing Sanctum middleware: GET|HEAD api/v1/tickets/{reference}
EXIT 1
```

The mutation added `withoutMiddleware('auth:sanctum')` to the ticket detail route and was restored. See the [route exceptions and deny-matrix exclusions](../security/route-exceptions.md) for the 71 authenticated exclusions. All 93 scoped entries have guest checks.

### Migration and runtime

The upgrade rehearsal applied `26e1212` migrations to a disposable PostgreSQL database, checked for invalid grant rows (zero), then applied the new migration. The trigger function source diff changes two declarations from `CREATE` to `CREATE OR REPLACE`. The PostgreSQL function catalog definitions matched across the tested upgrade.


```text
docker run --rm --network container:yaandu-r11-pg --workdir /remediation -v /tmp/yaandu-r1-clean.O6EJmk:/remediation -e 'DB_CONNECTION=pgsql' -e 'DB_HOST=127.0.0.1' -e 'DB_DATABASE=r11upgrade' -e 'DB_USERNAME=r11test' -e 'DB_PASSWORD=ci-test-only' --entrypoint php yaandu-cx-app:local artisan migrate --force
docker run --rm --network container:yaandu-r11-pg --workdir /remediation -v /Users/santo/.codex/worktrees/remediation-r1/Health:/remediation -e 'DB_CONNECTION=pgsql' -e 'DB_HOST=127.0.0.1' -e 'DB_DATABASE=r11upgrade' -e 'DB_USERNAME=r11test' -e 'DB_PASSWORD=ci-test-only' --entrypoint php yaandu-cx-app:local artisan migrate --force
Function catalog definitions identical across upgrade. EXIT 0
```

The earlier 293.561-second MySQL test verified case locking across four contended operations. MySQL's one-second session lock waits and PostgreSQL's 250 ms waits account for part of the runtime. The elapsed time includes fixture and database overhead, and no query timings were recorded. The earlier full suites took 129.833 to 383.710 seconds on MySQL and 90.436 to 251.066 seconds on MariaDB across different revisions. That comparison includes the added contended test and does not isolate an engine-wide slowdown. The current targeted concurrency timings above cover both tests.


```text
env DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=55431 DB_DATABASE=yaandu_test DB_USERNAME=yaandu_test DB_PASSWORD=ci-test-only php artisan test --display-skipped
Symfony\Component\Process\Exception\ProcessSignaledException
The process has been signaled with signal "15".
EXIT 1 DURATION 866s
```

The earlier host run was terminated after 866 seconds. The process exit yielded no assertion result. The Docker PostgreSQL runs provide independent evidence.

### Mobile walkthrough

The four serial stages have individual 120-second timeouts. They took 6.5, 49.6, 43.1 and 47.0 seconds locally. The combined duration exceeds the old shared timeout and earlier retries stopped at different steps.


```text
env YAANDU_BROWSER_PORT=8316 YAANDU_BROWSER_OUTPUT=test-results/r11-mobile 'YAANDU_CHROMIUM_PATH=/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/staff.spec.ts --project mobile
6 passed (2.7m)
```

### Hosted checks

The initial pushed revision `c8ff6ea` passed Foundation, Intelligence, Compose, MySQL and MariaDB. [GitHub Actions run](https://github.com/Yaandu-Corporate-Private-Limited/cxp/actions/runs/48477516852).

### Final PostgreSQL authorization checks

```text
docker exec yaandu-r11-pg createdb -U r11test r11matrix
docker run --rm --network container:yaandu-r11-pg --workdir /remediation -v "$PWD:/remediation" -e DB_CONNECTION=pgsql -e DB_HOST=127.0.0.1 -e DB_DATABASE=r11matrix -e DB_USERNAME=r11test -e DB_PASSWORD=ci-test-only --entrypoint php yaandu-cx-app:local artisan test --compact --filter='GrantScopeInvariantTest|ScopedRouteDenyMatrixTest|RouteAuthorizationInventoryTest'
Tests:    71 skipped, 118 passed (2357 assertions)
Duration: 7.16s
```

## R1.2 evidence

The authenticated matrix exercises 31 of 93 scoped routes and uses a same-branch, different-department executive on applicable fixtures. The 62 explicit [exceptions](../security/route-exceptions.md) are checked against the registry for completeness and disjointness. Some use dedicated feature tests. The server-database CI budget is **N = 0 skipped tests**. SQLite still intentionally skips two concurrency tests.

```text
php artisan test --compact --filter='ScopedRouteDenyMatrixTest|RecognitionTest|ImprovementTest|ScheduledReportsTest|test_a02_case_permissions_cannot_be_granted_at_department_scope'
{"tool":"phpunit","result":"passed","tests":132,"passed":132,"assertions":2538,"duration_ms":2780}

vendor/bin/pint --test
{"tool":"pint","result":"passed"}

php artisan test --compact --fail-on-skipped --filter=CaseClosureConcurrencyTest
{"tool":"phpunit","result":"passed","tests":2,"passed":0,"assertions":0,"duration_ms":262,"skipped":2}
EXIT 1
```

The SQLite gate probe also logged an unwritable PHPUnit cache warning under the read-only sandbox. PHPUnit's text result uses “passed” for the skipped cases, but the skip gate returned a failing exit code. The direct PHPUnit probe with `--profile` reported `Unknown option "--profile"`. The measurements below use per-case JUnit times.

### Database timing profile

Same checkout, 228 tests, 5,000 assertions and zero skips on each engine. MySQL and MariaDB used host PHP on published ports, while PostgreSQL used the application image. The runs overlapped, so the timings locate expensive tests and do not establish isolated engine performance.

```text
env DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=55542 DB_DATABASE=r11test DB_USERNAME=root DB_PASSWORD=ci-test-only vendor/bin/phpunit --fail-on-skipped --log-junit /tmp/yaandu-r12-mysql.xml
{"tool":"phpunit","result":"passed","tests":228,"passed":228,"assertions":5000,"duration_ms":107068}

env DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_PORT=55543 DB_DATABASE=r11test DB_USERNAME=root DB_PASSWORD=ci-test-only vendor/bin/phpunit --fail-on-skipped --log-junit /tmp/yaandu-r12-mariadb.xml
{"tool":"phpunit","result":"passed","tests":228,"passed":228,"assertions":5000,"duration_ms":87053}

docker exec yaandu-r11-pg createdb -U r11test r12profile
docker run --rm --network container:yaandu-r11-pg --workdir /remediation -v "$PWD:/remediation" -v /tmp:/evidence -e DB_CONNECTION=pgsql -e DB_HOST=127.0.0.1 -e DB_DATABASE=r12profile -e DB_USERNAME=r11test -e DB_PASSWORD=ci-test-only --entrypoint php yaandu-cx-app:local vendor/bin/phpunit --fail-on-skipped --log-junit /evidence/yaandu-r12-pgsql.xml
Time: 00:51.325, Memory: 91.00 MB
OK (228 tests, 5000 assertions)
```

| JUnit case | MySQL | MariaDB | PostgreSQL |
|---|---:|---:|---:|
| Mandatory ticket creation and reopening serialization | 25.26 s | 17.59 s | 4.94 s |
| A01 dependency write serialization and closure | 16.36 s | 7.35 s | 2.14 s |
| Casework required ticket and dependency resolution | 14.61 s | 6.20 s | Below 1.04 s |
| Private customer projection | Outside top six | 7.18 s | Below 1.04 s |

The two concurrency cases explain about 35 s of the 56 s MySQL gap and 18 s of the 36 s MariaDB gap in this profile. They use the `DatabaseMigrations` lifecycle with schema rebuild and rollback for each test, and deliberately wait for locks with 1 s InnoDB and 250 ms PostgreSQL limits. Lock timeout settings alone cannot account for the difference. The split between migration DDL, rollback, fixture SQL, and host-to-container latency remains open. The historical 294 s outlier did not recur.

### Review

[Draft pull request #2](https://github.com/Yaandu-Corporate-Private-Limited/cxp/pull/2) targets `main`. The security owner has the proposed absolute WebSocket age control for review. A01–A09 remain open.

## R1.3 positive controls

The matrix has **3 distinct test methods**. Two methods use providers with **124 rows** (93 guest and 31 authenticated), and one method checks the registry and exclusions without a provider. PHPUnit reports **125 executions**.

Each authenticated row sends the same request first as an in-scope branch manager, who has access to the target department. Database writes from the control are rolled back before the denial requests. Signed downloads use a fresh signature bound to each actor. The missing upload file and missing response suggestion fields are intentional validation controls. All other controls require success. No product defect was found.

```text
php artisan test --compact --filter=ScopedRouteDenyMatrixTest
{"tool":"phpunit","result":"passed","tests":125,"passed":125,"assertions":2426,"duration_ms":2015}
```

Each Foundation workflow job reports one elapsed-time line from the first step through its last workload step, with no threshold. The server-database rerun was blocked when automatic approval review could not execute due to its usage limit.
