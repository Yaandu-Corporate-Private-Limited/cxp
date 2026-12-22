import { expect, test } from '@playwright/test'

test('administrators manage configuration in the portal and resume only missing setup', async ({ page }, testInfo) => {
  test.skip(Boolean(process.env.YAANDU_TEST_URL), 'Uses synthetic browser accounts only.')
  let incomplete = false
  await page.route('**/api/v1/operations/setup', async route => {
    const response = await route.fetch()
    expect(response.ok()).toBe(true)
    const data = await response.json()
    await route.fulfill({ response, json: { ...data, administrator_verified: true,
      organisation: { ...data.organisation, industry: 'Healthcare' },
      active_branches: 1, active_departments: incomplete ? 0 : 2,
      mail_transport: 'array', default_workflow: { name: 'Baseline workflow', version: 1 } } })
  })
  await page.goto('/login')
  await page.getByLabel('Work email').fill('visual-' + testInfo.project.name + '@example.test')
  await page.getByLabel('Password', { exact: true }).fill('synthetic-browser-password')
  await page.getByRole('button', { name: 'Sign in' }).click()
  await page.getByRole('button', { name: 'Use a recovery code' }).click()
  await page.getByLabel('Recovery code').fill('synthetic-setup-recovery')
  await page.getByRole('button', { name: 'Verify and continue' }).click()
  await expect(page.getByRole('heading', { name: 'Staff workspace' })).toBeVisible()
  const link = (name: string) => page.getByRole('link', { name, exact: true })
  const crumbs = page.getByRole('navigation', { name: 'Breadcrumb' })
  const capture = async (name: string) => {
    await page.evaluate(() => document.fonts.ready)
    expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBe(0)
    await page.screenshot({ path: testInfo.outputPath(name + '.png'), fullPage: true, animations: 'disabled',
      mask: [page.locator('.account-menu,.staff-rail-profile,.staff-two-lines,.feedback-message')] })
  }
  await page.goto('/setup?step=workflow')
  await expect(crumbs).toBeVisible()
  await expect(page.locator('.configuration-row')).toHaveCount(11)
  await expect(page.getByText('Delivery off', { exact: true })).toBeVisible()
  await expect(link('Resume setup')).toHaveCount(0)
  await capture('overview')
  await page.locator('.configuration-row').filter({ hasText: 'Workflows' }).click()
  await expect(page).toHaveURL(/\/workflow-policies$/)
  await expect(crumbs).toBeVisible()
  await expect(link('Return to guided setup')).toHaveCount(0)
  await page.goto('/setup')
  await link('Review organisation setup').click()
  await expect(crumbs).toHaveCount(0)
  await expect(page.getByRole('heading', { name: 'Review setup' })).toBeVisible()
  await page.getByRole('link', { name: /10 Workflows/ }).click()
  await expect(page.getByRole('heading', { name: 'Workflows', exact: true })).toBeFocused()
  await capture('workflow')
  await link('Review workflow policies').click()
  await expect(crumbs).toBeVisible()
  await link('Return to guided setup').click()
  await expect(page.locator('[aria-current=step]')).toContainText('Workflows')
  await link('Exit to configuration overview').click()
  await expect(crumbs).toBeVisible()
  incomplete = true
  await page.goto('/')
  await expect(link('Resume setup')).toBeVisible()
  await capture('resume')
  await link('Resume setup').click()
  await expect(page.locator('[aria-current=step]')).toContainText('Departments')
  await link('Return to workspace').click()
  await expect(page.getByRole('heading', { name: 'Staff workspace' })).toBeVisible()
  await expect(link('Resume setup')).toBeVisible()
})
