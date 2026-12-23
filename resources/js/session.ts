import axios from 'axios'
import { defineStore } from 'pinia'

export const api = axios.create({
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  withXSRFToken: true,
})

export type EditionFeatures = {
  report_builder: boolean
  report_comparisons: boolean
  scheduled_reports: boolean
  management_assistant: boolean
  managed_connections: boolean
  enterprise_sso: boolean
}

export type Staff = { id: number; realtime: { key: string; port: number } | null; name: string; email: string; administrator: boolean; features: EditionFeatures; mfaEnabled: boolean; canManageOrganisation: boolean; canViewReports: boolean; canViewCapa: boolean; verified: boolean; preferred_locale: string; email_notifications: boolean; branches?: { id: number; name: string; active: boolean }[]; branding: { timezone?: string; display_name: string | null; accent_colour: string | null; logo: string | null; font: string | null } }

export async function fetchStaff(signal?: AbortSignal) {
  const { data } = await api.get<{ data: Staff }>('/api/v1/staff/me', { signal, params: { navigation: 1 } })
  return data.data
}

export const useSession = defineStore('session', {
  state: () => ({ staff: null as Staff | null }),
  actions: {
    async load(signal?: AbortSignal, prepared?: Promise<Staff>) {
      const staff = await (prepared ?? fetchStaff(signal))
      if (!signal?.aborted) this.staff = staff
    },
    async signOut() {
      await api.post('/logout')
      this.staff = null
    },
  },
})

export function errorMessage(error: unknown, fallback: string): string {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 429) return 'Too many attempts. Wait a minute and try again.'
    if (error.response?.status === 422) return error.response.data?.message || fallback
  }
  return fallback
}
