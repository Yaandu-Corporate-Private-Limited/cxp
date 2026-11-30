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
  await page.getByRole('checkbox').check()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.screenshot({ path: testInfo.outputPath('public-questions.png'), fullPage: true })
  await page.getByRole('button', { name: 'கருத்தை அனுப்பவும்' }).click()
  await expect(page.getByText('SYNTHETIC-RECEIPT')).toBeVisible()
})
