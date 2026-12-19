<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { api } from '../session'
import { label } from '../casework/types'
import { feedbackSourceIcon, metricShare, priorityTone, shortReference, useStaffDate } from '../staff-display'
import Icon from './Icon.vue'
import { useWorkflowNotices } from '../workflow-notices'
import { type Tone } from './staff-ui/types'
import Avatar from './staff-ui/Avatar.vue'
import Card from './staff-ui/Card.vue'
import CardHeader from './staff-ui/CardHeader.vue'
import DataTable from './staff-ui/DataTable.vue'
import EmptyState from './staff-ui/EmptyState.vue'
import KpiCard from './staff-ui/KpiCard.vue'
import ListRow from './staff-ui/ListRow.vue'
import PageHeader from './staff-ui/PageHeader.vue'
import Ring from './staff-ui/Ring.vue'
import StatusBadge from './staff-ui/StatusBadge.vue'

const props = defineProps<{ name: string; mobile: boolean; branch?: string; branchId?: number; canViewReports: boolean }>()
type Metric = { key: string; label: string; count: number }
type WorkCase = { reference: string; title: string; priority: string }
type Feedback = { reference: string; preview: string; priority: string; source: string; created_at: string }
type TicketBrief = { branch_id: number; title: string; assignee: string | null; can_assign: boolean; status: string }
type Timer = { state: string; due_at: string | null; escalation_level: number }
type Deadline = { reference: string; title: string; department: string; assignee: string | null; canAssign: boolean; level: number; milestones: number }

const scope = { branch_id: props.branchId }
const noticeFeed = useWorkflowNotices()
const formatDate = useStaffDate()
const feedback = ref<Feedback[]>()
const assignedCount = ref<string>()
const cases = ref<WorkCase[]>()
const deadlines = ref<Deadline[]>()
const metrics = ref<Metric[]>()
const period = ref<{ from: string; to: string }>()
const canIntake = ref(false)
const canCreate = ref(false)
const errors = ref<string[]>([])
const cards: readonly { key: string; icon: string; tone: Tone; action: string }[] = [
  { key: 'feedback_new', icon: 'inbox', tone: 'accent', action: 'Triage' },
  { key: 'tickets_overdue', icon: 'alert', tone: 'danger', action: 'Review' },
  { key: 'tickets_unassigned', icon: 'user', tone: 'warning', action: 'Assign' },
  { key: 'cases_open', icon: 'folder', tone: 'success', action: 'Open' },
]
const columns = [{ key: 'ticket', label: 'Ticket' }, { key: 'deadline', label: 'Deadline' }, { key: 'assignee', label: 'Assignee' }, { key: 'action', label: 'Action' }]
const greeting = computed(() => {
  const hour = new Date().getHours()
  if (hour < 12) return 'Good morning'
  if (hour < 18) return 'Good afternoon'
  return 'Good evening'
})
const currentDate = computed(() => formatDate(new Date().toISOString()).split(',')[0])
const availableCards = computed(() => cards.flatMap(card => {
  const metric = metrics.value?.find(item => item.key === card.key)
  return metric ? [{ ...card, ...metric }] : []
}))
const ticketReports = computed(() => availableCards.value.filter(card => card.key.startsWith('tickets_')))
const dashboardCards = computed(() => props.mobile
  ? availableCards.value.filter(card => !ticketReports.value.includes(card))
  : availableCards.value)
const onTime = computed(() => {
  const open = metrics.value?.find(item => item.key === 'tickets_open')?.count
  const overdue = metrics.value?.find(item => item.key === 'tickets_overdue')?.count
  const share = metricShare(overdue, open)
  return share && { count: share.total - share.count, open: share.total }
})
const isAssignable = (status: string) => ['open', 'acknowledged', 'in_progress', 'action_in_progress'].includes(status)

async function deadlineCandidates() {
  if (props.canViewReports) {
    try {
      const { data } = await api.get<{ data: { reference: string; department: string; destination: unknown }[] }>('/api/v1/reports/tickets_overdue', { params: scope })
      return [...new Map(data.data.filter(row => row.destination).map(row => [row.reference, row])).values()]
    } catch {
      // Direct ticket and SLA access is still available for candidates from notices.
    }
  }
  await noticeFeed.refresh()
  if (noticeFeed.error.value) throw new Error(noticeFeed.error.value)
  const candidates = new Map<string, { reference: string; department: string; level: number }>()
  for (const notice of noticeFeed.notices.value) {
    const reference = notice.ticket_reference
    if (!reference || !notice.ticket || !notice.sla?.level || notice.ticket.status === 'resolved') continue
    if ((candidates.get(reference)?.level ?? 0) < notice.sla.level) {
      candidates.set(reference, { reference, department: notice.ticket.department, level: notice.sla.level })
    }
  }
  return [...candidates.values()].sort((a, b) => b.level - a.level)
}

