export type DeadlineTimer = { state: string; due_at: string | null }

export function earliestDeadline(timers: DeadlineTimer[]) {
  let earliest: string | null = null
  for (const { state, due_at } of timers) {
    if (state !== 'running' || !due_at || !Number.isFinite(Date.parse(due_at))) continue
    if (!earliest || Date.parse(due_at) < Date.parse(earliest)) earliest = due_at
  }
  return earliest
}

export function deadlineState(due: string | null | undefined, now: number) {
  if (!due) return null
  const remaining = Date.parse(due) - now
  if (!Number.isFinite(remaining)) return null
  if (remaining <= 0) return 'overdue'
  return remaining <= 3_600_000 ? 'due-soon' : 'scheduled'
}
