// Read-only release check for the local Laravel preview. Run from the repository root.
import assert from 'node:assert/strict'
import { createHash } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { gzipSync } from 'node:zlib'

const root = 'public/build/'
const manifest = JSON.parse(await readFile(root + 'manifest.json', 'utf8'))
const main = manifest['resources/js/main.ts']
const bytes = gzipSync(await readFile(root + main.file)).length
assert(bytes <= 158286, 'Main JavaScript exceeded the 158.286 kB gzip budget')
for (const page of ['SignIn', 'Workspace', 'Invitation', 'CustomerPortal', 'PublicFeedback']) {
  const key = 'resources/js/views/' + page + '.vue'
  assert(main.dynamicImports.includes(key) && manifest[key]?.isDynamicEntry, page + ' must remain lazy')
}

async function local(path) {
  const response = await fetch('http://127.0.0.1:8080' + path, {
    redirect: 'error',
    signal: AbortSignal.timeout(10000),
  })
  assert.equal(response.status, 200, path)
  return response
}

const html = await (await local('/login')).text()
assert(html.includes('/build/' + main.file), 'Login does not reference the built entry')
const files = new Set(Object.values(manifest).flatMap(entry => [
  entry.file, ...(entry.css ?? []), ...(entry.assets ?? []),
]))
const hash = data => createHash('sha256').update(data).digest('hex')
for (const file of files) {
  assert.match(file, /^assets\/[\w.-]+\.(js|css|woff2)$/)
  const served = await (await local('/build/' + file)).arrayBuffer()
  assert.equal(hash(Buffer.from(served)), hash(await readFile(root + file)), file)
}
console.log('Verified %d local assets, five lazy routes and %d gzip bytes in the entry', files.size, bytes)