async function loadDeadlines() {
  const candidates = await deadlineCandidates()
  const visible: Deadline[] = []
  for (let start = 0; start < candidates.length && visible.length < 4; start += 4) {
    const rows = await Promise.allSettled(candidates.slice(start, start + 4).map(async ({ reference, department }) => {
      const [{ data: detail }, { data: workflow }] = await Promise.all([
        api.get<{ data: TicketBrief }>('/api/v1/tickets/' + reference),
        api.get<{ timers: Timer[] }>('/api/v1/tickets/' + reference + '/sla'),
      ])
      const breached = workflow.timers.filter(timer => timer.state === 'running' && timer.due_at && Date.parse(timer.due_at) <= Date.now())
      const ticket = detail.data
      if ((props.branchId && ticket.branch_id !== props.branchId) || !breached.length || ticket.status === 'resolved') return null
      return {
        reference, title: ticket.title, department, assignee: ticket.assignee,
        canAssign: ticket.can_assign && !ticket.assignee && isAssignable(ticket.status),
        level: Math.max(...breached.map(timer => timer.escalation_level)), milestones: breached.length,
      }
    }))
    if (rows.some(row => row.status === 'rejected')) errors.value.push('deadline-details')
    for (const row of rows) if (row.status === 'fulfilled' && row.value) visible.push(row.value)
  }
  deadlines.value = visible.slice(0, 4)
    .sort((a, b) => b.level - a.level || b.milestones - a.milestones)
}

watch(() => props.mobile, mobile => {
  if (mobile && assignedCount.value === undefined) {
    void api.get<{ data: unknown[]; has_more: boolean }>('/api/v1/tickets', { params: { ...scope, mine: 1, active: 1 } })
      .then(({ data }) => { assignedCount.value = String(data.data.length) + (data.has_more ? '+' : '') })
      .catch(() => { /* Keep the ticket link available without a count. */ })
  }
}, { immediate: true })

onMounted(() => {
  void api.get<{ data: Feedback[]; intake_branches: number[] }>('/api/v1/feedback', { params: scope })
    .then(({ data }) => { feedback.value = data.data.slice(0, 4); canIntake.value = data.intake_branches.length > 0 })
    .catch(() => errors.value.push('feedback'))
  void api.get<{ data: WorkCase[]; create_branches: number[] }>('/api/v1/cases', { params: { ...scope, mine: 1, status: 'open' } })
    .then(({ data }) => { cases.value = data.data.slice(0, 4); canCreate.value = data.create_branches.length > 0 })
    .catch(() => errors.value.push('cases'))
  void loadDeadlines().catch(() => errors.value.push('deadlines'))
  if (props.canViewReports) void api.get<{ filters: { from: string; to: string }; metrics: Metric[] }>('/api/v1/reports', { params: scope })
    .then(({ data }) => { period.value = data.filters; metrics.value = data.metrics })
    .catch(() => errors.value.push('reports'))
})
</script>

