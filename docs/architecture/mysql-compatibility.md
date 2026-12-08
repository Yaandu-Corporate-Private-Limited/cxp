# MySQL deployment compatibility

The shared-hosting request adds MySQL-compatible engines as deployment targets. Hostinger Web Hosting uses MariaDB. Configure `DB_CONNECTION=mariadb` there and `DB_CONNECTION=mysql` on MySQL. Existing PostgreSQL installations continue to use the PostgreSQL schema and triggers. MySQL uses InnoDB and database triggers for mandatory ticket closure. Run migrations in a maintenance window with concurrent writes disabled. The database migration account needs trigger creation privileges.

Provision a fresh database, set the connection driver for the target engine, and run `php artisan migrate --force`. Configure database credentials on the host. Run application tests against a disposable instance of the same engine and version before deployment. On a shared host, separately verify the PHP version and extensions, the Laravel `public/` document root, background job scheduling, and the required private storage and backup controls.

## Existing installations

A Laravel migration creates or upgrades the destination schema. It does not copy data from PostgreSQL. Inventory data, private files and encryption keys before planning a transfer. Rehearse the conversion on an isolated snapshot, verify foreign keys, identifiers, encrypted values and row counts, preserve the source for rollback, and schedule a write freeze for the final transfer. Keep production data and keys out of Git and test fixtures.

## Verification

`php artisan test --compact` passed all 74 tests against disposable PostgreSQL 17, MySQL 8.4, and MariaDB 10.11 containers. Each run exercised the case-closure race with two database connections. SQLite passed 73 tests and skipped that engine-specific test. The CI workflow checks both MySQL-family engines on future changes. Host-specific privileges, background execution, and live database transfer are pending.

## Hostinger shared hosting preflight

The locked production dependencies require PHP 8.4.1 or later. Set a supported PHP 8.4 patch release for both web requests and cron, then run `composer check-platform-reqs --no-dev` using that PHP binary.

Use a deployment directory outside the public document root and expose only Laravel's `public/` directory. Build Vite assets from the selected Git revision and keep `.env`, vendor files and private storage outside the web root. Verify HTTPS and readiness before accepting real traffic.

For a deployment without Redis or a persistent worker, configure `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, and `BROADCAST_CONNECTION=null`. Realtime broadcasting is disabled for this deployment. Verify the scheduled commands and a bounded queue worker under the actual hPanel cron limits. A worker using `--stop-when-empty`, `--max-time`, and a timeout below `retry_after` can run periodically. Prevent overlapping workers and test job completion and recovery from a forced termination before enabling traffic. Verify that the actual database user can create and use the case-closure triggers with synthetic records in an isolated database.

## GitHub Actions deployment

The **Deploy Yaandu on Hostinger shared hosting** workflow builds a clean release from `main` and transfers it by SSH to a unique private directory under `~/domains/health.yaandu.com/yaandu-releases`. It checks the Laravel CLI with the host's PHP 8.4 binary. The job uses the repository variable `HOSTINGER_HEALTH_SSH_TARGET` and the secrets `HOSTINGER_HEALTH_SSH_PRIVATE_KEY` and `HOSTINGER_HEALTH_SSH_KNOWN_HOSTS`. The workflow requires a trusted host key and retrieves code using GitHub's read-only checkout token.

The workflow reuses the current private configuration and shared storage, checks the staged release for pending database migrations and publishes its versioned assets before switching the PHP entry point and scheduler. It verifies the public login, assets and readiness endpoint and restores the previous entry point and scheduler on failure.

For releases with pending migrations, the workflow stops before switching the live site. Back up the database, apply the approved migrations from the staged release, then rerun the deployment on **main**. GitHub uses **main** as the default branch. The **master** branch records the initial consolidated release.
