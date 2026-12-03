#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."

suffix=$(openssl rand -hex 6)
work=$(mktemp -d)
export COMPOSE_FILE="$PWD/compose.yaml:$work/isolation.yaml"
export COMPOSE_PATH_SEPARATOR=:
export COMPOSE_PROFILES= COMPOSE_DISABLE_ENV_FILE=1
export DB_DATABASE=yaandu_isolation DB_USERNAME=yaandu_isolation
unset COMPOSE_ENV_FILES

in_project() (
    local instance=$1
    shift
    export COMPOSE_PROJECT_NAME="yaandu-isolation-$suffix-$instance"
    export REHEARSAL_ENV_FILE="$work/$instance.env"
    export DB_PASSWORD
    DB_PASSWORD=$(sed -n 's/^DB_PASSWORD=//p' "$REHEARSAL_ENV_FILE")
    "$@"
)

cleanup() {
    local result=$?
    for instance in a b; do
        if [[ -f "$work/$instance.env" ]]; then
            in_project "$instance" docker compose down -v --timeout 2 >&2 || result=1
        fi
    done
    rm -rf -- "$work"
    exit "$result"
}
trap cleanup EXIT

cat > "$work/isolation.yaml" <<'YAML'
services:
  app:
    image: ${REHEARSAL_APP_IMAGE:-yaandu-cx-app:local}
    env_file: !override ["${REHEARSAL_ENV_FILE}"]
networks:
  default:
    internal: true
YAML

for instance in a b; do
    cat > "$work/$instance.env" <<ENV
APP_ENV=local
APP_KEY=base64:$(openssl rand -base64 32)
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_DATABASE=$DB_DATABASE
DB_USERNAME=$DB_USERNAME
DB_PASSWORD=$(openssl rand -hex 24)
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_HOST=redis
MAIL_MAILER=array
BROADCAST_CONNECTION=null
ENV
    openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj "/CN=Yaandu isolation rehearsal $instance" \
        -keyout "$work/$instance.key" -out "$work/$instance.crt" 2>"$work/$instance.keygen.log"
    in_project "$instance" docker compose up -d --wait --no-build --pull never postgres redis app
    in_project "$instance" docker compose exec -T app php artisan migrate --force --no-interaction
done

for operation in write verify; do
    for instance in a b; do
        in_project "$instance" docker compose exec -T --user www-data \
            -e "ISOLATION_OPERATION=$operation" -e "ISOLATION_MARKER=synthetic-$instance" app php <<'PHP'
<?php

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

require 'vendor/autoload.php';
(require 'bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$marker = getenv('ISOLATION_MARKER');
$organisation = DB::table('organisation_settings')->where('id', 1);
$evidence = Storage::disk('case_evidence');
if (getenv('ISOLATION_OPERATION') === 'write') {
    $organisation->update(['name' => $marker]);
    Redis::connection()->set('rehearsal:isolation', $marker);
    if (! $evidence->put('isolation.evidence', Crypt::encryptString($marker))) {
        throw new RuntimeException('Could not write rehearsal evidence.');
    }
} elseif ($organisation->value('name') !== $marker
    || Redis::connection()->get('rehearsal:isolation') !== $marker
    || Crypt::decryptString($evidence->get('isolation.evidence')) !== $marker) {
    throw new RuntimeException('An installation resource did not retain its own marker.');
}
PHP
    done
done
echo 'Independent PostgreSQL records, Redis keys and private evidence verified.'

for instance in a b; do
    in_project "$instance" bash scripts/backup-snapshot.sh "$work/backup-$instance" "$work/$instance.crt"
    bash scripts/unseal-snapshot.sh "$work/backup-$instance" "$work/$instance.crt" "$work/$instance.key" "$work/restore-$instance"
done

for instance in a b; do
    other=b
    if [[ "$instance" == b ]]; then other=a; fi
    if bash scripts/unseal-snapshot.sh "$work/backup-$instance" "$work/$other.crt" "$work/$other.key" \
        "$work/denied-$instance" >"$work/denied-$instance.log" 2>&1; then
        echo 'Another installation recovery key unsealed the backup.' >&2
        exit 1
    fi
    test ! -e "$work/denied-$instance/completed-at"

    in_project "$instance" docker compose exec -T postgres createdb -U "$DB_USERNAME" isolation_restore
    in_project "$instance" docker compose exec -T postgres pg_restore --exit-on-error -U "$DB_USERNAME" -d isolation_restore \
        < "$work/restore-$instance/database.dump"
    restored_name=$(in_project "$instance" docker compose exec -T postgres psql -XAt -U "$DB_USERNAME" -d isolation_restore \
        -c 'SELECT name FROM organisation_settings WHERE id = 1')
    [[ "$restored_name" == "synthetic-$instance" ]]

    tar -xOf "$work/restore-$instance/evidence.tar" ./isolation.evidence > "$work/$instance.evidence"
    in_project "$instance" docker compose exec -T app cat /app/storage/app/private/evidence/isolation.evidence \
        | cmp - "$work/$instance.evidence"
done
if cmp -s "$work/a.evidence" "$work/b.evidence"; then
    echo 'Installations held identical evidence archives.' >&2
    exit 1
fi
echo 'Independent encrypted backup destinations, recovery keys, database restores and evidence archives verified.'
