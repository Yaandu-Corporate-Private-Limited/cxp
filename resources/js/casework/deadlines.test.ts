import { describe, expect, it } from 'vitest'
import { deadlineState, earliestDeadline } from './deadlines'

describe('ticket deadline queues', () => {
  const now = Date.parse('2026-01-01T00:00:00Z')
  it.each([
    [-1, 'overdue'], [0, 'overdue'], [1, 'due-soon'], [3_600_000, 'due-soon'], [3_600_001, 'scheduled'],
  ] as const)('classifies a timer offset by %i milliseconds', (offset, state) => {
    expect(deadlineState(new Date(now + offset).toISOString(), now)).toBe(state)
  })

  it('uses only valid running timers and compares instants across offsets', () => {
    const ignored = [
      { state: 'paused', due_at: '2025-12-31T23:59:00Z' },
      { state: 'running', due_at: null },
      { state: 'running', due_at: 'invalid' },
    ]
    expect(deadlineState(earliestDeadline(ignored), now)).toBeNull()
    expect(earliestDeadline([...ignored,
      { state: 'running', due_at: '2026-01-01T01:00:00Z' },
      { state: 'running', due_at: '2026-01-01T05:45:00+05:30' },
    ])).toBe('2026-01-01T05:45:00+05:30')
  })
})
