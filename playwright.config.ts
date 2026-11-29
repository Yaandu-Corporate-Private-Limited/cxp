import { defineConfig } from '@playwright/test'

const port = process.env.YAANDU_BROWSER_PORT ?? '8091'
const baseURL = process.env.YAANDU_TEST_URL ?? 'http://localhost:' + port

export default defineConfig({
  testDir: 'tests/browser',
  workers: 1,
  outputDir: process.env.YAANDU_BROWSER_OUTPUT ?? 'test-results',
  timeout: 60_000,
  expect: { timeout: 10_000 },
  use: {
    baseURL,
    launchOptions: { executablePath: process.env.YAANDU_CHROMIUM_PATH },
  },
  webServer: process.env.YAANDU_TEST_URL ? undefined : {
    command: 'node tests/browser/server.mjs',
    url: baseURL + '/health/ready',
    env: { YAANDU_BROWSER_PORT: port },
    reuseExistingServer: false,
  },
  projects: [
    { name: 'desktop', use: { viewport: { width: 1440, height: 900 } } },
    { name: 'tablet', use: { viewport: { width: 768, height: 1024 } } },
    { name: 'mobile', use: { viewport: { width: 390, height: 844 } } },
    ...(process.env.YAANDU_PILOT_VIEWPORTS === '1' ? [
      { name: 'wide', use: { viewport: { width: 1920, height: 1080 } } },
      { name: 'compact', use: { viewport: { width: 1280, height: 800 } } },
    ] : []),
  ],
})
