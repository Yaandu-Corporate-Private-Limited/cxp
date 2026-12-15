import { expect, test } from '@playwright/test'

test('department workspace, tickets and notices reflect only the assigned scope', async ({ page }, testInfo) => {
  test.skip(process.env.YAANDU_SCOPE_FIXTURE !== '1', 'Requires the isolated department fixtures.')
  await page.goto('/login')
  await page.getByLabel('Work email').fill('department-' + testInfo.project.name + '@example.test')
  await page.getByLabel('Password', { exact: true }).fill('synthetic-browser-password')
  await page.getByRole('button', { name: 'Sign in' }).click()
  await page.getByRole('button', { name: 'Use a recovery code' }).click()
  await page.getByLabel('Recovery code').fill('synthetic-browser-recovery')
  await page.getByRole('button', { name: 'Verify' }).click()
  await expect(page.getByRole('heading', { name: 'Staff workspace' })).toBeVisible()
  await expect(page.getByText('Synthetic out-of-scope')).toHaveCount(0)

  await page.goto('/casework?view=tickets')
  const tickets = page.getByRole('table', { name: 'Tickets' })
  await expect(tickets).toContainText('Synthetic in-scope ticket')
  await expect(tickets.getByRole('row')).toHaveCount(2)
  await expect(page.getByRole('tab', { name: /All active\s*1/ })).toBeVisible()
  await expect(page.getByText('Synthetic out-of-scope')).toHaveCount(0)

  await page.goto('/workflow-notices')
  await expect(page.getByRole('tab', { name: /Unread\s*1/ })).toBeVisible()
  await expect(page.getByRole('region', { name: 'Recent workflow notices' }).getByRole('listitem')).toHaveCount(1)
  await expect(page.getByText('Synthetic in-scope notice')).toBeVisible()
  await page.screenshot({ path: testInfo.outputPath('department-notices.png'), animations: 'disabled' })
  await expect(page.getByText('Synthetic out-of-scope')).toHaveCount(0)
})
