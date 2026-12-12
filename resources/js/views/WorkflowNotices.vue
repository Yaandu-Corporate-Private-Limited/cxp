<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import type Pusher from 'pusher-js'
import { api, useSession } from '../session'
import WorkflowNoticeSummary, { type WorkflowNotice } from '../components/WorkflowNoticeSummary.vue'
import EmptyState from '../components/staff-ui/EmptyState.vue'
import SegmentedTabs from '../components/staff-ui/SegmentedTabs.vue'
import PageHeader from '../components/staff-ui/PageHeader.vue'
import { shortReference } from '../staff-display'
import { caseError } from '../casework/types'

const session = useSession()
const notices = ref<WorkflowNotice[]>([])
const error = ref('')
const loaded = ref(false)
const reading = ref(false)
const expanded = ref(new Set<string>())
const activeTab = ref('unread')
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
  const grouped = new Map<string, { id: string; reference: string | null; title?: string; notices: WorkflowNotice[] }>()
  for (const notice of matching) {
    const id = notice.ticket_reference ?? 'notice-' + notice.id
    let group = grouped.get(id)
    if (!group) {
      group = { id, reference: notice.ticket_reference, title: notice.ticket?.title, notices: [] }
      grouped.set(id, group)
    }
    group.notices.push(notice)
  }
  return [...grouped.values()]
})
let loadRequest = 0
let client: Pusher | undefined
let poll: number | undefined
let active = true

async function load() {
  const request = ++loadRequest
  try {
    const { data } = await api.get<{ data: WorkflowNotice[] }>('/api/v1/workflow-notices')
    if (request !== loadRequest || !active) return
    notices.value = data.data
    loaded.value = true
    error.value = ''
  } catch (failure) {
    if (request === loadRequest && active) error.value = caseError(failure, 'Workflow notices could not be loaded.')
  }
}

async function markRead(ids: number[]) {
  if (reading.value || !ids.length) return
  reading.value = true
  let failures = 0
  try {
    for (let offset = 0; offset < ids.length; offset += 5) {
      const results = await Promise.allSettled(ids.slice(offset, offset + 5).map(id => api.put('/api/v1/workflow-notices/' + id)))
      failures += results.filter(result => result.status === 'rejected').length
    }
    window.dispatchEvent(new Event('staff-notices-updated'))
    await load()
    if (failures) error.value = failures === ids.length ? 'The notices could not be marked as read.' : 'Some notices could not be marked as read.'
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
  client.subscribe('private-staff.notices.' + staff.id).bind('notices.changed', load)
}

onMounted(() => {
  void load()
  poll = window.setInterval(load, 25_000)
  void subscribe().catch(() => { client?.disconnect() })
})
onUnmounted(() => {
  active = false
  window.clearInterval(poll)
  client?.disconnect()
})
</script>

<template>
  <PageHeader title="Workflow notices">
    <template #actions>
      <button type="button" class="secondary" :disabled="!unread.length || reading" @click="markRead(unread.map(notice => notice.id))">Mark all as read</button>
    </template>
  </PageHeader>
  <section class="staff-casework-stack" aria-label="Recent workflow notices">
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <SegmentedTabs v-model="activeTab" :tabs="tabs" label="Notice filters">
      <div v-if="!loaded && !error" role="status"><span class="sr-only">Loading notices…</span><span class="staff-skeleton" aria-hidden="true"></span></div>
      <EmptyState v-else-if="loaded && !groups.length" title="No workflow notices." icon="bell" />
      <div v-else class="staff-casework-stack">
        <section v-for="group in groups" :key="group.id" class="ui-card staff-notice-group">
          <header v-if="group.reference" class="ui-card-header">
            <h2>{{ group.title }}</h2>
            <RouterLink :to="{ path: '/casework', query: { ticket: group.reference } }" :title="group.reference">
              {{ shortReference('TKT', group.reference) }}
            </RouterLink>
          </header>
          <ul class="record-list">
            <li v-for="notice in (expanded.has(group.id) ? group.notices : group.notices.slice(0, 3))" :key="notice.id" class="notice-row">
              <WorkflowNoticeSummary :notice="notice" />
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
