import { fileURLToPath } from 'node:url'
import { defineConfig } from '@playwright/test'

const origin = 'http://127.0.0.1:8335'
const gallery = '/resources/dev/staff-ui.html'
export default defineConfig({
  testDir: '.',
  outputDir: process.env.YAANDU_BROWSER_OUTPUT ?? '../../test-results/staff-ui',
  workers: 1,
  use: {
    baseURL: origin,
    launchOptions: { executablePath: process.env.YAANDU_CHROMIUM_PATH },
  },
  webServer: {
    command: 'npm run dev -- --mode test --host 127.0.0.1 --port 8335 --strictPort',
    cwd: fileURLToPath(new URL('../..', import.meta.url)),
    url: origin + gallery,
  },
  projects: [
    { name: 'desktop', use: { viewport: { width: 1440, height: 900 } } },
    { name: 'tablet', use: { viewport: { width: 768, height: 1024 } } },
    { name: 'mobile', use: { viewport: { width: 390, height: 844 } } },
  ],
})
