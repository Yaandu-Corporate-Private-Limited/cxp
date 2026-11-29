import { defineConfig } from '@playwright/test'

const baseURL = process.env.YAANDU_TEST_URL ?? 'http://localhost:8091'

export default defineConfig({
  testDir: 'tests/browser',
  workers: 1,
  timeout: 60_000,
  expect: { timeout: 10_000 },
  use: {
    baseURL,
    launchOptions: { executablePath: process.env.YAANDU_CHROMIUM_PATH },
  },
  webServer: process.env.YAANDU_TEST_URL ? undefined : {
    command: 'node tests/browser/server.mjs',
    url: baseURL + '/health/ready',
    reuseExistingServer: false,
  },
  projects: [
    { name: 'desktop', use: { viewport: { width: 1440, height: 900 } } },
    { name: 'tablet', use: { viewport: { width: 768, height: 1024 } } },
    { name: 'mobile', use: { viewport: { width: 390, height: 844 } } },
  ],
})
