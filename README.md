# Yaandu Customer Experience and Operational Excellence

Standalone installation foundation built with Laravel 13, Vue 3, PostgreSQL and Redis.

## Local development

Copy .env.example to .env for a fresh checkout, set a unique DB_PASSWORD, and generate an application key. If PHP and Composer are available locally, run composer install and php artisan key:generate. With Docker only, build the app image and run docker compose run --rm --no-deps app php artisan key:generate --show, then put the generated value in APP_KEY. Keep .env private.

```sh
docker compose build app edge ai
docker compose run --rm app php artisan migrate --force
docker compose run --rm app php artisan yaandu:bootstrap-admin
docker compose up -d --no-build
curl --fail http://localhost:8080/health/ready
```

Open http://localhost:8080/login using the administrator created by the interactive command. Enrol an authenticator under My account, save recovery codes offline, then sign out and sign in with the second factor. Organisation settings require an MFA-verified administrator session. Password reset messages are delivered to the loopback Mailpit inbox at http://localhost:8025.

Development images bind application ingress and the mail preview to loopback. Keep this Compose file for local development. Production transport, secret mounts, release pinning and recovery remain part of release hardening.

## Tests

```sh
composer install
npm ci
php artisan test
vendor/bin/pint --test
npm run typecheck
npm test
npm run build
npx playwright install chromium
npm run test:e2e
```

The browser suite creates and removes a temporary SQLite database populated with synthetic accounts. CI also exercises the Laravel suite with PostgreSQL. See the [sprint report](docs/progress/sprint-01.md) and [API contract](contracts/openapi/foundation.yaml).

### Optional scanned ticket evidence

Ticket evidence accepts PDF, PNG, JPEG and plain text files up to 768 KiB. To enable uploads, provision the scanner service and keep its signatures current. The development profile uses the versioned ClamAV image with preloaded signatures over a private Compose network. ClamAV's official image needs amd64 emulation on arm64 Docker Desktop for the configured tag. Set CASEWORK_SCANNER_PLATFORM to match another approved image build if needed.

```sh
docker compose --profile evidence pull clamav
docker compose --profile evidence up -d clamav
```

Once the scanner is ready, set CASEWORK_EVIDENCE_SCANNER=true in the installation environment and recreate the application and edge containers. The local case-evidence volume holds encrypted files. Protect and back up the volume together with PostgreSQL and the application's encryption key.
