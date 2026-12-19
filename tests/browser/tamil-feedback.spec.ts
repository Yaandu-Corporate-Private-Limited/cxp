import { expect, test } from '@playwright/test'

test('Tamil feedback keeps answers and errors when switching languages', async ({ page }) => {
  await page.route('**/api/v1/public/feedback', route => {
    if (route.request().method() === 'POST') {
      const { language, answers, consent } = route.request().postDataJSON()
      expect({ language, answers, consent }).toEqual({ language: 'ta', answers: { arrival: 'yes' }, consent: true })
      return route.fulfill({ status: 201, json: { reference: 'sample', tracking_code: 'sample' } })
    }
    return route.fulfill({ json: {
      organisation: 'Yaandu CX', branches: [{ id: 1, name: 'Test' }], attachments_enabled: true,
      consent_version: 'test', questions_version: 'test', questions: [{
        id: 'arrival', label: { en: 'Arrival', ta: 'வருகை எளிதாக இருந்ததா? '.repeat(6) },
        required: true, options: {
          yes: { en: 'Yes', ta: 'ஆம்' }, no: { en: 'No', ta: 'இல்லை' },
          other: { en: 'Other', ta: '  ' }, unknown: { en: 'Unsure' },
        },
      }],
    } })
  })
  await page.goto('/feedback')
  const language = page.getByRole('combobox', { name: 'Language / மொழி' })
  await language.selectOption('ta')
  await expect(page.locator('main')).toHaveAttribute('lang', 'ta')
  await expect(page.getByText('Other', { exact: true })).toHaveAttribute('lang', 'en')
  await expect(page.getByText('Unsure')).toHaveAttribute('lang', 'en')
  const yes = page.getByRole('radio', { name: 'ஆம்' })
  await yes.focus()
  await page.keyboard.press('Space')
  const attachment = page.locator('input[type=file]')
  await attachment.setInputFiles({ name: 'sample.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(524289) })
  await expect(page.getByRole('alert')).toContainText('கோப்பைத்')
  await language.selectOption('en')
  await expect(page.getByRole('alert')).toContainText('Choose a file')
  await language.selectOption('ta')
  await expect(yes).toBeChecked()
  await attachment.setInputFiles([])
  await expect(page.getByRole('alert')).toHaveCount(0)
  await page.evaluate(() => document.fonts.ready)
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.locator('textarea').fill('செயற்கை சோதனை')
  await page.getByRole('button', { name: 'தொடரவும்' }).click()
  const submit = page.getByRole('button', { name: 'கருத்தை அனுப்பவும்' })
  await submit.click()
  await expect(page.getByRole('checkbox')).toBeFocused()
  await page.keyboard.press('Space')
  await submit.click()
  await expect(page.getByRole('heading', { name: 'உங்கள் கருத்து பெறப்பட்டது.' })).toBeFocused()
  await expect(page.locator('.feedback-receipt code')).toHaveCount(2)
  await expect(page.getByRole('link', { name: 'கருத்தின் நிலையைப் பார்க்கவும்' })).toHaveAttribute('href', '/track')
})
