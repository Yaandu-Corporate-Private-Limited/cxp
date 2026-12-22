import axios from 'axios'
import { errorMessage } from '../session'

export type Option = { id: number; name: string }
export type Department = Option & { branch_id: number; active: boolean }
export type Category = { id: number; department_id: number; category: string }
export type TicketInput = {
  title: string; department_id: number | null; category_id: number | null; priority: string
  mandatory: boolean; assignment: string; assignee_id: number | null; source_aspect_index?: number | null
}
export type TicketRow = {
  can_assign?: boolean
  reference: string; title: string; status: string; priority: string; branch_id: number; department_id: number
  department: string; assignee: string | null; assignee_id: number | null
}
export type Activity = { id: number; action: string; actor: string; occurred_at: string; detail: Record<string, string | number | null> }

export const priorities = ['low', 'normal', 'high', 'urgent']
export const ticketStates = ['open', 'acknowledged', 'in_progress', 'action_in_progress', 'pending_verification', 'resolved']

export function label(value: string) {
  return value.replaceAll('_', ' ').replace(/^./, first => first.toUpperCase())
}

export function newTicket(): TicketInput {
  return { title: '', department_id: null, category_id: null, priority: 'normal', mandatory: true, assignment: 'automatic', assignee_id: null }
}

export function caseError(failure: unknown, fallback: string) {
  if (axios.isAxiosError(failure) && [403, 409, 503].includes(failure.response?.status ?? 0)) {
    return failure.response?.data?.message || fallback
  }
  return errorMessage(failure, fallback)
}
