# PostgreSQL workload rehearsal

This local R10.2 baseline measures database query latency with 100,000 synthetic feedback rows across 20 branches and 80 departments. The script migrates a disposable PostgreSQL cluster accessible only over a private Unix socket. It seeds both English and Tamil rows, varied dates and status values, and an expired cohort. No application or provider data is copied.

Run `bash scripts/rehearse-postgres-workload.sh` from the repository with PHP, the installed application dependencies, Python 3 and PostgreSQL utilities. Set `REHEARSAL_PG_BIN` if the desired PostgreSQL binaries are outside the path reported by `pg_config --bindir`. The script prints the plans and aggregate results, then removes the cluster and transaction logs. SQL fixtures use synthetic stand-ins for encrypted payloads and fingerprints.

## Local results

PostgreSQL 17.11 completed all 5,000 prepared queries with 50 concurrent database clients and zero failures. Latency includes client-side database scheduling. The query mix was approximately 60% department inbox, 20% branch inbox and 20% branch trend.

| Query | Samples | p95 | Representative plan |
|---|---:|---:|---|
| Department inbox filtered to new feedback | 3,036 | 14.02 ms | Backward scan on branch, department, status and ID |
| Branch inbox, recent page | 962 | 29.01 ms | Backward primary-key scan with a branch and expiry filter |
| Branch daily trend, last 30 days | 1,002 | 29.82 ms | Bitmap scans for branch and creation time followed by aggregation |

Branch-wide inbox scans may do more work when matching rows are sparse or when users request deep pages. Repeat with site-level skew and actual search terms before selecting a new index. Trend latency should be monitored alongside intake and queue activity on the same deployment. This rehearsal changes no runtime code or indexes.

## Outstanding pilot measures

The product targets apply to 50 concurrent authenticated application sessions with staff listing and feedback intake through the HTTP edge. This run provides PostgreSQL-only evidence. Authentication, authorization, response decryption, HTTP latency, intake writes, queue delay, workers, live deployment sizing and representative recovery targets still require measurement. R10.2 remains open for that evidence and owner acceptance.
