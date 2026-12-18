<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import type Pusher from 'pusher-js'
import { api, useSession } from '../session'
import type { WorkflowNotice } from '../components/WorkflowNoticeSummary.vue'
import EmptyState from '../components/staff-ui/EmptyState.vue'
import SegmentedTabs from '../components/staff-ui/SegmentedTabs.vue'
import PageHeader from '../components/staff-ui/PageHeader.vue'
import { shortReference, useStaffDate } from '../staff-display'
import { label } from '../casework/types'
import { useWorkflowNotices } from '../workflow-notices'

const formatDate = useStaffDate()
const session = useSession()
const { notices, loaded, error: fetchError, refresh } = useWorkflowNotices()
const updateError = ref('')
const error = computed(() => updateError.value || fetchError.value)
const reading = ref(false)
const expanded = ref(new Set<string>())
const activeTab = ref('unread')
const groupedView = ref(true)
const unread = computed(() => notices.value.filter(notice => notice.read_at === null))
const tabs = computed(() => [
  { id: 'unread', label: 'Unread', count: unread.value.length },
  { id: 'escalations', label: 'Escalations', count: notices.value.filter(notice => notice.template === 'sla_breached').length },
  { id: 'reminders', label: 'Reminders', count: notices.value.filter(notice => notice.template === 'sla_reminder').length },
  { id: 'all', label: 'All', count: notices.value.length },
])
const groups = computed(() => {
  const matching = notices.value.filter(notice => {
    if (activeTab.value === 'unread') return notice.read_at === null
    if (activeTab.value === 'escalations') return notice.template === 'sla_breached'
    if (activeTab.value === 'reminders') return notice.template === 'sla_reminder'
    return true
  })
  const grouped = new Map<string, { id: string; reference: string | null; context: WorkflowNotice; notices: WorkflowNotice[] }>()
  for (const notice of matching) {
    const id = groupedView.value && notice.ticket_reference ? notice.ticket_reference : 'notice-' + notice.id
    let group = grouped.get(id)
    if (!group) {
      group = { id, reference: notice.ticket_reference, context: notice, notices: [] }
      grouped.set(id, group)
    }
    group.notices.push(notice)
  }
  return [...grouped.values()]
})
let client: Pusher | undefined
let active = true

async function markRead(ids: number[]) {
  if (reading.value || !ids.length) return
  reading.value = true
  updateError.value = ''
  let failures = 0
  try {
    for (let offset = 0; offset < ids.length; offset += 5) {
      const results = await Promise.allSettled(ids.slice(offset, offset + 5).map(id => api.put('/api/v1/workflow-notices/' + id)))
      failures += results.filter(result => result.status === 'rejected').length
    }
    await refresh(true)
    if (failures) updateError.value = failures === ids.length ? 'The notices could not be marked as read.' : 'Some notices could not be marked as read.'
  } finally {
    reading.value = false
  }
}

function toggleGroup(id: string) {
  if (expanded.value.has(id)) expanded.value.delete(id)
  else expanded.value.add(id)
}

async function subscribe() {
  const staff = session.staff
  if (!staff?.realtime) return
  const { default: Realtime } = await import('pusher-js')
  if (!active) return
  const secure = window.location.protocol === 'https:'
  client = new Realtime(staff.realtime.key, {
    cluster: 'mt1',
    wsHost: window.location.hostname,
    wsPort: staff.realtime.port,
    wssPort: staff.realtime.port,
    forceTLS: secure,
    enabledTransports: ['ws', 'wss'],
    disableStats: true,
    channelAuthorization: {
      customHandler: (params, callback) => {
        api.post('/broadcasting/auth', params)
          .then(response => callback(null, response.data))
          .catch(() => callback(new Error('Notice subscription could not be authorised.'), null))
      },
    },
  })
  client.subscribe('private-staff.notices.' + staff.id).bind('notices.changed', () => refresh())
}

onMounted(() => {
  void refresh()
  void subscribe().catch(() => { client?.disconnect() })
})
onUnmounted(() => {
  active = false
  client?.disconnect()
})
</script>

