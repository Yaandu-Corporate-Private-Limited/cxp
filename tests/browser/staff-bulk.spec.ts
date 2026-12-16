import { expect, test } from '@playwright/test'

test('administrator bulk creates scoped staff and manages a custom role', async ({ page }, testInfo) => {
  test.skip(Boolean(process.env.YAANDU_TEST_URL), 'Uses isolated synthetic staff.')
  const viewport = testInfo.project.name
  await page.goto('/login')
  await page.getByLabel('Work email').fill('visual-' + viewport + '@example.test')
  await page.getByLabel('Password', { exact: true }).fill('synthetic-browser-password')
  await page.getByRole('button', { name: 'Sign in' }).click()
  await page.getByRole('button', { name: 'Use a recovery code' }).click()
  await page.getByLabel('Recovery code').fill('synthetic-bulk-recovery')
  await page.getByRole('button', { name: 'Verify' }).click()
  await expect(page.getByLabel('Account menu')).toBeVisible()
  await page.goto('/staff')
  await page.getByRole('button', { name: 'Bulk create staff' }).click()
  await page.getByText('Paste names and emails', { exact: true }).click()
  await page.getByLabel('Names and work emails').fill(`Synthetic batch manager\tbatch-manager-${viewport}@example.test\nSynthetic batch lead\tbatch-lead-${viewport}@example.test`)
  await page.getByRole('button', { name: 'Add pasted rows' }).click()
  for (const [index, role] of ['Location administrator', 'Department manager'].entries()) {
    const row = page.getByRole('group', { name: 'Account ' + (index + 1), exact: true })
    await row.getByRole('combobox', { name: 'Role', exact: true }).selectOption({ label: role })
    await row.getByRole('combobox', { name: 'Branch', exact: true }).selectOption({ label: 'Synthetic analysis ' + viewport })
    if (index === 1) await row.getByRole('combobox', { name: 'Department', exact: true }).selectOption({ label: 'Billing' })
    await row.getByLabel('Initial password', { exact: true }).fill('synthetic-batch-password-' + index)
    await row.getByLabel('Confirm initial password').fill('synthetic-batch-password-' + index)
  }
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.screenshot({ path: testInfo.outputPath('bulk-staff.png'), fullPage: true, maskColor: '#e9edf4', mask: [page.locator('input[type=password]')] })
  await page.getByRole('button', { name: 'Create accounts' }).click()
  await expect(page.getByRole('status')).toHaveText('2 staff accounts created.')
  await page.getByRole('button', { name: 'Roles and permissions' }).click()
  await expect(page.getByRole('button', { name: 'Delete role', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Duplicate as custom role' })).toBeVisible()
  const roleNavigation = page.getByRole('navigation', { name: 'Roles', exact: true })
  const builtInRole = ({
    desktop: 'Location auditor',
    tablet: 'Organisation reporting viewer',
    mobile: 'Quality reviewer',
  } as Record<string, string>)[viewport] ?? 'Location auditor'
  const updatedBuiltIn = 'Synthetic updated built-in role ' + viewport
  await roleNavigation.getByRole('button', { name: builtInRole, exact: true }).click()
  await page.getByRole('button', { name: 'Edit ' + builtInRole, exact: true }).click()
  await page.getByLabel('Role name').fill(updatedBuiltIn)
  await page.getByRole('button', { name: 'Save role' }).click()
  await expect(roleNavigation.getByRole('button', { name: updatedBuiltIn, exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Retire role', exact: true }).click()
  await page.getByRole('button', { name: 'Confirm retirement', exact: true }).click()
  await expect(roleNavigation.getByRole('button', { name: updatedBuiltIn, exact: true })).toHaveCount(0)
  await page.getByRole('button', { name: 'Create role' }).click()
  await page.getByLabel('Role name').fill('Synthetic bulk viewer ' + viewport)
  await page.getByRole('checkbox').first().check()
  await page.getByRole('button', { name: 'Save role' }).click()
  await page.getByRole('button', { name: 'Edit Synthetic bulk viewer ' + viewport }).click()
  await page.getByLabel('Role name').fill('Synthetic updated viewer ' + viewport)
  await page.getByRole('button', { name: 'Save role' }).click()
  await page.getByRole('button', { name: 'Delete role' }).click()
  await expect(page.getByRole('group', { name: 'Confirm role deletion' })).toBeVisible()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.screenshot({ path: testInfo.outputPath('delete-role.png') })
  await page.getByRole('button', { name: 'Confirm deletion' }).click()
  await expect(page.getByRole('status')).toHaveText('Custom role deleted.')
  await expect(page.getByRole('navigation', { name: 'Roles', exact: true }).getByRole('button', { name: 'Synthetic updated viewer ' + viewport, exact: true })).toHaveCount(0)
})
