#!/usr/bin/env bash

set -Eeuo pipefail
umask 077
new=$1
[[ "$new" =~ ^yaandu-releases/\.([a-f0-9]{40})\.[a-zA-Z0-9]+$ ]]
sha=${BASH_REMATCH[1]}
cd "$HOME/domains/health.yaandu.com"
old=$(sed -nE "s@.*['/](yaandu-releases/\.[0-9a-f]{40}\.[a-zA-Z0-9]+)/public/index\.php.*@\1@p" public_html/index.php)
[[ -n "$old" && "$old" != "$new" && -f "$old/.env" && -L "$old/storage" ]]
grep -Fq "$old" yaandu-cron.sh
[[ -f "$new/public/build/manifest.json" && -f "$new/vendor/autoload.php" ]]
php=/opt/alt/php84/usr/bin/php
storage=$(readlink -f "$old/storage")
[[ -d "$storage/framework" && -d "$storage/app" ]]
install -m 600 "$old/.env" "$new/.env"
if [[ ! -L "$new/storage" ]]; then
  mv "$new/storage" "$new/storage.release-skeleton"
  ln -s "$storage" "$new/storage"
fi
[[ $(readlink -f "$new/storage") = "$storage" ]]
migration=$("$php" "$new/artisan" migrate:status --no-ansi)
if grep -q 'Pending' <<< "$migration"; then
  printf 'Pending database migrations detected. Cutover stopped.\n' >&2
  exit 1
fi
backup=$(mktemp -d "$PWD/yaandu-releases/cutover-$sha.XXXXXX")
cp -p public_html/index.php "$backup/index.php"
cp -p yaandu-cron.sh "$backup/cron.sh"
index_tmp=$(mktemp "$PWD/public_html/.yaandu-index.XXXXXX")
cron_tmp=$(mktemp "$PWD/.yaandu-cron.XXXXXX")
rollback() {
  install -m 644 "$backup/index.php" "$index_tmp"
  mv -f "$index_tmp" public_html/index.php
  install -m 600 "$backup/cron.sh" "$cron_tmp"
  mv -f "$cron_tmp" yaandu-cron.sh
}
sed "s@$old@$new@g" "$backup/index.php" > "$index_tmp"
sed "s@$old@$new@g" "$backup/cron.sh" > "$cron_tmp"
chmod 644 "$index_tmp"
chmod 600 "$cron_tmp"
"$php" -l "$index_tmp"
bash -n "$cron_tmp"
for asset in "$new"/public/build/assets/*; do
  dest="public_html/build/assets/${asset##*/}"
  if [[ ! -e "$dest" ]]; then
    install -m 644 "$asset" "$dest"
  else
    cmp -s "$asset" "$dest"
    chmod 644 "$dest"
  fi
done
trap rollback ERR
mv -f "$cron_tmp" yaandu-cron.sh
mv -f "$index_tmp" public_html/index.php
for attempt in 1 2 3 4 5; do
  html=$(curl --max-time 10 -fsS "https://health.yaandu.com/login?release=$sha" || true)
  expected=$(grep -oE 'assets/main-[A-Za-z0-9_-]+\.js' "$new/public/build/manifest.json" | head -1)
  if [[ -n "$expected" && "$html" == *"$expected"* ]] &&
     curl --max-time 10 -fsS https://health.yaandu.com/health/ready | grep -Eq '"status"[[:space:]]*:[[:space:]]*"ok"' &&
     curl --max-time 10 -fsS -o /dev/null "https://health.yaandu.com/build/$expected"; then
    trap - ERR
    printf 'Live release: %s\nRollback files: %s\nAsset: %s\n' "$new" "$backup" "$expected"
    exit 0
  fi
  sleep 3
done
rollback
printf 'Public verification failed. Previous entry point and scheduler restored.\n' >&2
exit 1
