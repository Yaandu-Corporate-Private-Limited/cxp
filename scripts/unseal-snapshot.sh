#!/usr/bin/env bash
set -euo pipefail
umask 077

if [[ $# -ne 4 || ! -f "$1/completed-at" || ! -f "$2" || ! -f "$3" ]]; then
    echo 'Usage: unseal-snapshot.sh BACKUP_DIRECTORY RECOVERY_CERTIFICATE_PEM RECOVERY_PRIVATE_KEY_PEM NEW_QUARANTINE_DIRECTORY' >&2
    exit 2
fi

source_directory=$1 certificate=$2 key=$3 destination=$4
mkdir -- "$destination"
stage=$(mktemp -d "$destination/.staging.XXXXXX")
trap 'rm -rf -- "$stage"' EXIT
openssl cms -decrypt -binary -inform DER -in "$source_directory/database.cms" -recip "$certificate" -inkey "$key" -out "$stage/database.dump"
openssl cms -decrypt -binary -inform DER -in "$source_directory/evidence.cms" -recip "$certificate" -inkey "$key" -out "$stage/evidence.tar"
mv -- "$stage/database.dump" "$stage/evidence.tar" "$destination/"
cp -- "$source_directory/completed-at" "$destination/completed-at"
