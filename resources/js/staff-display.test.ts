import { describe, expect, it } from 'vitest'
import { metricShare, shortReference, staffDate, staffCount } from './staff-display'

describe('staff display formatting', () => {
  it('formats a timestamp in the organisation timezone', () => {
    expect(staffDate('2026-12-07T17:10:00Z', 'Asia/Kolkata', new Date('2026-12-08T12:00:00Z'))).toBe('7 Dec, 10:40 pm')
  })

  it('uses the organisation year boundary and suppresses invalid timestamps', () => {
    const now = new Date('2026-12-31T20:00:00Z')
    expect(staffDate('2026-12-31T17:10:00Z', 'Asia/Kolkata', now)).toBe('31 Dec 2026, 10:40 pm')
    expect(staffDate('invalid', 'Asia/Kolkata', now)).toBe('')
  })

  it('derives display-only references from the final six characters', () => {
    const reference = '01JH8NABXYXEZS1234567ABCDZ'
    expect(shortReference('FB', reference)).toBe('FB-7ABCDZ')
    expect(shortReference('TKT', reference)).toBe('TKT-7ABCDZ')
  })
})

it('keeps zero and groups staff counts using Indian number formatting', () => {
  expect(staffCount(0)).toBe('0')
  expect(staffCount(123456)).toBe('1,23,456')
})

it('omits unavailable or inconsistent ratios but keeps a genuine zero numerator', () => {
  expect(metricShare(0, 0)).toBeUndefined()
  expect(metricShare(1, null)).toBeUndefined()
  expect(metricShare(undefined, 3)).toBeUndefined()
  expect(metricShare(4, 3)).toBeUndefined()
  expect(metricShare(0, 3)).toEqual({ count: 0, total: 3 })
})
