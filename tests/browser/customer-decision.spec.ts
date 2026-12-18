import { expect, test } from '@playwright/test'

test('customers can revise and retry reopening without losing the reason or rating', async ({ page }) => {
  let attempts = 0
  await page.route('**/api/v1/customer/case', route => route.fulfill({ json: {
    reference: 'Synthetic', messages: [], replies: [],
    progress: attempts === 2 ? 'reopened' : 'awaiting_confirmation',
    validation: { id: 1, state: attempts === 2 ? 'rejected' : 'pending', follow_ups: 0 },
  } }))
  await page.route('**/api/v1/customer/decision', route => {
    const data = route.request().postDataJSON()
    expect(data.decision).toBe('rejected')
    expect(data.rating).toBe(4)
    expect(Boolean(data.reason)).toBe(true)
    return route.fulfill({ status: ++attempts === 1 ? 503 : 200, json: {} })
  })
  await page.goto('/track')
  const button = (name: string) => page.getByRole('button', { name, exact: true })
  await button('Review resolution').click()
  await page.getByRole('radio', { name: '4 / 5' }).focus()
  await page.keyboard.press('Space')
  await page.getByRole('radio', { name: 'No, request reopening' }).check()
  await button('Continue').click()
  const reason = page.getByLabel('Reason for reopening')
  await expect(reason).toBeFocused()
  await expect(button('Request reopening')).toBeDisabled()
  await reason.fill('Synthetic reason')
  await button('Back to resolution').click()
  await expect(page.getByRole('radio', { name: 'No, request reopening' })).toBeFocused()
  await button('Continue').click()
  await button('Request reopening').click()
  await expect(page.getByRole('alert')).toBeVisible()
  await expect(reason).toHaveValue('Synthetic reason')
  await button('Request reopening').click()
  await expect(page.getByRole('heading', { name: 'Case reopened' })).toBeVisible()
})
