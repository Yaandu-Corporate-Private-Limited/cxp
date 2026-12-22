<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import type Pusher from 'pusher-js'
import { api, useSession } from '../session'
import type { WorkflowNotice } from '../components/WorkflowNoticeSummary.vue'
import Icon from '../components/Icon.vue'
import EmptyState from '../components/staff-ui/EmptyState.vue'
import SegmentedTabs from '../components/staff-ui/SegmentedTabs.vue'
import PageHeader from '../components/staff-ui/PageHeader.vue'
import { shortReference, useStaffDate } from '../staff-display'
import { label } from '../casework/types'
import { useWorkflowNotices } from '../workflow-notices'

const formatDate = useStaffDate()
const session = useSession()
const { page, hasMore, paging, notices, loaded, error, refresh, reading, markRead } = useWorkflowNotices()
const feed = ref<HTMLElement>()
async function readNotices(ids: number[]) {
  const previous = document.activeElement
  await markRead(ids)
  await nextTick()
  if (!previous?.isConnected || document.activeElement === document.body) {
    feed.value?.querySelector<HTMLElement>('[role="tab"][aria-selected="true"]')?.focus()
  }
}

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
  <PageHeader title="Workflow notices" description="Up to 50 notices per page across permitted branches. Filters apply to this page.">
    <template #actions>
      <div class="view-switch" role="group" aria-label="Notice layout">
        <button type="button" :aria-pressed="!groupedView" @click="groupedView = false">List</button>
        <button type="button" :aria-pressed="groupedView" @click="groupedView = true">By ticket</button>
      </div>
      <button type="button" class="secondary" :disabled="!unread.length || reading" @click="readNotices(unread.map(notice => notice.id))">Mark recent as read</button>
    </template>
  </PageHeader>
  <section ref="feed" class="staff-casework-stack" aria-label="Recent workflow notices">
    <p v-if="error" class="ui-feedback-error" role="alert">{{ error }}</p>
    <SegmentedTabs variant="underline" v-model="activeTab" :tabs="tabs" label="Notice filters">
      <div v-if="!loaded && !error" role="status"><span class="sr-only">Loading notices…</span><span class="staff-skeleton" aria-hidden="true"></span></div>
      <EmptyState v-else-if="!error && loaded && !groups.length" title="No workflow notices." description="Updates about your tickets will appear here." icon="bell" />
      <div v-else :class="groupedView ? 'staff-casework-stack' : 'ui-card notice-list'">
        <section v-for="group in groups" :key="group.id" class="staff-notice-group" :class="{ 'ui-card': groupedView }">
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
              <Icon :name="notice.template === 'sla_breached' ? 'alert' : 'clock'" :class="{ breached: notice.template === 'sla_breached' }" />
              <div class="notice-copy">
                <strong v-if="!groupedView && notice.ticket">{{ notice.ticket.title }} · </strong>
                <strong>{{ notice.sla ? label(notice.sla.milestone) : label(notice.template) }}<template v-if="notice.sla?.level"> · Level {{ notice.sla.level }}</template></strong>
                <small>{{ notice.message }} · <time :datetime="notice.created_at">{{ formatDate(notice.created_at) }}</time></small>
              </div>
              <RouterLink v-if="notice.ticket_reference" :to="{ path: '/casework', query: { ticket: notice.ticket_reference, section: notice.template.startsWith('sla_') ? 'deadlines' : undefined } }">{{ notice.template.startsWith('sla_') ? 'Open deadlines' : 'Open ticket' }}</RouterLink>
              <RouterLink v-else-if="notice.template === 'recognition_approved'" to="/recognition">Open recognition</RouterLink>
              <RouterLink v-else-if="notice.template === 'scheduled_report' && session.staff?.features.scheduled_reports" to="/scheduled-reports">Open scheduled reports</RouterLink>
              <span v-if="notice.read_at">Read</span>
              <button v-else type="button" class="secondary" :disabled="reading" @click="readNotices([notice.id])">Mark as read</button>
            </li>
          </ul>
          <button v-if="group.notices.length > 3" type="button" class="text-button" :aria-expanded="expanded.has(group.id)" @click="toggleGroup(group.id)">
            {{ expanded.has(group.id) ? 'Show fewer notices' : 'Show all notices for this ticket' }}
          </button>
        </section>
      </div>
    </SegmentedTabs>
    <nav v-if="page > 1 || hasMore" class="button-row" aria-label="Workflow notice pages">
      <button class="secondary" :disabled="paging || reading || page === 1" @click="refresh(true, page - 1)">Previous</button>
      <span role="status">Page {{ page }}</span>
      <button class="secondary" :disabled="paging || reading || !hasMore" @click="refresh(true, page + 1)">Next</button>
    </nav>
  </section>
</template>


<style scoped>
.staff-notice-group > .staff-notice-context { display: grid; grid-template-columns: minmax(0, 1fr); gap: .25rem; padding-block-end: .5rem; }
.notice-list .staff-notice-group + .staff-notice-group { border-top: 1px solid var(--staff-border); }
.staff-notice-group > .text-button { padding-block: 10px; }
.notice-group-heading { width: 100%; }
@media (min-width: 901px) {
  .staff-notice-group > .staff-notice-context { display: flex; align-items: center; gap: .5rem; }
  .notice-group-heading { display: contents; }
  .notice-group-heading > a { order: 2; margin-left: auto; }
  .staff-notice-context .staff-record-meta { flex-basis: 100%; order: 3; }
}
.staff-notice-context h2 { margin: 0; }
@media (max-width: 900px) { .notice-group-heading { display: flex; align-items: baseline; justify-content: space-between; flex-wrap: wrap; gap: .5rem; } }
.notice-copy { min-width: 0; overflow-wrap: anywhere; }
.notice-copy small { display: block; color: var(--staff-muted); margin-top: 4px; }
.staff-notice-line > svg { color: var(--staff-warning); background: var(--staff-warning-soft); border-radius: 8px; padding: 6px; width: 30px; height: 30px; }
.staff-notice-line > svg.breached { color: var(--staff-danger); background: var(--staff-danger-soft); }
.record-list > .staff-notice-line { display: grid; grid-template-columns: auto minmax(0, 1fr) auto auto; align-items: center; gap: .75rem; }
@media (max-width: 900px) {
  .record-list > .staff-notice-line { grid-template-columns: auto minmax(0, 1fr) auto; }
  .notice-copy { grid-column: 2 / -1; }
  .staff-notice-line > a { grid-column: 2; }
  .staff-notice-line > :last-child { grid-column: 3; }
}
</style>
