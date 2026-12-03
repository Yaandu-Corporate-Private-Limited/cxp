#!/usr/bin/env bash
set -euo pipefail
umask 077

usage() {
    echo 'Usage: release-bundle.sh create ARCHIVE PRIVATE_KEY IMAGE [IMAGE...]' >&2
    echo '       release-bundle.sh verify ARCHIVE TRUSTED_PUBLIC_KEY' >&2
    exit 2
}

[[ $# -ge 3 ]] || usage
operation=$1 archive=$2 key=$3
shift 3
[[ -f "$key" ]] || { echo 'Signing or verification key is unavailable.' >&2; exit 1; }

case "$operation" in
    create)
        [[ $# -gt 0 ]] || usage
        [[ ! -e "$archive" && ! -e "$archive.sig" ]] || { echo 'Choose a new archive path.' >&2; exit 1; }
        work=$(mktemp -d "$(dirname "$archive")/.yaandu-release.XXXXXX")
        trap 'rm -rf -- "$work"' EXIT
        docker image save "$@" | gzip -n > "$work/images.tar.gz"
        openssl dgst -sha256 -sign "$key" -out "$work/images.sig" "$work/images.tar.gz"
        mv -- "$work/images.tar.gz" "$archive"
        mv -- "$work/images.sig" "$archive.sig"
        ;;
    verify)
        [[ $# -eq 0 ]] || usage
        openssl dgst -sha256 -verify "$key" -signature "$archive.sig" "$archive"
        ;;
    *) usage ;;
esac
