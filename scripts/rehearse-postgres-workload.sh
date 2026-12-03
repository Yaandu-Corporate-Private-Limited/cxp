#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."

pg_bin=${REHEARSAL_PG_BIN:-$(pg_config --bindir)}
work=$(mktemp -d /tmp/yaandu-workload.XXXXXX)
started=false
cleanup() {
    if "$started"; then
        "$pg_bin/pg_ctl" -D "$work/db" -m fast -w stop >/dev/null
    fi
    rm -rf -- "$work"
}
trap cleanup EXIT

export PGHOST="$work" PGPORT=5432 PGUSER=workload_rehearsal PGDATABASE=yaandu_workload
export APP_ENV=testing DB_CONNECTION=pgsql DB_HOST="$PGHOST" DB_PORT="$PGPORT"
export DB_DATABASE="$PGDATABASE" DB_USERNAME="$PGUSER" DB_PASSWORD= DB_URL=
"$pg_bin/initdb" -D "$work/db" -U "$PGUSER" --auth-local=trust --auth-host=reject >"$work/init.log"
"$pg_bin/pg_ctl" -D "$work/db" -w -l "$work/server.log" \
    -o "-c listen_addresses='' -c unix_socket_directories=$work -p $PGPORT" start
started=true
"$pg_bin/createdb" "$PGDATABASE"
php artisan migrate --force --no-interaction >"$work/migrate.log"

"$pg_bin/psql" -X -v ON_ERROR_STOP=1 <<'SQL'
INSERT INTO branches (name, code, timezone)
SELECT 'Synthetic site ' || number, 'site-' || number, 'UTC'
FROM generate_series(1, 20) AS number;
INSERT INTO departments (branch_id, code, name)
SELECT branches.id, 'service-' || number, 'Synthetic service ' || number
FROM branches CROSS JOIN generate_series(1, 4) AS number
ORDER BY branches.id, number;
WITH fixture AS (
    SELECT number, (1 + (((number - 1) * 17 + ((number - 1) / 80) * 13) % 80)) AS department_id
    FROM generate_series(1, 100000) AS number
)
INSERT INTO feedback (
    reference, branch_id, department_id, source, status, sentiment, language,
    message, duplicate_fingerprint, idempotency_scope, idempotency_hash,
    request_hash, expires_at, created_at, updated_at
)
SELECT lpad(fixture.number::text, 26, '0'), departments.branch_id, departments.id, 'manual',
       CASE WHEN fixture.number % 6 = 0 THEN 'new' ELSE 'reviewed' END,
       CASE WHEN fixture.number % 3 = 0 THEN 'negative' ELSE 'positive' END,
       CASE WHEN fixture.number % 5 = 0 THEN 'ta' ELSE 'en' END,
       repeat('synthetic01234567', 12), md5(fixture.number::text), 'synthetic-workload',
       md5(fixture.number::text), md5(fixture.number::text),
       now() + CASE WHEN fixture.number % 11 = 0 THEN '-1 day' ELSE '90 days' END::interval,
       now() - make_interval(days => fixture.number % 90), now()
FROM fixture JOIN departments ON departments.id = fixture.department_id;
ANALYZE feedback;
SELECT count(*) AS seeded_feedback, count(DISTINCT branch_id) AS represented_branches,
       count(DISTINCT department_id) AS represented_departments
FROM feedback;
DO $$
BEGIN
    IF (SELECT count(DISTINCT branch_id) FROM feedback) <> 20
        OR (SELECT count(DISTINCT department_id) FROM feedback) <> 80 THEN
        RAISE EXCEPTION 'The fixture does not cover all branch and department scopes';
    END IF;
END
$$;
SQL

cat > "$work/inbox.sql" <<'SQL'
\set branch random(1, 20)
\set department (4 * (:branch - 1) + random(1, 4))
SELECT feedback.* FROM feedback
WHERE branch_id = :branch AND department_id = :department AND status = 'new'
  AND source <> 'google_fixture' AND expires_at > now()
