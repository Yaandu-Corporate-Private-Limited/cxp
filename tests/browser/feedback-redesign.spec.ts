import { createHmac } from 'node:crypto'
import { expect, test } from '@playwright/test'

function authenticatorCode() {
  // Matches the synthetic authenticator configured by SyntheticStaffSeeder.
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30_000)))
  const digest = createHmac('sha1', Buffer.from('48656c6c6f21deadbeef', 'hex')).update(counter).digest()
  const value = digest.readUInt32BE(digest[digest.length - 1]! & 15) & 0x7fffffff
  return String(value % 1_000_000).padStart(6, '0')
}

test('staff workspace and feedback tools use the redesigned queues and actions', async ({ page }, testInfo) => {
  test.skip(Boolean(process.env.YAANDU_TEST_URL), 'Requires an isolated synthetic installation.')
  const mask = [page.locator('.staff-two-lines, .staff-feedback-quote, blockquote, .feedback-message, .staff-rail-profile, .account-menu, .staff-preview code, .staff-preview textarea, .staff-preview input, .staff-preview a[href^="mailto"], .staff-preview a[href^="tel"]')]
  const overflow = () => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)
  const errors: string[] = []
  page.on('pageerror', error => errors.push(error.message))
  await page.goto('/login')
  await page.getByLabel('Work email').fill('browser-' + testInfo.project.name + '@example.test')
  await page.getByLabel('Password', { exact: true }).fill('synthetic-browser-password')
  await page.getByRole('button', { name: 'Sign in' }).click()
  await page.getByLabel('Authenticator code').fill(authenticatorCode())
  await page.getByRole('button', { name: 'Verify' }).click()

  await expect(page.getByRole('heading', { name: 'Staff workspace' })).toBeVisible()
  const compactWorkspace = (page.viewportSize()?.width ?? 1024) < 768
  await expect(page.getByRole('list', { name: 'Performance snapshot' }).getByRole('listitem')).toHaveCount(compactWorkspace ? 2 : 4)
  if (compactWorkspace) {
    await expect(page.getByRole('link', { name: 'Open my tickets' })).toBeVisible()
    await expect(page.locator('.mobile-assigned a[href*="metric=tickets_"]')).toHaveCount(2)
  }
  await expect(page.getByRole('region', { name: 'Latest feedback', exact: true })).toBeVisible()
  await expect(page.getByRole('region', { name: 'My cases', exact: true })).toBeVisible()
  expect(await overflow()).toBe(true)
  await page.getByRole('link', { name: 'Create case', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Save case', exact: true })).toBeVisible()
  await page.goBack()
  await page.getByRole('link', { name: 'Record feedback', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Record feedback' })).toBeVisible()
  await page.getByRole('button', { name: 'Cancel', exact: true }).click()
  const queue = page.getByRole('region', { name: 'Feedback list' })
  await expect(queue.getByRole('tab', { name: /^All/ })).toBeVisible()
  await queue.getByRole('tab', { name: /^High priority/ }).click()
  await expect(queue.getByRole('tab', { name: /^High priority/ })).toHaveAttribute('aria-selected', 'true')
  await queue.getByRole('tab', { name: /^All/ }).click()
  await queue.getByRole('button', { name: 'Source', exact: true }).click()
  await queue.getByRole('dialog', { name: 'Source' }).getByRole('combobox', { name: 'Source' }).selectOption('manual')
  await expect(queue.getByRole('button', { name: 'Remove filter Source: Staff entry' })).toBeVisible()
  await expect(queue.getByRole('button', { name: 'Remove filter Priority: High' })).toHaveCount(0)
  const feedbackText = 'Synthetic billing delay for ' + testInfo.project.name + '.'
  await queue.getByRole('button', { name: feedbackText }).click()
  const detail = page.getByRole('region', { name: 'Feedback detail' })
  await expect(detail.getByRole('heading', { name: 'Feedback detail' })).toBeFocused()
  await expect(detail.getByRole('blockquote')).toHaveText(feedbackText)
  await expect(detail.locator('code[title]')).toHaveText(/^FB-[0-9A-Z]{6}$/)
  const feedbackReference = (await detail.locator('code[title]').getAttribute('title'))!
  await expect(queue.getByRole('button', { name: feedbackText })).toHaveAttribute('aria-pressed', 'true')
  expect(await overflow()).toBe(true)
  await page.screenshot({ mask, fullPage: true, path: testInfo.outputPath('feedback-inbox.png'), animations: 'disabled' })
  const tamil = 'சோதனை கருத்து: சேவை நன்றாக இருந்தது.'
  const tamilRow = queue.getByRole('button', { name: tamil, exact: true }).first()
  await tamilRow.click()
  await expect(detail.getByRole('blockquote')).toHaveText(tamil)
  await expect(tamilRow).toHaveAttribute('aria-pressed', 'true')
  const loadedTamilFont = await page.evaluate(async () =>
    (await document.fonts.load('400 16px "Noto Sans Tamil"', 'சோதனை')).some(font => font.status === 'loaded'))
  expect(loadedTamilFont).toBe(true)
  const fontResources = await page.evaluate(() => performance.getEntriesByType('resource')
    .map(entry => entry.name).filter(name => name.endsWith('.woff2')))
  expect(fontResources.some(name => name.includes('NotoSansTamil-tamil'))).toBe(true)
  expect(fontResources.some(name => /inter-latin-/i.test(name))).toBe(true)
  await queue.getByRole('button', { name: feedbackText }).click()
  await detail.getByRole('button', { name: 'Classify manually' }).click()
  await expect(detail.getByRole('combobox', { name: 'Sentiment', exact: true })).toBeVisible()

  await page.getByRole('main').getByRole('link', { name: 'AI classification review', exact: true }).click()
  const analysis = page.getByRole('region', { name: 'Analysis queue' })
  await expect(analysis.getByRole('tab', { name: /^Queued/ })).toBeVisible()
  const row = analysis.getByRole('listitem').filter({ has: page.locator('[title="' + feedbackReference + '"]') })
  await page.route('**/api/v1/feedback-analysis/' + feedbackReference, async route => {
    const response = await route.fetch()
    const json = await response.json()
    delete json.data.recommendation.confidence
    await route.fulfill({ response, json })
  }, { times: 1 })
  await row.getByRole('button', { name: /^Review feedback / }).click()
  await expect(page.getByRole('heading', { name: 'Review feedback', exact: true })).toBeFocused()
  await expect(page.getByRole('heading', { name: 'Original recommendation' })).toBeVisible()
  expect(await overflow()).toBe(true)
  await expect(page.getByText('Technical details', { exact: true })).toHaveCount(0)
  await page.screenshot({ mask, fullPage: true, path: testInfo.outputPath('feedback-analysis.png'), animations: 'disabled' })
  await page.getByRole('button', { name: 'Accept', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Saved review' })).toBeVisible()
  await page.getByRole('button', { name: 'Revise review' }).click()
  await page.getByRole('combobox', { name: 'Decision' }).selectOption('corrected')
  await page.getByRole('combobox', { name: 'Overall sentiment' }).selectOption('negative')
  await page.getByRole('textbox', { name: 'Reason' }).fill('Synthetic review correction')
  await page.getByRole('button', { name: 'Save correction' }).click()
  await expect(page.getByRole('heading', { name: 'Saved review' })).toBeVisible()
  await page.getByRole('button', { name: 'Back to queue' }).click()
  await analysis.getByRole('tab', { name: /^Reviewed/ }).click()
  await expect(row.getByRole('button', { name: /^Review feedback / })).toBeVisible()

  // Simulate a partial API response without creating another page of fixtures.
  await page.route(/\/api\/v1\/feedback\?/, async route => {
    const response = await route.fetch()
    const json = await response.json()
    json.has_more = new URL(route.request().url()).searchParams.get('page') === '1'
    await route.fulfill({ response, json })
  })
  await page.goto('/feedback-inbox')
  await queue.getByRole('button', { name: 'Next', exact: true }).click()
  await expect(queue.getByText('Page 2', { exact: true })).toBeVisible()
  await expect(queue.locator('.ui-tab-count')).toHaveCount(0)
  await queue.getByRole('button', { name: 'Previous', exact: true }).click()
  await expect(queue.getByText('Page 1', { exact: true })).toBeVisible()

  await page.goto('/feedback-channels')
  const channel = 'Synthetic intake ' + testInfo.project.name
  await page.getByRole('textbox', { name: 'Channel name' }).fill(channel)
  await page.getByRole('combobox', { name: 'Branch', exact: true }).selectOption({ label: 'Synthetic analysis ' + testInfo.project.name })
  await expect(page.getByRole('spinbutton', { name: 'Retention days' })).toHaveAccessibleDescription(/Confirm the period with your privacy owner/)
  await page.getByRole('button', { name: 'Create channel' }).click()
  const directory = page.getByRole('region', { name: 'Channels', exact: true })
  await expect(directory.getByRole('button', { name: channel, exact: true })).toBeVisible()
  await expect(directory.getByRole('button', { name: 'Copy link for ' + channel })).toBeVisible()
  const downloading = page.waitForEvent('download')
  await directory.getByRole('button', { name: 'Download QR for ' + channel }).click()
  expect((await downloading).suggestedFilename()).toBe('feedback-qr.png')
  await expect(page.getByRole('img', { name: 'QR code for this feedback form' })).toBeVisible()
  expect(await overflow()).toBe(true)
  expect(errors).toEqual([])
  await page.getByRole('main').getByRole('button', { name: 'New channel', exact: true }).click()
  await expect(page.getByRole('heading', { name: 'Create channel' })).toBeVisible()
  const draft = page.getByRole('textbox', { name: 'Channel name' })
  await draft.fill('Discard this draft')
  await page.getByRole('button', { name: 'Cancel', exact: true }).click()
  await expect(draft).toHaveValue('')
  await expect(draft).toBeFocused()
  await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }))
  await page.screenshot({ mask, fullPage: true, path: testInfo.outputPath('feedback-channels.png'), animations: 'disabled' })
})
