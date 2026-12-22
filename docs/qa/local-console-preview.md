# Local console preview

Use the isolated checkout containing compose.preview.yaml. The existing local Compose project is yaandu-cx. Its database is PostgreSQL. The hosted MySQL environment is separate.

With the existing stack running, check the app connection before changing the preview. This check returns only a pass or failure.

```sh
docker compose exec -T app php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $db=$app["db"]->connection(); exit($db->getDriverName()==="pgsql" && $db->getConfig("host")==="postgres" && $db->selectOne("select 1 as ok")->ok && $db->getSchemaBuilder()->hasTable("sessions") ? 0 : 1);'
```

The overlay mounts public/build read-only in both the app and web containers. Build before using the overlay. Use it only with compatible local backend images.

```sh
npm run typecheck && npm test && npm run build
docker compose -f compose.yaml -f compose.preview.yaml up -d --no-deps --no-build app edge
curl -fsS -o /dev/null -w '%{http_code}\n' http://localhost:8080/login
```

While the mounts are active, rebuilding updates both containers. Refresh open tabs after the build completes. Recreate with the same two Compose files to retain the overlay. A plain Compose recreation without the overlay returns to the frontend bundled in the images. Keep the checkout available for as long as it is mounted. No database migrations or seeds are needed to preview this frontend.
