# PostgreSQL workload rehearsal

This local R10.2 baseline measures database query latency with 100,000 synthetic feedback rows across 20 branches and 80 departments. The script migrates a disposable PostgreSQL cluster accessible only over a private Unix socket. It seeds both English and Tamil rows, varied dates and status values, and an expired cohort. No application or provider data is copied.

Run `bash scripts/rehearse-postgres-workload.sh` from the repository with PHP, the installed application dependencies, Python 3 and PostgreSQL utilities. Set `REHEARSAL_PG_BIN` if the desired PostgreSQL binaries are outside the path reported by `pg_config --bindir`. The script prints the plans and aggregate results, then removes the cluster and transaction logs. SQL fixtures use synthetic stand-ins for encrypted payloads and fingerprints.

## Corrected database baseline

The first run used a department assignment formula that left some scopes empty. The table below supersedes those results. The corrected fixture checks that feedback is present in all 20 branches and 80 departments.

PostgreSQL 17.11 completed all 5,000 prepared queries with 50 concurrent database clients and zero failures. Latency includes client-side database scheduling. The query mix was approximately 60% department inbox, 20% branch inbox and 20% branch trend.

| Query | Samples | p95 | Representative plan |
|---|---:|---:|---|
| Department inbox filtered to new feedback | 2,933 | 29.32 ms | Bitmap scan using the branch, department and status index |
| Branch inbox, recent page | 1,026 | 29.89 ms | Backward primary-key scan with a branch and expiry filter |
| Branch daily trend, last 30 days | 1,041 | 38.80 ms | Bitmap scans for branch and creation time followed by aggregation |

Branch-wide inbox scans may do more work when matching rows are sparse or when users request deep pages. Repeat with site-level skew and actual search terms before selecting a new index. Trend latency should be monitored alongside intake and queue activity on the same deployment. This rehearsal changes no runtime code or indexes.

## Local HTTP and queue rehearsal

Run `REHEARSAL_HTTP=1 bash scripts/rehearse-postgres-workload.sh` to add an HTTP phase. It replaces the synthetic payload stand-ins with encrypted feedback and generates 50 disposable, branch-scoped staff sessions. The loopback PHP server runs eight workers with OPcache. Each session sends 15 inbox reads and five authenticated staff intake writes in a mixed workload. The harness checks for nonempty, correctly scoped inbox results and an intake receipt. The production login and MFA challenge are outside the timing. The harness seeds sessions that pass the normal session, staff, authorization and CSRF middleware.

The analysis dispatcher runs once per second during the rehearsal, using the normal command and batches. A Laravel worker consumes the PostgreSQL queue and classifies with the local rules. These results measure the local rehearsal cadence. Production uses the configured scheduler interval and may use Redis, Horizon and the Python service.

### Measured HTTP results

| Route | Successful requests | p95 | Planning target |
|---|---:|---:|---:|
| Scoped staff inbox | 750 of 750 | 1,243.76 ms | 750 ms |
| Staff feedback intake | 250 of 250 | 1,242.83 ms | 1,000 ms |

Both routes exceeded their planning thresholds in the mixed run with the dispatcher and worker active. At the end of HTTP load, 116 analyses were ready and 134 were pending, with zero failed. The final drain completed all 250. Intake-to-ready p95 was 8.0 seconds, which includes both queue waiting and processing and is measured from database timestamps.

The database-only phase immediately before that HTTP run still completed all 5,000 queries. Its p95 values of 155.21 ms, 140.90 ms and 366.00 ms showed significant variation from the earlier corrected run. These measurements describe the workstation workload and cannot attribute the HTTP threshold miss to a particular subsystem.

## Outstanding pilot measures

R10.2 still requires measuring the production HTTP edge, public intake, the chosen queue and worker topology, and representative recovery on agreed infrastructure. The local staff-intake results do not establish public ingress latency or site capacity.
