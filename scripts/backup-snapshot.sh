#!/usr/bin/env bash
set -euo pipefail
umask 077

if [[ $# -ne 2 || ! -f "$2" ]]; then
    echo 'Usage: backup-snapshot.sh NEW_BACKUP_DIRECTORY RECOVERY_CERTIFICATE_PEM' >&2
    exit 2
fi

destination=$1 certificate=$2
# Quiesce application writes before capturing the database and evidence volume.
mkdir -- "$destination"
if docker compose exec -T postgres sh -ec 'pg_dump -Fc -U "$POSTGRES_USER" "$POSTGRES_DB"' |
    openssl cms -encrypt -binary -stream -aes-256-gcm -outform DER -out "$destination/database.cms" "$certificate" &&
    docker compose exec -T app tar -C /app/storage/app/private/evidence -cf - . |
    openssl cms -encrypt -binary -stream -aes-256-gcm -outform DER -out "$destination/evidence.cms" "$certificate"; then
    printf '%s\n' "$(date -u +%FT%TZ)" > "$destination/completed-at"
else
    echo 'Backup is incomplete. Capture again to a new directory.' >&2
    exit 1
fi
