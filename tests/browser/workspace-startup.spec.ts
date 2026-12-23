import { expect, test } from '@playwright/test'

test('starts one staff session check before workspace code finishes loading', async ({ page }) => {
  let release!: () => void
  const gate = new Promise<void>(resolve => { release = resolve })
  let requests = 0
  page.on('request', request => {
    if (new URL(request.url()).pathname === '/api/v1/staff/me') requests++
  })
  await page.route(/\/build\/assets\/Workspace-[^/]+\.js$/, async route => {
    await gate
    await route.continue()
  })
  try {
    await page.goto('/settings', { waitUntil: 'commit' })
    await expect.poll(() => requests).toBe(1)
  } finally {
    release()
  }
  await expect(page).toHaveURL(/\/login$/)
  await expect(page.getByLabel('Work email')).toBeVisible()
  expect(requests).toBe(1)
  await page.goto('/forgot-password')
  await expect(page.getByLabel('Work email')).toBeVisible()
  expect(requests).toBe(1)
})
