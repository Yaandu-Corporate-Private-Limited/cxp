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

test('reopening keeps valid evidence through review and retry and blocks oversize files', async ({ page }) => {
  let attempts = 0
  await page.route('**/api/v1/customer/case', route => route.fulfill({ json: {
    reference: 'Synthetic', messages: [], replies: [], accepts_evidence: true,
    progress: attempts === 2 ? 'reopened' : 'awaiting_confirmation',
    validation: { id: 1, state: attempts === 2 ? 'rejected' : 'pending', follow_ups: 0 },
  } }))
  await page.route('**/api/v1/customer/decision', async route => {
    const request = route.request()
    const data = await new Response(request.postDataBuffer(), {
      headers: { 'Content-Type': request.headers()['content-type'] },
    }).formData()
    expect(data.get('decision')).toBe('rejected')
    expect((data.get('attachment') as File)?.name).toBe('sample.pdf')
    return route.fulfill({ status: ++attempts === 1 ? 503 : 200, json: {} })
  })
  await page.goto('/track')
  const click = (name: string) => page.getByRole('button', { name, exact: true }).click()
  await click('Review resolution')
  await page.getByRole('radio', { name: 'No, request reopening' }).check()
  await click('Continue')
  await page.getByLabel('Reason for reopening').fill('Synthetic reason')
  const file = page.getByLabel('Add a photo or document')
  await file.setInputFiles({ name: 'large.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(524289) })
  await click('Request reopening')
  expect(await file.evaluate((input: HTMLInputElement) => input.validity.customError)).toBe(true)
  expect(attempts).toBe(0)
  await click('Remove')
  await expect(file).toBeFocused()
  await expect(file).toHaveValue('')
  await file.setInputFiles({ name: 'sample.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4') })
  await click('Back to resolution')
  await expect(file).toBeDisabled()
  await click('Continue')
  await click('Request reopening')
  await expect(page.getByRole('alert')).toBeVisible()
  await click('Request reopening')
  await expect(page.getByRole('heading', { name: 'Case reopened' })).toBeVisible()
})
