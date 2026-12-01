#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."

project_suffix=$(openssl rand -hex 6)
work=$(mktemp -d)
export COMPOSE_PROJECT_NAME="yaandu-recovery-$project_suffix"
export COMPOSE_FILE="$PWD/compose.yaml:$work/recovery.yaml"
export COMPOSE_PATH_SEPARATOR=:
export COMPOSE_PROFILES= COMPOSE_DISABLE_ENV_FILE=1
unset COMPOSE_ENV_FILES
export REHEARSAL_ENV_FILE="$work/recovery.env"
export DB_DATABASE=yaandu_recovery DB_USERNAME=yaandu_recovery
DB_PASSWORD=$(openssl rand -hex 24)
export DB_PASSWORD

cat > "$work/recovery.yaml" <<'YAML'
services:
  app:
    image: ${REHEARSAL_APP_IMAGE:-yaandu-cx-app:local}
    env_file: !override ["${REHEARSAL_ENV_FILE}"]
networks:
  default:
    internal: true
YAML

cat > "$work/recovery.env" <<ENV
APP_KEY=base64:$(openssl rand -base64 32)
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_DATABASE=$DB_DATABASE
DB_USERNAME=$DB_USERNAME
DB_PASSWORD=$DB_PASSWORD
QUEUE_CONNECTION=redis
REDIS_HOST=redis
FEEDBACK_AI_ENABLED=false
MAIL_MAILER=array
BROADCAST_CONNECTION=null
ENV

cleanup() {
    docker compose down -v --timeout 2 >&2 || true
    rm -rf -- "$work"
}
trap cleanup EXIT

docker compose up -d --wait --no-build --pull never postgres redis app
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php <<'PHP'
<?php
use App\Modules\Feedback\FeedbackIntake;
use App\Modules\Feedback\FirstPartyFeedbackSource;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require 'vendor/autoload.php';
(require 'bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = DB::table('users')->insertGetId([
    'name' => 'Synthetic recovery operator',
    'email' => 'recovery@example.test',
    'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
]);
$branch = DB::table('branches')->insertGetId(['name' => 'Synthetic recovery branch', 'code' => 'recovery', 'timezone' => 'UTC']);
$department = DB::table('departments')->insertGetId(['branch_id' => $branch, 'code' => 'recovery', 'name' => 'Recovery']);
$feedbackIds = [];
foreach (['Synthetic feedback for expiry', 'காத்திருப்பு பற்றிய செயற்கை கருத்து'] as $index => $message) {
    $receipt = app(FeedbackIntake::class)->store(new FirstPartyFeedbackSource('manual', 'recovery'), [
        'branch_id' => $branch, 'message' => $message, 'language' => $index === 0 ? 'en' : 'ta',
    ], (string) Str::uuid());
    $feedbackIds[] = DB::table('feedback')->where('reference', $receipt['reference'])->sole(['id'])->id;
}
DB::table('feedback')->whereIn('id', $feedbackIds)->update(['expires_at' => now()->subHour()]);
DB::table('feedback_attachments')->insert([
    'feedback_id' => $feedbackIds[0], 'name' => Crypt::encryptString('synthetic.txt'),
    'bytes' => 9, 'contents' => Crypt::encryptString('synthetic'),
]);
DB::table('feedback_evidence')->insert([
    'feedback_id' => $feedbackIds[1], 'private_object_key' => 'deferred-recovery.encrypted', 'created_at' => now(),
]);
if (! Storage::disk('case_evidence')->put('deferred-recovery.encrypted', Crypt::encryptString('synthetic deferred evidence'))) {
    throw new RuntimeException('Could not seed deferred rehearsal evidence.');
}
$case = DB::table('cases')->insertGetId([
    'reference' => (string) Str::ulid(), 'branch_id' => $branch, 'owner_id' => $user, 'feedback_id' => $feedbackIds[0], 'title' => 'Synthetic recovery case',
]);
$ticket = DB::table('tickets')->insertGetId([
    'reference' => (string) Str::ulid(), 'branch_id' => $branch, 'department_id' => $department,
    'case_id' => $case, 'title' => 'Synthetic recovery ticket',
]);
$contents = 'synthetic evidence marker';
$key = (string) Str::ulid();
$path = $key.'.encrypted';
if (! Storage::disk('case_evidence')->put($path, Crypt::encryptString($contents))) {
    exit(1);
}
DB::table('ticket_attachments')->insert([
    'ticket_id' => $ticket, 'uploaded_by' => $user, 'reference' => $key, 'storage_path' => $path,
    'name' => Crypt::encryptString('rehearsal.txt'), 'bytes' => strlen($contents), 'scanned_at' => now(),
]);
PHP

openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=Yaandu disposable recovery rehearsal' \
    -keyout "$work/key.pem" -out "$work/cert.pem" 2>"$work/keygen.log"
bash scripts/backup-snapshot.sh "$work/backup" "$work/cert.pem"
docker compose exec -T app php artisan feedback:purge-expired |
    grep -Fx 'Expired feedback deleted: 1; deferred for private evidence: 1'

bash scripts/unseal-snapshot.sh "$work/backup" "$work/cert.pem" "$work/key.pem" "$work/quarantine"

docker compose exec -T postgres sh -ec '
    createdb -U "$POSTGRES_USER" recovery_destination
    pg_restore --exit-on-error -U "$POSTGRES_USER" -d recovery_destination
' < "$work/quarantine/database.dump"
restored_path=$(docker compose exec -T -e DB_DATABASE=recovery_destination app php artisan tinker --execute='
    $path = DB::table("ticket_attachments")->join("tickets", "tickets.id", "=", "ticket_attachments.ticket_id")
        ->join("cases", "cases.id", "=", "tickets.case_id")->where("cases.title", "Synthetic recovery case")
        ->sole(["storage_path"])->storage_path;
    echo $path;
')
[[ "$restored_path" =~ ^[0-9A-Z]{26}\.encrypted$ ]]
docker compose exec -T -e DB_DATABASE=recovery_destination app php artisan yaandu:health
tar -xOf "$work/quarantine/evidence.tar" "./$restored_path" |
    docker compose exec -T app php -r '
        require "vendor/autoload.php";
        (require "bootstrap/app.php")->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $contents = Illuminate\Support\Facades\Crypt::decryptString(stream_get_contents(STDIN));
        exit($contents === "synthetic evidence marker" ? 0 : 1);
    '
echo 'Database, case link and encrypted evidence restored and verified.'

docker compose exec -T -e DB_DATABASE=recovery_destination app php <<'PHP'
<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
(require 'bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$case = DB::table('cases')->where('title', 'Synthetic recovery case');
$restoredFeedback = $case->value('feedback_id');
$derived = ['feedback_search_terms', 'feedback_events', 'feedback_attachments'];
if ($restoredFeedback === null || ! DB::table('feedback')->where('id', $restoredFeedback)->exists()) {
    throw new RuntimeException('The earlier snapshot did not contain the expired feedback.');
}
foreach ($derived as $table) {
    if (! DB::table($table)->where('feedback_id', $restoredFeedback)->exists()) {
        throw new RuntimeException('The earlier snapshot was missing a derived feedback record.');
    }
}
if (Artisan::call('feedback:purge-expired') !== 0
    || trim(Artisan::output()) !== 'Expired feedback deleted: 1; deferred for private evidence: 1'
    || DB::table('feedback')->where('id', $restoredFeedback)->exists()
    || ! (clone $case)->whereNull('feedback_id')->exists()
    || ! DB::table('feedback_evidence')->join('feedback', 'feedback.id', '=', 'feedback_evidence.feedback_id')
        ->where('private_object_key', 'deferred-recovery.encrypted')->exists()) {
    throw new RuntimeException('The quarantine purge did not respect the expected retention boundaries.');
}
foreach ($derived as $table) {
    if (DB::table($table)->where('feedback_id', $restoredFeedback)->exists()) {
        throw new RuntimeException('A derived record remained after the quarantine purge.');
    }
}
if (Artisan::call('feedback:purge-expired') !== 0
    || trim(Artisan::output()) !== 'Expired feedback deleted: 0; deferred for private evidence: 1') {
    throw new RuntimeException('The quarantine purge was not repeatable.');
}
PHP
tar -xOf "$work/quarantine/evidence.tar" ./deferred-recovery.encrypted |
    docker compose exec -T app cmp - /app/storage/app/private/evidence/deferred-recovery.encrypted
echo 'Quarantine expiry replay removed eligible feedback and derived data and preserved deferred evidence.'
