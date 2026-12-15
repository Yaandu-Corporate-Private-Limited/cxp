import { expect, test } from '@playwright/test'

test('a customer can answer a configured question in Tamil', async ({ page }, testInfo) => {
  test.skip(Boolean(process.env.YAANDU_TEST_URL), 'Uses a synthetic public form response.')
  await page.route('**/api/v1/public/feedback', async route => {
    if (route.request().method() === 'POST') {
      const body = route.request().postDataJSON()
      expect(body).toMatchObject({ language: 'ta', questions_version: 'synthetic-revision', answers: { arrival: 'yes' } })
      await route.fulfill({ status: 201, json: { reference: 'SYNTHETIC-RECEIPT' } })
      return
    }
    await route.fulfill({ json: {
      organisation: 'Synthetic organisation',
      branches: [{ id: 1, name: 'Synthetic branch' }],
      channel: null,
      consent_version: 'feedback-v1',
      questions_version: 'synthetic-revision',
      questions: [{
        id: 'arrival',
        label: { en: 'Was arrival straightforward?', ta: 'வருகை எளிதாக இருந்ததா?' },
        required: true,
        options: { yes: { en: 'Yes', ta: 'ஆம்' } },
      }],
    } })
  })
  await page.goto('/feedback')
  await expect(page.getByRole('combobox', { name: 'Was arrival straightforward?' })).toBeVisible()
  await page.getByRole('combobox', { name: 'Language / மொழி' }).selectOption('ta')
  const question = page.getByRole('combobox', { name: 'வருகை எளிதாக இருந்ததா?' })
  await expect(question).toHaveAttribute('required', '')
  await question.focus()
  await expect(question).toBeFocused()
  await question.selectOption({ label: 'ஆம்' })
  await page.getByRole('textbox', { name: 'உங்கள் கருத்து' }).fill('செயற்கை சோதனை கருத்து')
  await page.getByRole('button', { name: 'தொடரவும்', exact: true }).click()
  await page.getByRole('checkbox').check()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.screenshot({ path: testInfo.outputPath('public-questions.png'), fullPage: true })
  await page.getByRole('button', { name: 'கருத்தை அனுப்பவும்' }).click()
  await expect(page.getByText('SYNTHETIC-RECEIPT')).toBeVisible()
})

test('public email verification is only required when an email is provided', async ({ page }, testInfo) => {
  test.skip(Boolean(process.env.YAANDU_TEST_URL), 'Uses a synthetic public form response.')
  await page.route('**/api/v1/public/feedback/email-code', async route => {
    expect(route.request().postDataJSON()).toEqual({ contact_email: 'synthetic@example.test' })
    await route.fulfill({ status: 202, json: { challenge: 'a'.repeat(48) } })
  })
  await page.route('**/api/v1/public/feedback', async route => {
    if (route.request().method() === 'POST') {
      expect(route.request().postDataJSON()).toMatchObject({
        contact_email: 'synthetic@example.test', email_challenge: 'a'.repeat(48), email_code: '123456',
      })
      await route.fulfill({ status: 201, json: { reference: 'SYNTHETIC-VERIFIED-RECEIPT' } })
      return
    }
    await route.fulfill({ json: {
      organisation: 'Synthetic organisation', branches: [{ id: 1, name: 'Synthetic branch' }],
      channel: null, consent_version: 'feedback-v1', questions_version: null, questions: [], email_verification: true,
    } })
  })

  await page.goto('/feedback')
  await page.getByRole('textbox', { name: 'Your feedback' }).fill('Synthetic public feedback for verification.')
  await page.getByRole('button', { name: 'Continue', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Send feedback', exact: true })).toBeEnabled()
  await expect(page.getByRole('button', { name: 'Send email code' })).toHaveCount(0)
  await page.getByRole('textbox', { name: 'Email (optional)' }).fill('synthetic@example.test')
  await expect(page.getByRole('button', { name: 'Submit without contact details' })).toBeVisible()
  await page.getByRole('checkbox').check()
  await page.getByRole('button', { name: 'Send email code' }).click()
  const code = page.getByRole('textbox', { name: 'Email verification code' })
  await expect(code).toHaveAttribute('autocomplete', 'one-time-code')
  await code.fill('123456')
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.screenshot({ path: testInfo.outputPath('public-email-verification.png'), fullPage: true, mask: [code] })
  await page.getByRole('button', { name: 'Verify and submit' }).click()
  await expect(page.getByText('SYNTHETIC-VERIFIED-RECEIPT')).toBeVisible()
})

test('public feedback supports an optional multipart attachment', async ({ page }, testInfo) => {
  test.skip(Boolean(process.env.YAANDU_TEST_URL), 'Uses a synthetic public form response.')
  await page.route('**/api/v1/public/feedback', async route => {
    if (route.request().method() === 'POST') {
      expect(route.request().headers()['content-type']).toContain('multipart/form-data; boundary=')
      expect(route.request().postData()).toContain('filename="synthetic.pdf"')
      expect(route.request().postData()).toContain('name="message"')
      expect(route.request().postData()).not.toContain('name="contact_email"')
      await route.fulfill({ status: 201, json: { reference: 'SYNTHETIC-ATTACHMENT-RECEIPT' } })
      return
    }
    await route.fulfill({ json: {
      organisation: 'Synthetic organisation',
      branches: [{ id: 1, name: 'Synthetic branch' }],
      channel: null, consent_version: 'feedback-v1', questions_version: null, questions: [], attachments_enabled: true,
    } })
  })
  await page.goto('/feedback')
  await page.getByRole('textbox', { name: 'Your feedback' }).fill('Synthetic attachment submission.')
  await page.getByLabel('Attachment (optional)').setInputFiles({
    name: 'synthetic.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\nSynthetic attachment'),
  })
  await page.getByRole('button', { name: 'Continue', exact: true }).click()
  await page.getByRole('checkbox').check()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.getByLabel('Email (optional)').fill('synthetic@example.test')
  await page.screenshot({ path: testInfo.outputPath('public-attachment.png'), fullPage: true })
  await page.getByRole('button', { name: 'Submit without contact details', exact: true }).click()
  await expect(page.getByText('SYNTHETIC-ATTACHMENT-RECEIPT')).toBeVisible()
})
