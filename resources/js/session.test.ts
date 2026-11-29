import { AxiosError } from 'axios'
import { describe, expect, it } from 'vitest'
import { errorMessage } from './session'

describe('staff request errors', () => {
  it('uses safe fallback wording for unknown errors', () => {
    expect(errorMessage(new Error('internal details'), 'Try again.')).toBe('Try again.')
  })

  it('explains login throttling without server details', () => {
    const error = new AxiosError()
    Object.assign(error, { response: { status: 429 } })
    expect(errorMessage(error, 'Try again.')).toContain('Too many attempts')
  })
})