<template>
  <PageHeader title="Workflow notices" description="Escalations and reminders, grouped by ticket.">
    <template #actions>
      <div class="view-switch" role="group" aria-label="Notice layout">
        <button type="button" :aria-pressed="!groupedView" @click="groupedView = false">List</button>
        <button type="button" :aria-pressed="groupedView" @click="groupedView = true">By ticket</button>
      </div>
      <button type="button" class="secondary" :disabled="!unread.length || reading" @click="markRead(unread.map(notice => notice.id))">Mark all as read</button>
    </template>
  </PageHeader>
  <section class="staff-casework-stack" aria-label="Recent workflow notices">
    <p v-if="error" class="ui-feedback-error" role="alert">{{ error }}</p>
    <SegmentedTabs variant="underline" v-model="activeTab" :tabs="tabs" label="Notice filters">
      <div v-if="!loaded && !error" role="status"><span class="sr-only">Loading notices…</span><span class="staff-skeleton" aria-hidden="true"></span></div>
      <EmptyState v-else-if="!error && loaded && !groups.length" title="No workflow notices." description="Updates about your tickets will appear here." icon="bell" />
      <div v-else class="staff-casework-stack">
        <section v-for="group in groups" :key="group.id" class="ui-card staff-notice-group">
          <header v-if="group.reference && groupedView" class="staff-notice-context">
            <div class="notice-group-heading">
              <h2>{{ group.context.ticket?.title ?? 'Ticket' }}</h2>
              <RouterLink :to="{ path: '/casework', query: { ticket: group.reference } }">Open ticket →</RouterLink>
            </div>
            <div class="ui-actions">
              <RouterLink :to="{ path: '/casework', query: { ticket: group.reference } }" :title="group.reference">
                {{ shortReference('TKT', group.reference) }}
              </RouterLink>
              <span v-if="group.context.ticket">{{ group.context.ticket.department }} · {{ label(group.context.ticket.status) }}</span>
              <RouterLink v-if="group.context.feedback" :to="{ path: '/feedback-inbox', query: { record: group.context.feedback.reference } }" :title="group.context.feedback.reference">
                {{ shortReference('FB', group.context.feedback.reference) }}
              </RouterLink>
            </div>
            <div v-if="group.context.ticket" class="staff-record-meta">
              Pending with {{ group.context.ticket.pending_with ?? (group.context.ticket.status === 'resolved' ? 'Ticket resolved' : 'Unassigned') }}
              <template v-if="group.context.case"> · <RouterLink :to="{ path: '/casework', query: { case: group.context.case.reference } }">{{ group.context.case.title }}</RouterLink></template>
            </div>
          </header>
          <ul class="record-list">
            <li v-for="notice in (expanded.has(group.id) ? group.notices : group.notices.slice(0, 3))" :key="notice.id" class="staff-notice-line">
              <span v-if="!groupedView && notice.ticket">{{ notice.ticket.title }}</span>
              <strong>{{ notice.sla ? label(notice.sla.milestone) : label(notice.template) }}<template v-if="notice.sla?.level"> · Level {{ notice.sla.level }}</template></strong>
              <span>{{ notice.template === 'sla_breached' ? 'Deadline breached' : notice.message }}</span>
              <time :datetime="notice.created_at">{{ formatDate(notice.created_at) }}</time>
              <RouterLink v-if="notice.ticket_reference" :to="{ path: '/casework', query: { ticket: notice.ticket_reference, section: notice.template.startsWith('sla_') ? 'deadlines' : undefined } }">{{ notice.template.startsWith('sla_') ? 'Open deadlines' : 'Open ticket' }}</RouterLink>
              <RouterLink v-else-if="notice.template === 'recognition_approved'" to="/recognition">Open recognition</RouterLink>
              <RouterLink v-else-if="notice.template === 'scheduled_report' && session.staff?.features.scheduled_reports" to="/scheduled-reports">Open scheduled reports</RouterLink>
              <span v-if="notice.read_at">Read</span>
              <button v-else type="button" class="secondary" :disabled="reading" @click="markRead([notice.id])">Mark as read</button>
            </li>
          </ul>
          <button v-if="group.notices.length > 3" type="button" class="secondary" :aria-expanded="expanded.has(group.id)" @click="toggleGroup(group.id)">
            {{ expanded.has(group.id) ? 'Show fewer notices' : 'Show all notices for this ticket' }}
          </button>
        </section>
      </div>
    </SegmentedTabs>
  </section>
</template>


<style scoped>
.staff-notice-group > .staff-notice-context { display: grid; gap: .25rem; padding-block-end: .75rem; }
.staff-notice-context h2 { margin: 0; }
.notice-group-heading { display: flex; align-items: baseline; justify-content: space-between; flex-wrap: wrap; gap: .5rem; }
.staff-notice-line:has(time) time { color: var(--muted); font-size: .875rem; font-variant-numeric: tabular-nums; }
.staff-notice-line > button { justify-self: start; }
.record-list > .staff-notice-line {
  display: grid;
  grid-template-columns: minmax(9rem, 1fr) minmax(8rem, 1fr) auto auto auto;
  align-items: center;
  gap: .75rem;
}
@media (max-width: 64rem) {
  .record-list > .staff-notice-line { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
