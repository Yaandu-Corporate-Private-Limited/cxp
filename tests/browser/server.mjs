import { spawn, spawnSync } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'

const dir = mkdtempSync(join(tmpdir(), 'yaandu-browser-'))
const database = join(dir, 'browser.sqlite')
const port = process.env.YAANDU_BROWSER_PORT ?? '8091'
writeFileSync(database, '')
const env = {
  ...process.env,
  APP_ENV: 'testing',
  BCRYPT_ROUNDS: '4',
  APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
  APP_URL: 'http://localhost:' + port,
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: database,
  DB_URL: '',
  SESSION_DRIVER: 'database',
  SESSION_SECURE_COOKIE: 'false',
  CACHE_STORE: 'array',
  QUEUE_CONNECTION: 'sync',
  MAIL_MAILER: 'array',
  SANCTUM_STATEFUL_DOMAINS: 'localhost:' + port,
}

for (const args of [
  ['artisan', 'migrate', '--force'],
  ['artisan', 'db:seed', '--class=Tests\\BrowserFixtures\\SyntheticStaffSeeder', '--force'],
]) {
  const result = spawnSync('php', args, { env, stdio: 'inherit' })
  if (result.status !== 0) {
    rmSync(dir, { recursive: true, force: true })
    process.exit(result.status ?? 1)
  }
}

const server = spawn('php', ['-S', '127.0.0.1:' + port, resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], { cwd: 'public', env, stdio: 'inherit' })
for (const signal of ['SIGTERM', 'SIGINT']) process.on(signal, () => server.kill(signal))
server.on('close', (code) => {
  rmSync(dir, { recursive: true, force: true })
  process.exit(code ?? 0)
})