<template>
  <div class="staff-workday">
    <PageHeader context="Staff workspace" :title="greeting + ', ' + name.split(' ')[0]" :description="[currentDate, branch].filter(Boolean).join(' · ')">
      <template #actions>
        <RouterLink v-if="canCreate" class="ui-button ui-button--secondary" :to="{ path: '/casework', query: { view: 'cases', create: '1' } }"><Icon name="plus" />Create case</RouterLink>
        <RouterLink v-if="canIntake" class="ui-button ui-button--primary" :to="{ path: '/feedback-inbox', query: { record_new: '1' } }"><Icon name="plus" />Record feedback</RouterLink>
      </template>
    </PageHeader>

    <p v-if="errors.includes('reports')" role="alert">Performance could not be loaded.</p>
    <div v-else-if="canViewReports && !metrics" class="staff-kpi-grid" role="status">
      <span class="sr-only">Loading performance…</span><span v-for="index in 4" :key="index" class="staff-skeleton" aria-hidden="true"></span>
    </div>
    <ul v-else-if="dashboardCards.length" class="staff-kpi-grid" aria-label="Performance snapshot">
      <li v-for="card in dashboardCards" :key="card.key">
        <KpiCard :title="card.label" :value="card.count" :icon="card.icon" :tone="card.tone">
          <template v-if="card.key === 'tickets_overdue' && onTime" #bar>
            <progress class="staff-kpi-progress" :value="card.count" :max="onTime.open" aria-label="Open tickets with breached deadlines"></progress>
          </template>
          <template v-if="card.key === 'tickets_overdue' && onTime" #footer>
            <span>{{ card.count }} of {{ onTime.open }} open tickets</span>
          </template>
          <template #action>
            <RouterLink v-if="card.key === 'feedback_new'" :to="{ path: '/feedback-inbox', query: { status: 'new' } }" aria-label="New feedback awaiting triage">{{ card.action }} →</RouterLink>
            <RouterLink v-else :to="{ path: '/reports', query: { ...period, metric: card.key } }">{{ card.action }} →</RouterLink>
          </template>
        </KpiCard>
      </li>
    </ul>

    <section v-if="mobile" class="ui-card mobile-assigned">
      <h2>Tickets assigned to me</h2>
      <strong v-if="assignedCount">{{ assignedCount }}</strong>
      <RouterLink class="ui-button ui-button--primary" :to="{ path: '/casework', query: { view: 'tickets', mine: '1', active: '1' } }">Open my tickets</RouterLink>
      <RouterLink v-for="report in ticketReports" :key="report.key"
        :to="{ path: '/reports', query: { ...period, metric: report.key } }">
        {{ report.label }} ({{ report.count }}) →
      </RouterLink>
    </section>
    <div class="staff-workday-grid">
      <div class="staff-b3-stack">
        <Card aria-label="Escalations and updates">
          <CardHeader title="Needs action">
            <template #actions><RouterLink to="/workflow-notices">All workflow notices →</RouterLink></template>
          </CardHeader>
          <DataTable label="Tickets with breached deadlines" :columns="columns" :rows="deadlines ?? []" :row-key="row => row.reference"
            :row-label="row => row.title" :loading="!deadlines && !errors.includes('deadlines')"
            :error="errors.includes('deadlines') ? 'Notices could not be loaded.' : undefined">
            <template #loading><span class="sr-only">Loading notices…</span><span class="staff-skeleton" aria-hidden="true"></span></template>
            <template #empty><EmptyState title="No breached tickets to display" icon="check" /></template>
            <template #cell="{ row, column }">
              <template v-if="column.key === 'ticket'">
                <RouterLink :to="{ path: '/casework', query: { ticket: row.reference, section: 'deadlines' } }">{{ row.title }}</RouterLink>
                <small class="staff-record-meta"><span :title="row.reference">{{ shortReference('TKT', row.reference) }}</span> · {{ row.department }}</small>
              </template>
              <template v-else-if="column.key === 'deadline'">
                <StatusBadge :label="row.level ? 'Overdue · Level ' + row.level : 'Overdue'" tone="danger" />
                <small class="staff-record-meta">{{ row.milestones }} {{ row.milestones === 1 ? 'milestone' : 'milestones' }} breached</small>
              </template>
              <span v-else-if="column.key === 'assignee'" class="staff-assignment"><Avatar :name="row.assignee" /> {{ row.assignee ?? 'Unassigned' }}</span>
              <RouterLink v-else-if="row.canAssign" class="ui-button ui-button--primary" :to="{ path: '/casework', query: { ticket: row.reference, section: 'assignment' } }">Assign</RouterLink>
            </template>
          </DataTable>
          <p v-if="errors.includes('deadline-details')" role="alert">Some ticket deadlines could not be loaded.</p>
          <footer class="staff-workday-footer">
            <RouterLink :to="{ path: '/casework', query: { view: 'tickets', mine: '1', active: '1' } }">View my tickets →</RouterLink>
          </footer>
        </Card>
        <Card aria-label="My cases">
          <CardHeader title="My cases"><template #actions><RouterLink :to="{ path: '/casework', query: { view: 'cases', mine: '1', status: 'open' } }">View my cases →</RouterLink></template></CardHeader>
          <p v-if="errors.includes('cases')" role="alert">Cases could not be loaded.</p>
          <div v-else-if="!cases" role="status"><span class="sr-only">Loading cases…</span><span class="staff-skeleton"></span></div>
          <EmptyState v-else-if="!cases.length" title="No open cases owned by you." icon="folder" />
          <ul v-else>
            <ListRow v-for="item in cases" :key="item.reference">
              <RouterLink :to="{ path: '/casework', query: { case: item.reference } }">{{ item.title }}</RouterLink>
              <template #trailing><StatusBadge :label="label(item.priority)" :tone="priorityTone(item.priority)" /></template>
            </ListRow>
          </ul>
        </Card>
      </div>

      <aside class="staff-b3-stack" aria-label="Workspace highlights">
        <Card v-if="onTime" class="staff-on-time">
          <Ring label="Tickets on time" :value="onTime.count" :max="onTime.open" :tone="onTime.count === onTime.open ? 'success' : 'danger'" />
          <div><h2>Tickets on time</h2><p>{{ onTime.count }} of {{ onTime.open }} open tickets without a breached deadline in this reporting period.</p></div>
        </Card>
        <Card aria-label="Latest feedback">
          <CardHeader title="Latest feedback"><template #actions><RouterLink to="/feedback-inbox">Inbox →</RouterLink></template></CardHeader>
          <p v-if="errors.includes('feedback')" role="alert">Feedback could not be loaded.</p>
          <div v-else-if="!feedback" role="status"><span class="sr-only">Loading feedback…</span><span class="staff-skeleton"></span></div>
          <EmptyState v-else-if="!feedback.length" title="No feedback available" icon="inbox" />
          <ul v-else>
            <ListRow v-for="item in feedback" :key="item.reference">
              <template #leading><span class="ui-icon-tile"><Icon :name="feedbackSourceIcon(item.source)" /></span></template>
              <RouterLink class="staff-two-lines" :to="{ path: '/feedback-inbox', query: { record: item.reference } }">{{ item.preview }}</RouterLink>
              <small class="staff-record-meta"><StatusBadge :label="label(item.priority)" :tone="priorityTone(item.priority)" /> <time v-if="formatDate(item.created_at)" :datetime="item.created_at">{{ formatDate(item.created_at) }}</time></small>
            </ListRow>
          </ul>
        </Card>
      </aside>
    </div>
  </div>
</template>
