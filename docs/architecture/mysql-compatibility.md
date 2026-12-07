# MySQL deployment compatibility

The shared-hosting request adds MySQL-compatible engines as deployment targets. Hostinger Web Hosting uses MariaDB. Configure `DB_CONNECTION=mariadb` there and `DB_CONNECTION=mysql` on MySQL. Existing PostgreSQL installations continue to use the PostgreSQL schema and triggers. MySQL uses InnoDB and database triggers for mandatory ticket closure. Run migrations in a maintenance window with concurrent writes disabled. The database migration account needs trigger creation privileges.

Provision a fresh database, set `DB_CONNECTION=mysql`, and run `php artisan migrate --force`. Configure database credentials on the host. Run application tests against a disposable instance of the same engine and version before deployment. On a shared host, separately verify the PHP version and extensions, the Laravel `public/` document root, background job scheduling, and the required private storage and backup controls.

## Existing installations

A Laravel migration creates or upgrades the destination schema. It does not copy data from PostgreSQL. Inventory data, private files and encryption keys before planning a transfer. Rehearse the conversion on an isolated snapshot, verify foreign keys, identifiers, encrypted values and row counts, preserve the source for rollback, and schedule a write freeze for the final transfer. Keep production data and keys out of Git and test fixtures.

## Verification

`php artisan test --compact` passed all 74 tests against disposable PostgreSQL 17, MySQL 8.4, and MariaDB 10.11 containers. Each run exercised the case-closure race with two database connections. SQLite passed 73 tests and skipped that engine-specific test. The CI workflow checks both MySQL-family engines on future changes. Host-specific privileges, background execution, and live database transfer are pending.