ORDER BY id DESC LIMIT 31;
SQL
cat > "$work/branch-inbox.sql" <<'SQL'
\set branch random(1, 20)
SELECT feedback.* FROM feedback
WHERE branch_id = :branch AND source <> 'google_fixture' AND expires_at > now()
ORDER BY id DESC LIMIT 31;
SQL
cat > "$work/report.sql" <<'SQL'
\set branch random(1, 20)
SELECT date_trunc('day', created_at AT TIME ZONE 'UTC'), count(*)
FROM feedback WHERE branch_id = :branch AND expires_at > now()
  AND source <> 'google_fixture' AND created_at >= now() - INTERVAL '30 days'
GROUP BY 1;
SQL
for query in inbox branch-inbox report; do
    echo "Plan for $query"
    {
        echo '\set branch 1'
        echo '\set department 1'
        echo 'EXPLAIN (ANALYZE, BUFFERS)'
        sed '/^\\set/d' "$work/$query.sql"
    } | "$pg_bin/psql" -X -v ON_ERROR_STOP=1
done

"$pg_bin/pgbench" -n -M prepared -c 50 -j 5 -t 100 -r -l --log-prefix="$work/latency" \
    -f "$work/inbox.sql@3" -f "$work/branch-inbox.sql@1" -f "$work/report.sql@1"
python3 - "$work" <<'PY'
import json
import math
import sys
from pathlib import Path

samples = {"department_inbox": [], "branch_inbox": [], "branch_trend": []}
labels = list(samples)
for path in Path(sys.argv[1]).glob("latency.*"):
    for line in path.read_text().splitlines():
        fields = line.split()
        samples[labels[int(fields[3])]].append(int(fields[2]) / 1000)

if sum(map(len, samples.values())) != 5000 or not all(samples.values()):
    raise SystemExit("Incomplete PostgreSQL workload results.")
for route, values in samples.items():
    values.sort()
    print(json.dumps({
        "query": route,
        "database_clients": 50,
        "observations": len(values),
        "p95_ms": round(values[math.ceil(len(values) * .95) - 1], 2),
    }))
PY

if [[ "${REHEARSAL_HTTP:-0}" == 1 ]]; then
    export APP_KEY="base64:$(openssl rand -base64 32)" APP_CONFIG_CACHE="$work/cache.php" APP_DEBUG=false
    export SESSION_DRIVER=database SESSION_ENCRYPT=false SESSION_SECURE_COOKIE=false BCRYPT_ROUNDS=4
    export CACHE_STORE=database QUEUE_CONNECTION=database MAIL_MAILER=array BROADCAST_CONNECTION=null
    export FEEDBACK_AI_ENABLED=true FEEDBACK_AI_USE_SERVICE=false
    php scripts/seed-http-workload.php > "$work/sessions.json"
    python3 scripts/http-workload.py "$work"
    queue_metrics() {
        "$pg_bin/psql" -XAt -v ON_ERROR_STOP=1 -c "
            SELECT json_build_object(
                'analysis_ready', count(*) FILTER (WHERE state = 'ready'),
                'analysis_pending', count(*) FILTER (WHERE state IN ('pending', 'processing')),
                'analysis_failed', count(*) FILTER (WHERE state = 'failed'),
                'completion_p95_ms', round((percentile_cont(0.95) WITHIN GROUP (
                    ORDER BY extract(epoch FROM updated_at - created_at) * 1000
                ) FILTER (WHERE state = 'ready'))::numeric, 2)
            ) FROM feedback_analyses;
        "
    }
    echo 'Queue state at end of HTTP load'
    queue_metrics
    for batch in 1 2 3 4 5; do
        php artisan feedback:queue-analysis > "$work/queue-dispatch.log"
        php artisan queue:work database --stop-when-empty --sleep=0 --tries=1 > "$work/queue-drain.log"
    done
    echo 'Queue state after final drain'
    queue_metrics
    completed=$("$pg_bin/psql" -XAt -v ON_ERROR_STOP=1 -c "SELECT count(*) FROM feedback_analyses WHERE state = 'ready'")
    [[ "$completed" == 250 ]]
    echo 'All 250 intake analyses completed after the queue drain.'
fi
