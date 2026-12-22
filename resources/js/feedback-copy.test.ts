import { expect, it } from 'vitest'
import { feedbackCopy, translated } from './feedback-copy'

it('provides nonempty Tamil text for every English feedback key', () => {
  expect(Object.keys(feedbackCopy.ta).sort()).toEqual(Object.keys(feedbackCopy.en).sort())
  for (const value of Object.values(feedbackCopy.ta)) expect(value).toMatch(/[\u0B80-\u0BFF]/)
})

it('falls back when configured labels or options are missing or blank', () => {
  expect(translated({ en: 'Branch', ta: 'கிளை' }, 'ta')).toBe('கிளை')
  expect(translated({ en: 'Branch', ta: '  ' }, 'ta')).toBe('Branch')
  expect(translated({ en: 'Branch' }, 'ta')).toBe('Branch')
  expect(translated({ ta: 'கிளை' }, 'en')).toBe('கிளை')
})
