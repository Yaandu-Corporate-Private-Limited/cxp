import { expect, test } from '@playwright/test'

const staffScreens = [
  '/', '/account', '/settings', '/setup', '/organisation', '/staff',
  '/feedback-inbox', '/feedback-analysis', '/feedback-channels', '/casework',
  '/workflow-notices', '/workflow-policies', '/notification-templates',
  '/recognition', '/improvement', '/reports', '/dashboards', '/report-builder',
  '/scheduled-reports', '/management-assistant', '/operations', '/integration-connections',
]

test('screen inventory renders at the viewport width', async ({ page }, testInfo) => {
  test.skip(Boolean(process.env.YAANDU_TEST_URL), 'Requires disposable synthetic fixtures.')
  test.setTimeout(120_000)
  for (const [path, name] of [
    ['/login', 'login'], ['/forgot-password', 'forgot-password'],
    ['/reset-password/synthetic?email=visual%40example.test', 'reset-password'],
    ['/sso/challenge', 'sso-unavailable'], ['/accept-invitation#synthetic', 'invitation'],
    ['/accept-invitation?audit=missing', 'invitation-missing'],
    ['/feedback', 'public-feedback'], ['/track', 'customer-tracking'],
  ]) {
    await page.goto(path)
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
    if (name === 'public-feedback') await expect(page.getByLabel('Language / மொழி')).toBeVisible()
    if (name === 'customer-tracking') await expect(page.getByLabel('Feedback reference')).toBeVisible()
    if (name === 'invitation') await expect(page.getByLabel('New password', { exact: true })).toBeVisible()
    await page.screenshot({ animations: 'disabled', path: testInfo.outputPath(name + '.png'), fullPage: true })
    expect.soft(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), path).toBe(true)
  }

  await page.goto('/login')
  await page.getByLabel('Work email').fill('visual-' + testInfo.project.name + '@example.test')
  await page.getByLabel('Password', { exact: true }).fill('synthetic-browser-password')
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page.getByRole('heading', { name: 'Verify it’s you' })).toBeVisible()
  await page.screenshot({ animations: 'disabled', path: testInfo.outputPath('authenticator.png') })
  await page.getByRole('button', { name: 'Use a recovery code' }).click()
  await page.getByLabel('Recovery code').fill('synthetic-visual-recovery')
  await page.getByRole('button', { name: 'Verify' }).click()
  await expect(page.getByRole('heading', { name: 'Staff workspace' })).toBeVisible()

  for (const path of staffScreens) {
    const name = path.slice(1) || 'workspace'
    await page.goto(path)
    const navigation = path === '/setup'
      ? page.getByRole('navigation', { name: 'Setup steps' })
      : page.locator('.staff-shell').getByRole('navigation', { name: 'Breadcrumb' })
    await expect(navigation).toBeVisible()
    const main = page.getByRole('main')
    await expect(main.getByRole('heading', { level: 1 })).toBeVisible()
    await expect(main.getByRole('status').filter({ hasText: /^(Loading|Checking|Working on)/ })).toHaveCount(0)
    await page.screenshot({ animations: 'disabled', path: testInfo.outputPath(name + '.png'), fullPage: true })
    expect.soft(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), path).toBe(true)
  }

  await page.goto('/feedback-channels')
  await page.getByLabel('Channel name').fill('Visual widget ' + testInfo.project.name)
  await page.getByLabel('Source').selectOption('widget')
  await page.getByLabel('Allowed website origin').fill('https://example.test')
  await page.getByRole('combobox', { name: 'Branch', exact: true }).selectOption({ label: 'Synthetic analysis ' + testInfo.project.name })
  await page.getByRole('button', { name: 'Create channel' }).click()
  const widget = await page.getByRole('link', { name: 'Open feedback form', exact: true }).getAttribute('href')
  await page.goto(widget!)
  await expect(page.getByText('Visual widget ' + testInfo.project.name, { exact: true })).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.screenshot({ animations: 'disabled', path: testInfo.outputPath('feedback-widget.png'), fullPage: true })
})
