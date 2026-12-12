import { inject, type InjectionKey, type Ref } from 'vue'
import type { Tone } from './components/staff-ui/types'

export const staffTimezone: InjectionKey<Readonly<Ref<string | undefined>>> = Symbol('staff timezone')

export function staffDate(value: string, timeZone: string, now = new Date()) {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  const year = new Intl.DateTimeFormat('en-GB', { timeZone, year: 'numeric' })
  const day = new Intl.DateTimeFormat('en-GB', {
    timeZone, day: 'numeric', month: 'short', year: year.format(date) !== year.format(now) ? 'numeric' : undefined,
  }).format(date)
  const time = new Intl.DateTimeFormat('en-GB', {
    timeZone, hour: 'numeric', minute: '2-digit', hour12: true,
  }).format(date).replace(/\s+/g, ' ').toLowerCase()
  return day + ', ' + time
}

export function useStaffDate() {
  const timezone = inject(staffTimezone, undefined)
  const browserZone = Intl.DateTimeFormat().resolvedOptions().timeZone
  return (value: string) => {
    const zone = timezone?.value ?? browserZone
    const formatted = staffDate(value, zone)
    return formatted ? formatted + ' (' + zone + ')' : ''
  }
}

export function shortReference(kind: 'FB' | 'TKT', reference: string) {
  return kind + '-' + reference.slice(-6)
}

export function priorityTone(priority: string): Tone {
  return priority === 'urgent' ? 'danger' : priority === 'high' ? 'warning' : 'neutral'
}

export function feedbackSourceIcon(source: string) {
  return ({ qr: 'qr', manual: 'pen', webhook: 'gear', widget: 'inbox' } as Record<string, string>)[source] ?? 'inbox'
}
