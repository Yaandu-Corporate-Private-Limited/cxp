import { expect, test } from '@playwright/test'

test('redesign inventory captures all 18 staff screens', async ({ page }, info) => {
  test.skip(process.env.YAANDU_VISUAL_QA !== '1', 'Requires the isolated visual QA command.')
  test.setTimeout(120_000)
  const errors: string[] = []
  page.on('pageerror', error => errors.push(error.message))
  await page.goto('/login')
  await page.getByLabel('Work email').fill('visual-' + info.project.name + '@example.test')
  await page.getByLabel('Password', { exact: true }).fill('synthetic-browser-password')
  await page.getByRole('button', { name: 'Sign in' }).click()
  await page.getByRole('button', { name: 'Use a recovery code' }).click()
  await page.getByLabel('Recovery code').fill('synthetic-visual-recovery')
  await page.getByRole('button', { name: 'Verify' }).click()
  await expect(page.getByRole('heading', { name: 'Staff workspace' })).toBeVisible()

  async function capture(name: string) {
    const main = page.getByRole('main')
    await expect(main.getByRole('heading', { level: 1 })).toBeVisible()
    await expect(main.getByRole('status').filter({ hasText: /^(Loading|Checking|Working on)/ })).toHaveCount(0)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), name).toBe(true)
    await page.screenshot({ path: info.outputPath(name + '.png'), animations: 'disabled', fullPage: true })
  }
  async function visit(path: string, heading: string, name: string) {
    await page.goto(path)
    await expect(page.getByRole('heading', { name: heading, exact: true }).first()).toBeVisible()
    await capture(name)
  }

  await capture('01-workspace')
  await visit('/dashboards', 'Needs attention', '02-role-dashboards')
  await page.goto('/feedback-inbox')
  const row = page.getByRole('button', { name: 'Synthetic billing delay for ' + info.project.name + '.', exact: true })
  await row.focus()
  await row.press('Enter')
  await expect(page.getByRole('heading', { name: 'Feedback detail' })).toBeFocused()
  await capture('03-feedback-inbox')
  await page.goto('/feedback-analysis')
  await page.getByRole('button', { name: /^Review feedback / }).first().click()
  await expect(page.getByRole('heading', { name: 'Original recommendation' })).toBeVisible()
  await capture('04-classification')
  await visit('/feedback-channels', 'Feedback channels', '05-feedback-channels')
  await visit('/casework?view=cases', 'Cases', '06-cases')
  await visit('/casework?view=tickets', 'Tickets', '07-tickets')
  await page.getByRole('button', { name: 'Billing follow-up' }).first().click()
  await expect(page.getByRole('region', { name: 'Ticket next action' })).toBeVisible()
  await capture('08-ticket-work')
  const sections = page.getByRole('navigation', { name: 'Ticket sections' })
  await sections.getByRole('button', { name: 'Evidence' }).press('Enter')
  await expect(page.getByRole('heading', { name: 'Evidence', exact: true })).toBeVisible()
  await capture('09-ticket-evidence')
  await sections.getByRole('button', { name: 'Activity' }).press('Enter')
  await expect(page.getByRole('heading', { name: 'Activity', exact: true })).toBeVisible()
  await capture('10-ticket-activity')
  await visit('/reports', 'Needs attention', '11-reports-overview')
  await visit('/reports?view=queues', 'Work queues', '12-reports-work-queues')
  await visit('/reports?view=outcomes', 'Outcome measures', '13-reports-outcomes')
  await page.goto('/reports?view=trends')
  await expect(page.getByRole('img', { name: /^Feedback trend/ })).toBeVisible()
  await capture('14-reports-trends')
  await visit('/reports?view=metrics', 'All metrics', '15-reports-all-metrics')
  if (info.project.name === 'desktop') {
    const rail = await page.locator('.staff-shell .rail').evaluate(element => {
      const height = element.getBoundingClientRect().height
      window.scrollTo(0, document.documentElement.scrollHeight)
      return { sticky: getComputedStyle(element).position, top: element.getBoundingClientRect().top, height, viewport: innerHeight, scroll: scrollY }
    })
    expect(rail.sticky).toBe('sticky')
    expect(rail.scroll).toBeGreaterThan(0)
    expect(Math.abs(rail.top)).toBeLessThanOrEqual(1)
    expect(Math.abs(rail.height - rail.viewport)).toBeLessThanOrEqual(1)
  }
  await visit('/report-builder', 'Saved reports', '16-report-builder')
  await visit('/scheduled-reports', 'Report schedules', '17-scheduled-reports')
  await visit('/workflow-notices', 'Workflow notices', '18-workflow-notices')
  expect(errors).toEqual([])
})
