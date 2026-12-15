import { expect, test } from '@playwright/test'

const reference = '01M9AKPNFH21C0EYJQET97JFTZ'
const feedback = '01M9AGJKRME46PV991R0RMDAD7'
const timestamp = '2026-12-12T12:30:00Z'
const before = process.env.YAANDU_UI_FIXES_BEFORE === '1'

test('targeted staff interface captures and interactions', async ({ page, context }, info) => {
  test.skip(process.env.YAANDU_UI_FIXTURE !== '1', 'Uses isolated synthetic UI fixtures.')
  test.setTimeout(120_000)
  let notices = Array.from({ length: 4 }, (_, id) => ({
    id: id + 1, template: 'sla_breached', ticket_reference: reference, message: 'Deadline breached.',
    created_at: timestamp, read_at: null as string | null, sla: { milestone: 'acknowledgement', level: id + 1 },
    ticket: { title: 'Synthetic billing ticket', department: 'Billing', status: 'open', assignee: null, pending_with: null, created_at: timestamp },
    feedback: { reference: feedback, status: 'new' }, case: null,
  }))
  await page.route('**/api/v1/workflow-notices', route => route.fulfill({ json: { data: notices } }))
  await page.route('**/api/v1/workflow-notices/*', async route => {
    notices = notices.map(item => item.id === Number(route.request().url().split('/').at(-1)) ? { ...item, read_at: timestamp } : item)
    await route.fulfill({ json: {} })
  })
  await page.route('**/api/v1/organisation/settings', async route => {
    const response = await route.fetch()
    const body = await response.json()
    await route.fulfill({ response, json: { ...body, data: { ...body.data, timezone: 'Asia/Kolkata' } } })
  })
  await page.route('**/api/v1/operations/audit*', route => route.fulfill({
    json: { data: [{ id: 1, actor_id: 1, action: 'feedback.contact.viewed', resource_id: '1', occurred_at: timestamp }], next_before: null },
  }))
  await page.route('**/api/v1/integration-connections?*', route => route.fulfill({
    json: { data: [{ reference, name: 'Synthetic webhook', branch: 'Billing', active: 1, branch_active: true, last_received_at: timestamp }], branches: [], has_more: false },
  }))
  await page.goto('/login')
  await page.getByLabel('Work email').fill('visual-' + info.project.name + '@example.test')
  await page.getByLabel('Password', { exact: true }).fill('synthetic-browser-password')
  await page.getByRole('button', { name: 'Sign in' }).click()
  await page.getByRole('button', { name: 'Use a recovery code' }).click()
  await page.getByLabel('Recovery code').fill('synthetic-visual-recovery')
  await page.getByRole('button', { name: 'Verify' }).click()
  await expect(page.getByRole('heading', { name: 'Staff workspace' })).toBeVisible()
  async function capture(name: string, fullPage = true) {
    await page.screenshot({ path: info.outputPath(name + '.png'), animations: 'disabled', fullPage })
  }

  for (const viewport of [{ width: 1440, height: 800 }, { width: 1280, height: 720 }]) {
    await page.setViewportSize(viewport)
    await page.goto('/')
    const system = page.locator('.rail summary').filter({ hasText: 'System settings' })
    await system.click()
    const active = page.getByRole('navigation', { name: 'Staff navigation' }).getByRole('link', { name: 'Operations', exact: true })
    await active.evaluate(link => (link as HTMLElement).click())
    await expect(page.getByRole('heading', { name: 'Operations' })).toBeVisible()
    await capture('01-sidebar-' + viewport.width, false)
    if (!before) {
      const bounds = await page.locator('.rail').evaluate(rail => {
        const nav = rail.querySelector('nav')!.getBoundingClientRect()
        const active = rail.querySelector('[aria-current="page"], a.selected')!.getBoundingClientRect()
        const profile = rail.querySelector('.staff-rail-profile')!.getBoundingClientRect()
        return { navBottom: nav.bottom, activeTop: active.top, activeBottom: active.bottom, navTop: nav.top, profileTop: profile.top }
      })
      expect(bounds.navBottom).toBeLessThanOrEqual(bounds.profileTop + 1)
      expect(bounds.activeTop).toBeGreaterThanOrEqual(bounds.navTop - 1)
      expect(bounds.activeBottom).toBeLessThanOrEqual(bounds.navBottom + 1)
    }
  }

  await page.goto('/workflow-notices')
  await expect(page.getByText('Synthetic billing ticket').first()).toBeVisible()
  await capture('02-notices')
  if (!before) {
    expect(await page.getByText('Synthetic billing ticket', { exact: true }).count()).toBe(1)
    await expect(page.getByRole('link', { name: 'Open deadlines' })).toHaveCount(3)
    await page.getByRole('button', { name: 'Show all notices for this ticket' }).click()
    await expect(page.getByRole('link', { name: 'Open deadlines' })).toHaveCount(4)
    await page.getByRole('button', { name: 'Mark as read', exact: true }).first().click()
    await expect(page.getByRole('link', { name: 'Open deadlines' })).toHaveCount(3)
  }

  await page.goto('/management-assistant')
  await expect(page.getByRole('heading', { name: 'Management assistant' })).toBeVisible()
  await expect(page.getByLabel('From (UTC)')).toBeVisible()
  await capture('03-assistant')
  if (!before) await expect(page.getByLabel('From (UTC)')).toHaveAttribute('type', 'text')

  await page.goto('/dashboards')
  await expect(page.getByRole('heading', { name: 'Executive management dashboard' })).toBeVisible()
  await capture('04-role-dashboards')
  if (!before) await expect(page.getByRole('button', { name: 'Executive management' })).toBeVisible()

  await page.goto('/report-builder')
  const metrics = page.getByRole('group', { name: /^Metrics/ })
  const options = metrics.getByRole('checkbox')
  await options.last().check()
  await capture('05-report-builder')
  if (!before) {
    await expect(metrics).toContainText('1 of ' + await options.count() + ' selected')
    expect(await options.last().evaluate(element => element.closest('.builder-metrics')!.scrollHeight - element.closest('.builder-metrics')!.clientHeight)).toBeLessThanOrEqual(1)
  }

  await context.grantPermissions(['clipboard-read', 'clipboard-write'])
  await page.goto('/integration-connections')
  await expect(page.getByText('Synthetic webhook')).toBeVisible()
  if (!before) {
    await page.getByRole('button', { name: 'Copy webhook path' }).click()
    expect(await page.evaluate(() => navigator.clipboard.readText())).toContain(reference)
  }
  await page.getByRole('button', { name: 'Revoke connection' }).click()
  await capture('06-connections')
  if (!before) await expect(page.getByRole('dialog', { name: 'Revoke connection' })).toBeVisible()

  await page.goto('/operations')
  await expect(page.getByText('feedback.contact.viewed', { exact: true })).toBeVisible()
  await capture('03-operations')
  await capture('07-audit')
  if (!before) {
    await expect(page.getByText('Feedback contact accessed', { exact: true })).toBeVisible()
    await expect(page.getByRole('cell', { name: 'Staff #1', exact: true })).toBeVisible()
    await expect(page.getByRole('cell', { name: 'Resource #1', exact: true })).toBeVisible()
    await expect(page.getByText('Time zone: Asia/Kolkata', { exact: true })).toHaveCount(1)
    await expect(page.getByText(/6:00 pm/)).toBeVisible()
  }

  await page.goto('/staff')
  await page.getByRole('button', { name: 'Roles and permissions', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Roles and permissions' })).toBeVisible()
  if (before) await page.getByRole('combobox', { name: 'Choose a role' }).selectOption({ label: 'System administrator' })
  else await page.getByRole('navigation', { name: 'Roles', exact: true }).getByRole('button', { name: 'System administrator' }).click()
  await capture('08-permissions')
  if (!before) {
    await expect(page.getByRole('table', { name: 'Permissions for selected role' })).toBeVisible()
    await page.getByRole('button', { name: 'Duplicate as custom role' }).click()
    await expect(page.getByLabel('Role name')).toBeFocused()
    await expect(page.getByLabel('Role name')).toHaveValue(/ copy$/)
  }
})
