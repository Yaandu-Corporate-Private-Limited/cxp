import { expect, test, type Page } from '@playwright/test'

async function signIn(page: Page, origin: string) {
  await page.goto(origin + '/login')
  await page.getByLabel('Work email').fill('browser-desktop@example.test')
  await page.getByLabel('Password', { exact: true }).fill('synthetic-browser-password')
  await page.getByRole('button', { name: 'Sign in', exact: true }).click()
  await page.getByRole('button', { name: 'Use a recovery code' }).click()
  await page.getByLabel('Recovery code').fill('synthetic-isolation-recovery')
  await page.getByRole('button', { name: 'Verify and continue', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Staff workspace' })).toBeVisible()
}

test('standalone installations reject another instance session and do not share records', async ({ browser, baseURL, request }, testInfo) => {
  const port = process.env.YAANDU_ISOLATION_PORT
  test.skip(!port || !!process.env.YAANDU_TEST_URL || testInfo.project.name !== 'desktop', 'Requires two disposable fixture servers.')
  const otherOrigin = 'http://localhost:' + port
  const first = await browser.newContext()
  const second = await browser.newContext()
  try {
    const page = await first.newPage()
    await signIn(page, baseURL!)
    await page.goto(baseURL + '/settings')
    await page.getByLabel('Organisation name').fill('Synthetic installation A')
    await page.getByRole('button', { name: 'Save settings' }).click()
    await expect(page.getByRole('status')).toHaveText('Organisation settings saved.')

    const cookies = await first.cookies(baseURL!)
    expect(cookies.some(cookie => cookie.httpOnly)).toBe(true)
    const response = await request.get(otherOrigin + '/api/v1/staff/me', {
      headers: { Accept: 'application/json', Origin: otherOrigin, Cookie: cookies.map(cookie => cookie.name + '=' + cookie.value).join('; ') },
    })
    expect(response.status()).toBe(401)

    const other = await second.newPage()
    await signIn(other, otherOrigin)
    await other.goto(otherOrigin + '/settings')
    const otherName = other.getByLabel('Organisation name')
    await expect(otherName).not.toHaveValue('Synthetic installation A')
    await otherName.fill('Synthetic installation B')
    await other.getByRole('button', { name: 'Save settings' }).click()
    await expect(other.getByRole('status')).toHaveText('Organisation settings saved.')
    await page.reload()
    await expect(page.getByLabel('Organisation name')).toHaveValue('Synthetic installation A')
  } finally {
    await first.close()
    await second.close()
  }
})
