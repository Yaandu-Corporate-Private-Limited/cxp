<script setup lang="ts">
import Button from '../components/staff-ui/Button.vue'
import ActionDialog from '../components/ActionDialog.vue'
import { isAxiosError } from 'axios'
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../session'
import { priorityTone, shortReference, useStaffDate } from '../staff-display'
import Avatar from '../components/staff-ui/Avatar.vue'
import DataTable from '../components/staff-ui/DataTable.vue'
import EmptyState from '../components/staff-ui/EmptyState.vue'
import ProgressBar from '../components/staff-ui/ProgressBar.vue'
import SegmentedTabs from '../components/staff-ui/SegmentedTabs.vue'
import StatusBadge from '../components/staff-ui/StatusBadge.vue'
import ActivityList from '../casework/ActivityList.vue'
import CaseResponses from '../casework/CaseResponses.vue'
import CustomerConversation from '../casework/CustomerConversation.vue'
import FeedbackContext from '../casework/FeedbackContext.vue'
import RoutingDecision from '../casework/RoutingDecision.vue'
import { deadlineState, earliestDeadline, type DeadlineTimer } from '../casework/deadlines'
import TicketDetail from '../casework/TicketDetail.vue'
import TicketFields from '../casework/TicketFields.vue'
import { caseError, label, newTicket, priorities, ticketStates, type Activity, type Category, type Department, type Option, type TicketInput, type TicketRow } from '../casework/types'

type CaseRow = { reference: string; title: string; branch_id: number; status: string; priority: string; owner: string }
type Detail = CaseRow & {
  owner_id: number; feedback_reference: string | null; classification_state: string | null; can_manage: boolean
  routing_decision: 'routed' | 'accepted' | 'rejected' | null
  feedback_context: { reference: string; rating: number | null; message: string } | null
  tickets: (Pick<TicketRow, 'reference' | 'title' | 'status' | 'priority' | 'department'> & { mandatory: boolean; routing_decision: string | null })[]
  activity: Activity[]; recognition: { topic: string; department_id: number | null }[]
}
const props = defineProps<{ defaultBranch?: number }>()
const route = useRoute()
const formatDate = useStaffDate()
const caseColumns = [{ key: 'title', label: 'Case' }, { key: 'owner', label: 'Owner' }, { key: 'priority', label: 'Priority' }, { key: 'status', label: 'Status' }]
const ticketColumns = [
  { key: 'title', label: 'Ticket' }, { key: 'department', label: 'Department' }, { key: 'priority', label: 'Priority' },
  { key: 'deadline', label: 'Deadline' }, { key: 'assignee', label: 'Assignee' }, { key: 'status', label: 'Status' },
]
const now = ref(Date.now())
let clock: number | undefined
const unavailable = computed(() => !loading.value && !error.value && !fetchingDeadlines.value && ticketRows.value.some(ticket =>
  ticket.status !== 'resolved' && deadlines.value[ticket.reference] === undefined))
const deadlines = ref<Record<string, string | null>>({})
const fetchingDeadlines = ref(false)
const ticketPreset = ref(route.query.queue === 'escalations' ? 'escalations' : 'active')
let loadVersion = 0

function timing(reference: string) {
  return deadlineState(deadlines.value[reference], now.value)
}
const directory = ref<{ branches: Option[]; departments: Department[]; categories: Category[] }>({ branches: [], departments: [], categories: [] })
const caseRows = ref<CaseRow[]>([])
const ticketRows = ref<TicketRow[]>([])
const visibleTickets = computed(() => ticketRows.value.filter(ticket => {
  if (ticketPreset.value === 'escalations') {
    const state = timing(ticket.reference)
    return state === 'overdue' || state === 'due-soon'
  }
  if (ticketPreset.value === 'unassigned') return ticket.assignee_id === null
  if (ticketPreset.value === 'overdue') return timing(ticket.reference) === 'overdue'
  return true
}))
const ticketLanes = computed(() => ticketStates.map(status => ({ status, rows: visibleTickets.value.filter(ticket => ticket.status === status) })))
const createBranches = ref<number[]>([])
const detail = ref<Detail>()
const caseSections = ['Overview', 'Departmental tickets', 'Resolution', 'Activity'] as const
const caseSection = ref<(typeof caseSections)[number]>('Overview')
const blockers = computed(() => detail.value?.tickets.filter(ticket => ticket.mandatory && ticket.status !== 'resolved').length ?? 0)
const caseNext = computed(() => {
  if (detail.value?.status === 'closed') return 'The case is closed. Review the resolution or activity for the outcome.'
  if (detail.value?.routing_decision === 'rejected') return 'Check whether this feedback needs a case and correct any departmental routing.'
  if (detail.value?.tickets.some(ticket => ticket.routing_decision === 'rejected' && ticket.status !== 'resolved')) return 'Check the rejected routing in Departmental tickets and correct the assignment where needed.'
  if (blockers.value) return 'Department staff complete the required tickets. The case owner coordinates outstanding work.'
  if (!detail.value?.tickets.length) return 'Check the feedback and add departmental work if follow-up is needed.'
  return 'The case owner can review the ticket outcomes and prepare the customer response.'
})
const selectedTicket = ref('')
const owners = ref<Option[]>([])
const view = ref<'cases' | 'tickets' | 'kanban'>('cases')
const page = ref(1)
const hasMore = ref(false)
const loading = ref(true)
const openingCase = ref(false)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const filter = ref({ branch_id: '', department_id: '', status: '', mine: false, active: false, responseReview: false })
const creating = ref(false)
const addingTicket = ref(false)
const recognitionCount = ref(0)
const caseOwnerId = ref<number | null>(null)
const caseStatus = ref('open')
const caseReason = ref('')
const draft = ref({ branch_id: null as number | null, title: '', priority: 'normal', owner_id: null as number | null, feedback_reference: '', include_recognition: false, source_review_id: null as number | null, tickets: [] as TicketInput[] })
const ticketDraft = ref(newTicket())
const visibleBranches = computed(() => directory.value.branches.filter(branch => createBranches.value.includes(branch.id)))
const filterDepartments = computed(() => directory.value.departments.filter(dept => !filter.value.branch_id || String(dept.branch_id) === filter.value.branch_id))

const casePreset = computed(() => filter.value.responseReview ? 'review' : filter.value.mine ? 'mine' : 'all')
const queueTabs = computed(() => {
  const isCases = view.value === 'cases'
  const tabs = isCases
    ? [{ id: 'all', label: 'All' }, { id: 'mine', label: 'My cases' }, { id: 'review', label: 'Responses I can review' }]
    : [{ id: 'active', label: filter.value.active ? 'All active' : 'All tickets' }, { id: 'mine', label: 'Mine' }, { id: 'unassigned', label: 'Unassigned on this page' }, { id: 'overdue', label: 'Overdue on this page' }, { id: 'escalations', label: 'Escalations' }]
  const current = isCases ? casePreset.value : ticketPreset.value
  const complete = !loading.value && !error.value && page.value === 1 && !hasMore.value
  return tabs.map(tab => ({
    ...tab,
    count: complete && tab.id === current && !fetchingDeadlines.value && !['overdue', 'escalations'].includes(tab.id) && (isCases || filter.value.active)
      ? (isCases ? caseRows.value.length : visibleTickets.value.length) : undefined,
  }))
})
const resolvedTickets = computed(() => detail.value?.tickets.filter(ticket => ticket.status === 'resolved').length ?? 0)

function selectQueue(id: string) {
  filter.value.mine = id === 'mine'
  if (view.value === 'cases') filter.value.responseReview = id === 'review'
  else {
    ticketPreset.value = id
    filter.value.active = true
    filter.value.status = ''
  }
  void load()
}

function applyQueueFilters() {
  if (view.value !== 'cases') {
    if (filter.value.status === 'resolved') filter.value.active = false
    if (!['overdue', 'escalations'].includes(ticketPreset.value)) ticketPreset.value = filter.value.mine ? 'mine' : 'active'
  }
  void load()
}

async function loadDeadlines(rows: TicketRow[], request: number) {
  const active = rows.filter(row => row.status !== 'resolved')
  for (let offset = 0; offset < active.length && request === loadVersion; offset += 6) {
    await Promise.all(active.slice(offset, offset + 6).map(async row => {
      try {
        const { data } = await api.get<{ timers: DeadlineTimer[] }>('/api/v1/tickets/' + row.reference + '/sla')
        if (request === loadVersion) deadlines.value[row.reference] = earliestDeadline(data.timers)
      } catch {
        // An unavailable workflow is not evidence that a ticket is on time.
      }
    }))
  }
  if (request === loadVersion) fetchingDeadlines.value = false
}

function departmentsFor(branch: number | null) {
  return directory.value.departments.filter(department => department.active && department.branch_id === branch)
}

const escalation = ref('')
async function escalate() {
  working.value = true
  try {
    await api.post('/api/v1/tickets/' + escalation.value + '/escalate', { reason: reason.value })
    escalation.value = ''
    batchNotice.value = 'Internal escalation recorded.'
  } catch (failure) { batchError.value = caseError(failure, 'Could not escalate this deadline.') }
  finally { working.value = false }
}
const checked = ref<string[]>([])
const bulk = ref(false)
const working = ref(false)
const eligible = ref<Option[]>([])
const assignee = ref<number>()
const reason = ref('')
const batchError = ref('')
const batchNotice = ref('')
const department = computed(() => ticketRows.value.find(row => checked.value.includes(row.reference))?.department_id)
async function startBatch() {
  const id = department.value
  if (!id) return
  eligible.value = []
  assignee.value = undefined
  reason.value = batchError.value = batchNotice.value = ''
  bulk.value = true
  try {
    const { data } = await api.get('/api/v1/ticket-assignment/' + id)
    if (department.value === id) eligible.value = data.staff
  } catch { batchError.value = 'Could not load eligible staff.' }
}
async function assignBatch() {
  if (working.value) return
  working.value = true
  try {
    const { data } = await api.put('/api/v1/tickets/bulk-assignment', {
      references: checked.value, department_id: department.value, assignee_id: assignee.value, reason: reason.value,
    })
    bulk.value = false
    await load(page.value)
    batchNotice.value = 'Tickets assigned: ' + data.assigned
  } catch (failure) {
    batchError.value = caseError(failure, 'Could not confirm assignment. Refresh the queue before retrying.')
  } finally { working.value = false }
}

async function load(targetPage = 1) {
  checked.value = []
  bulk.value = false
  batchNotice.value = ''
  const request = ++loadVersion
  loading.value = true
  fetchingDeadlines.value = false
  deadlines.value = {}
  error.value = ''
  try {
    const params = { page: targetPage, branch_id: filter.value.branch_id || undefined, status: filter.value.status || undefined }
    if (view.value === 'cases') {
      const { data } = await api.get<{ data: CaseRow[]; has_more: boolean; create_branches: number[] }>('/api/v1/cases', { params: { ...params, mine: filter.value.mine ? 1 : undefined, response_review: filter.value.responseReview ? 1 : undefined } })
      if (request !== loadVersion) return
      caseRows.value = data.data
      createBranches.value = data.create_branches
      hasMore.value = data.has_more
    } else {
      const { data } = await api.get<{ data: TicketRow[]; has_more: boolean }>('/api/v1/tickets', {
        params: { ...params, escalations: ticketPreset.value === 'escalations' ? 1 : undefined, department_id: filter.value.department_id || undefined, mine: filter.value.mine ? 1 : undefined, active: filter.value.active ? 1 : undefined },
      })
      if (request !== loadVersion) return
      ticketRows.value = data.data
      hasMore.value = data.has_more
      now.value = Date.now()
      fetchingDeadlines.value = true
      void loadDeadlines(data.data, request)
    }
    page.value = targetPage
  } catch (failure) {
    if (request === loadVersion) error.value = caseError(failure, 'Cases or tickets could not be loaded.')
  } finally {
    if (request === loadVersion) loading.value = false
  }
}

async function setView(mode: 'tickets' | 'kanban') {
  const fromQueue = view.value !== 'cases'
  view.value = mode
  // Changing the presentation must keep the same scoped page and SLA snapshot.
  if (fromQueue) return
  error.value = ''
  await load()
}

async function loadOwners(branch: number | null) {
  owners.value = []
  if (branch === null) return
  const { data } = await api.get<{ owners: Option[] }>('/api/v1/cases/options/' + branch)
  owners.value = data.owners
}

async function changeBranch() {
  draft.value.owner_id = null
  draft.value.tickets = []
  draft.value.source_review_id = null
  try {
    await loadOwners(draft.value.branch_id)
  } catch (failure) {
    error.value = caseError(failure, 'Case owners could not be loaded.')
  }
}

async function openCase(reference: string) {
  if (detail.value?.reference !== reference) caseSection.value = 'Overview'
  openingCase.value = true
  detail.value = undefined
  if (view.value !== 'cases') {
    view.value = 'cases'
    void load()
  }
  selectedTicket.value = ''
  creating.value = false
  addingTicket.value = false
  error.value = ''
  try {
    const { data } = await api.get<{ data: Detail }>('/api/v1/cases/' + reference)
    detail.value = data.data
    caseOwnerId.value = detail.value.owner_id
    caseStatus.value = detail.value.status
    caseReason.value = ''
    if (detail.value.can_manage) await loadOwners(detail.value.branch_id)
  } catch (failure) {
    detail.value = undefined
    error.value = caseError(failure, 'This case could not be opened.')
  } finally {
    openingCase.value = false
  }
}

function openTicket(reference: string) {
  selectedTicket.value = reference
  notice.value = ''
  creating.value = false
  addingTicket.value = false
}

async function startCase() {
  detail.value = undefined
  selectedTicket.value = ''
  creating.value = true
  recognitionCount.value = 0
  draft.value = { branch_id: visibleBranches.value.length === 1 ? visibleBranches.value[0].id : null, title: '', priority: 'normal', owner_id: null, feedback_reference: '', include_recognition: false, source_review_id: null as number | null, tickets: [] }
  await changeBranch()
}

function clearSuggestionLineage() {
  draft.value.source_review_id = null
  for (const ticket of draft.value.tickets) delete ticket.source_aspect_index
  draft.value.include_recognition = false
  recognitionCount.value = 0
}

async function getSuggestions() {
  const reference = draft.value.feedback_reference.trim()
  if (!reference) return
  error.value = ''
  try {
    const { data } = await api.get('/api/v1/cases/suggestions/' + encodeURIComponent(reference))
    if (draft.value.feedback_reference.trim() !== reference) return
    if (data.case_reference) {
      await openCase(data.case_reference)
      return
    }
    draft.value.branch_id = data.branch_id
    await changeBranch()
    if (draft.value.feedback_reference.trim() !== reference || draft.value.branch_id !== data.branch_id) return
    draft.value.priority = data.priority
    draft.value.source_review_id = data.source_review_id
    draft.value.tickets = data.tickets.map((aspect: { topic: string; department_id: number; category_id: number | null; source_aspect_index: number | null }) => ({
      ...newTicket(), priority: draft.value.priority, title: label(aspect.topic) + ' review', department_id: aspect.department_id, category_id: aspect.category_id, source_aspect_index: aspect.source_aspect_index,
    }))
    recognitionCount.value = data.recognition_count
    draft.value.include_recognition = recognitionCount.value > 0
  } catch (failure) {
    error.value = caseError(failure, 'This feedback is unavailable for case creation.')
  }
}

onUnmounted(() => {
  loadVersion++
  window.clearInterval(clock)
})

onMounted(async () => {
  clock = window.setInterval(() => { now.value = Date.now() }, 15_000)
  try {
    directory.value = (await api.get('/api/v1/organisation/structure')).data
    filter.value.branch_id = props.defaultBranch ? String(props.defaultBranch) : ''
    filter.value.mine = route.query.mine === '1'
    filter.value.responseReview = route.query.response_review === '1'
    filter.value.active = route.query.active === '1' || route.query.view === 'tickets' || route.query.view === 'kanban'
    if (filter.value.mine) ticketPreset.value = 'mine'
    if (route.query.status === 'open') filter.value.status = 'open'
    await load()
    if (route.query.view === 'tickets' || route.query.view === 'kanban') {
      await setView(route.query.view)
    } else if (route.query.view !== 'cases' && !createBranches.value.length && !caseRows.value.length) {
      await setView('tickets')
    }
    if (typeof route.query.ticket === 'string' && /^[0-9A-Z]{26}$/.test(route.query.ticket)) {
      await setView('tickets')
      openTicket(route.query.ticket)
    } else if (typeof route.query.case === 'string' && /^[0-9A-Z]{26}$/.test(route.query.case)) {
      await openCase(route.query.case)
      if (route.query.section === 'resolution') caseSection.value = 'Resolution'
    } else if (route.query.create === '1' && createBranches.value.length) {
      await startCase()
    } else if (typeof route.query.feedback === 'string' && createBranches.value.length) {
      await startCase()
      draft.value.feedback_reference = route.query.feedback
      await getSuggestions()
    }
  } catch (failure) {
    error.value = caseError(failure, 'The organisation directory could not be loaded.')
    loading.value = false
  }
})

async function perform(action: () => Promise<void>, message: string) {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await action()
    if (!error.value) notice.value = message
  } catch (failure) {
    error.value = caseError(failure, 'The case could not be saved.')
  } finally {
    busy.value = false
  }
}

function saveCase() {
  return perform(async () => {
    const { data } = await api.post<{ reference: string }>('/api/v1/cases', { ...draft.value, feedback_reference: draft.value.feedback_reference.trim() || null })
    await load()
    await openCase(data.reference)
  }, 'Case created.')
}

function updateCase() {
  const reference = detail.value?.reference
  if (!reference) return
  return perform(async () => {
    try {
      await api.put('/api/v1/cases/' + reference, { status: caseStatus.value, owner_id: caseOwnerId.value, reason: caseReason.value })
    } catch (failure) {
      if (isAxiosError(failure) && failure.response?.status === 409 && detail.value?.reference === reference) {
        caseStatus.value = detail.value.status
      }
      throw failure
    }
    await load(page.value)
    await openCase(reference)
  }, 'Case updated.')
}

function decideRouting(decision: 'accepted' | 'rejected') {
  const reference = detail.value?.reference
  if (!reference) return
  return perform(async () => {
    await api.put('/api/v1/cases/' + reference + '/routing-decision', { decision })
    await openCase(reference)
  }, 'Routing decision saved.')
}

function addTicket() {
  const reference = detail.value?.reference
  if (!reference) return
  return perform(async () => {
    await api.post('/api/v1/cases/' + reference + '/tickets', ticketDraft.value)
    await openCase(reference)
  }, 'Ticket added.')
}

function returnedAssignment() {
  closeTicket()
  void load(page.value)
  notice.value = 'Assignment returned to the department.'
}

const caseHeading = ref<HTMLElement>()
const queueHeading = ref<HTMLElement>()
let returnToRow: HTMLElement | undefined

async function openQueuedCase(reference: string, event: MouseEvent) {
  returnToRow = event.currentTarget as HTMLElement
  await openCase(reference)
  await nextTick()
  caseHeading.value?.focus()
}

async function closeCase() {
  detail.value = undefined
  await nextTick()
  const target = returnToRow?.isConnected ? returnToRow : queueHeading.value
  target?.focus()
  returnToRow = undefined
}

async function backToTickets() {
  selectedTicket.value = ''
  detail.value = undefined
  if (view.value === 'cases') await setView('tickets')
  await nextTick()
  queueHeading.value?.focus()
}

function closeTicket() {
  selectedTicket.value = ''
  if (detail.value) void openCase(detail.value.reference)
}
</script>

<template>
  <div v-if="!selectedTicket && !detail" class="queue-heading">
    <div>
      <h1 ref="queueHeading" tabindex="-1">{{ view === 'cases' ? 'Cases' : ticketPreset === 'escalations' ? 'Escalation queue' : view === 'kanban' ? 'Tickets board' : 'Tickets' }}</h1>
      <p v-if="!detail && !creating && ticketPreset !== 'escalations'" class="casework-caption">
        {{ view === 'cases' ? 'Review ownership and track departmental work through closure.' : 'Track assignments, priorities and service deadlines.' }}
      </p>
    </div>
    <button v-if="view === 'cases' && visibleBranches.length && !detail && !selectedTicket" class="primary" @click="startCase">Create case</button>
    <div v-if="view !== 'cases' && !detail && !selectedTicket" class="view-switch" role="group" aria-label="Ticket view">
      <button :aria-pressed="view === 'tickets'" @click="setView('tickets')">List</button>
      <button :aria-pressed="view === 'kanban'" @click="setView('kanban')">Kanban</button>
    </div>
  </div>
  <p v-if="error && !creating && (detail || selectedTicket || openingCase || view === 'kanban')" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>

  <ActionDialog v-if="creating" title="New case" :busy="busy" :error="error" @dismiss="creating = false">
  <form class="structure-editor" @submit.prevent="saveCase">
    <label>Case title <input v-model="draft.title" maxlength="140" required></label>
    <div class="feedback-filters assignment-context">
      <label>Feedback reference (optional) <input v-model="draft.feedback_reference" maxlength="26" @input="clearSuggestionLineage"></label>
      <button type="button" class="secondary" :disabled="!draft.feedback_reference" @click="getSuggestions">Load feedback suggestions</button>
    </div>
    <div class="feedback-filters">
      <label>Branch<select v-model="draft.branch_id" required @change="changeBranch"><option :value="null" disabled>Select a branch</option><option v-for="branch in visibleBranches" :key="branch.id" :value="branch.id">{{ branch.name }}</option></select></label>
      <label>Case owner<select v-model="draft.owner_id"><option :value="null">Assign to me</option><option v-for="owner in owners" :key="owner.id" :value="owner.id">{{ owner.name }}</option></select></label>
      <label>Case priority<select v-model="draft.priority"><option v-for="item in priorities" :key="item" :value="item">{{ label(item) }}</option></select></label>
    </div>
    <fieldset v-for="(_, index) in draft.tickets" :key="index" class="analysis-aspect">
      <legend>Departmental ticket {{ index + 1 }}</legend>
      <TicketFields v-model="draft.tickets[index]" :departments="departmentsFor(draft.branch_id)" :categories="directory.categories" />
      <button type="button" class="secondary" @click="draft.tickets.splice(index, 1)">Remove ticket</button>
    </fieldset>
    <button v-if="draft.branch_id && draft.tickets.length < 10" type="button" class="secondary" @click="draft.tickets.push(newTicket())">Add departmental ticket</button>
    <label v-if="recognitionCount" class="check-label"><input v-model="draft.include_recognition" type="checkbox"> Record {{ recognitionCount }} positive recognition recommendation(s)</label>
    <div class="button-row">
      <Button variant="secondary" :disabled="busy" @click="creating = false">Cancel</Button>
      <Button type="submit" :loading="busy">Save case</Button>
    </div>
  </form>
  </ActionDialog>

  <TicketDetail v-if="selectedTicket" :key="selectedTicket" :reference="selectedTicket" :show-deadlines="route.query.ticket === selectedTicket && route.query.section === 'deadlines'" :start-assignment="route.query.ticket === selectedTicket && route.query.section === 'assignment'" :departments="directory.departments" :categories="directory.categories"
    :back-to="detail ? { path: '/casework', query: { case: detail.reference } } : { path: '/casework', query: { view: 'tickets' } }"
    :back-label="detail ? 'Back to case' : 'Back to tickets'" @close="detail ? closeTicket() : backToTickets()" @tickets="backToTickets" @open-case="openCase" @open-ticket="openTicket" @updated="load(page)" @returned="returnedAssignment" />
  <p v-else-if="openingCase" role="status">Loading case…</p>
  <section v-else-if="detail" class="panel feedback-detail structure-editor" aria-labelledby="case-heading">
    <div class="section-heading"><h1 id="case-heading" ref="caseHeading" tabindex="-1">{{ detail.title }}</h1><button class="secondary" @click="closeCase">Close case detail</button></div>
    <div class="case-summary">
      <StatusBadge :label="label(detail.status)" :tone="detail.status === 'closed' ? 'success' : 'accent'" />
      <StatusBadge :label="label(detail.priority) + ' priority'" :tone="priorityTone(detail.priority)" />
      <span>Owner <strong>{{ detail.owner }}</strong></span>
      <code>{{ detail.reference }}</code>
    </div>
    <section v-if="caseSection === 'Overview' || caseSection === 'Departmental tickets'" class="case-closure" aria-label="Case closure">
      <div>
        <strong>Case closure</strong>
        <p>Resolve every required ticket before closing the case. Customer confirmation is tracked separately.</p>
      </div>
      <button v-if="blockers" type="button" class="case-blockers" @click="caseSection = 'Departmental tickets'">
        {{ blockers }} {{ blockers === 1 ? 'required ticket blocks' : 'required tickets block' }} closure
      </button>
      <div v-if="detail.tickets.length" class="staff-ticket-progress">
        <small>{{ resolvedTickets }} of {{ detail.tickets.length }} visible tickets resolved</small>
        <ProgressBar label="Visible tickets resolved" :value="resolvedTickets" :max="detail.tickets.length" tone="success" />
      </div>
    </section>
    <nav class="view-switch case-sections" aria-label="Case sections">
      <button v-for="item in caseSections" :key="item" type="button" :aria-pressed="caseSection === item" @click="caseSection = item">{{ item }}</button>
    </nav>
    <div v-show="caseSection === 'Overview'" class="case-overview-grid">
    <div class="staff-casework-stack">
    <RoutingDecision v-if="detail.routing_decision" :decision="detail.routing_decision" record="case"
      :can-decide="detail.can_manage && detail.status === 'open'" :busy="busy" @decide="decideRouting" />
    <section class="ui-card" aria-label="Ticket summary">
      <header class="section-heading"><h3>Departmental tickets</h3><strong>{{ resolvedTickets }} / {{ detail.tickets.length }} resolved</strong></header>
      <p v-if="!detail.tickets.length">No departmental tickets.</p>
      <ul v-else class="record-list">
        <li v-for="ticket in detail.tickets" :key="ticket.reference">
          <button type="button" class="text-button" @click="openTicket(ticket.reference)">{{ ticket.title }}</button>
          <span>{{ ticket.department }}</span>
          <StatusBadge :label="label(ticket.status)" :tone="ticket.status === 'resolved' ? 'success' : 'accent'" />
        </li>
      </ul>
    </section>
    <FeedbackContext v-if="detail.feedback_context" :feedback="detail.feedback_context" hide-link />
    </div>
    <aside class="staff-casework-stack">
    <section class="case-progress" aria-label="Next action and linked records">
      <div><h3>Next action</h3><p>{{ caseNext }}</p></div>
      <div v-if="detail.feedback_reference" class="case-progress-links">
        <RouterLink :to="{ path: '/feedback-inbox', query: { record: detail.feedback_reference } }">Open source feedback</RouterLink>
        <RouterLink v-if="detail.classification_state" :to="{ path: '/feedback-analysis', query: { record: detail.feedback_reference } }">Open classification review</RouterLink>
        <span v-if="detail.classification_state && !detail.routing_decision">Classification {{ detail.classification_state === 'ready' ? 'ready for review' : label(detail.classification_state).toLowerCase() }}</span>
      </div>
      <div class="button-row">
        <button v-if="detail.status !== 'closed'" type="button" class="secondary" @click="caseSection = 'Departmental tickets'">View departmental work</button>
        <button type="button" class="secondary" @click="caseSection = 'Resolution'">View customer response</button>
      </div>
    </section>
    <form v-if="detail.can_manage" class="ui-card structure-editor" @submit.prevent="updateCase">
      <h3>Case details</h3>
      <label>Case status<select v-model="caseStatus"><option value="open">Open</option><option value="closed">Closed</option></select></label>
      <label>Owner<select v-model="caseOwnerId" required><option v-if="!owners.some(owner => owner.id === detail?.owner_id)" :value="detail.owner_id">{{ detail.owner }}</option><option v-for="owner in owners" :key="owner.id" :value="owner.id">{{ owner.name }}</option></select></label>
      <label>Change reason<input v-model="caseReason" maxlength="1000" required></label>
      <button class="secondary" :disabled="busy">Save case changes</button>
    </form>
    </aside>
    </div>
    <section v-show="caseSection === 'Departmental tickets'">
      <p v-if="detail.tickets.some(ticket => ticket.routing_decision === 'rejected' && ticket.status !== 'resolved')" role="status">A department rejected the routing. Open its ticket to correct the assignment.</p>
    <h3>Departmental tickets</h3>
    <p v-if="!detail.tickets.length">This case has no departmental tickets.</p>
    <ul v-else class="record-list">
      <li v-for="ticket in detail.tickets" :key="ticket.reference"><button class="text-button" @click="openTicket(ticket.reference)">{{ ticket.title }}</button><span>{{ ticket.department }} · {{ label(ticket.status) }} · {{ ticket.mandatory ? 'Required' : 'Optional' }}<template v-if="ticket.routing_decision === 'rejected'"> · Routing rejected</template></span></li>
    </ul>
    <button v-if="detail.can_manage && detail.status === 'open' && !addingTicket" class="secondary" @click="ticketDraft = newTicket(); addingTicket = true">Add ticket to case</button>
    <form v-if="addingTicket" class="structure-editor" @submit.prevent="addTicket">
      <TicketFields v-model="ticketDraft" :departments="departmentsFor(detail.branch_id)" :categories="directory.categories" />
      <div class="button-row"><button class="primary" :disabled="busy">Save ticket</button><button type="button" class="secondary" @click="addingTicket = false">Cancel</button></div>
    </form>
    <template v-if="detail.recognition.length">
      <h3>Positive recognition recommendations</h3>
      <RouterLink to="/recognition">Open recognition workspace</RouterLink>
      <ul class="record-list"><li v-for="(item, index) in detail.recognition" :key="index">{{ label(item.topic) }}<span>{{ directory.departments.find(dept => dept.id === item.department_id)?.name }}</span></li></ul>
    </template>
    </section>
    <div v-show="caseSection === 'Resolution'" class="response-grid">
      <CaseResponses :key="detail.reference" :reference="detail.reference" />
      <CustomerConversation :key="detail.reference" :reference="detail.reference" />
    </div>
    <div v-show="caseSection === 'Activity'"><ActivityList :items="detail.activity" /></div>
  </section>

  <div v-if="!detail && !selectedTicket && !creating && !openingCase" class="case-queue staff-casework-stack">
  <p v-if="view !== 'cases' && ticketPreset === 'escalations'" class="staff-page-description">Across matching tickets · Overdue now or due within 60 minutes, including the cutoff. Paused timers are excluded.</p>
  <p v-if="view !== 'cases' && unavailable" class="form-help" role="status">Some deadlines could not be checked. Those tickets are omitted from deadline filters.</p>
  <SegmentedTabs :model-value="view === 'cases' ? casePreset : ticketPreset" :tabs="queueTabs" :label="view === 'cases' ? 'Case queues' : 'Ticket queues'" @update:model-value="selectQueue">
  <form class="casework-queue-filters" @submit.prevent="applyQueueFilters">
    <label><span class="sr-only">Filter by branch</span><select v-model="filter.branch_id" @change="filter.department_id = ''"><option value="">All branches</option><option v-for="branch in directory.branches" :key="branch.id" :value="String(branch.id)">{{ branch.name }}</option></select></label>
    <label v-if="view !== 'cases'"><span class="sr-only">Filter by department</span><select v-model="filter.department_id"><option value="">All departments</option><option v-for="dept in filterDepartments" :key="dept.id" :value="String(dept.id)">{{ dept.name }}</option></select></label>
    <label><span class="sr-only">Status filter</span><select v-model="filter.status"><option value="">All statuses</option><option v-for="status in view === 'cases' ? ['open', 'closed'] : ticketStates" :key="status" :value="status">{{ label(status) }}</option></select></label>
    <label v-if="view === 'cases'" class="check-label"><input v-model="filter.mine" type="checkbox"> My cases</label>
    <label v-if="view === 'cases'" class="check-label"><input v-model="filter.responseReview" type="checkbox"> Responses I can review</label>
    <label v-if="view !== 'cases'" class="check-label"><input v-model="filter.mine" type="checkbox"> My tickets</label>
    <label v-if="view !== 'cases'" class="check-label"><input v-model="filter.active" type="checkbox"> Active tickets only</label>
    <button class="secondary" :disabled="loading">Apply filters</button>
  </form>
  <ActionDialog v-if="escalation" title="Escalate ticket" :error="batchError" :busy="working" @dismiss="escalation = ''">
    <form class="structure-editor" @submit.prevent="escalate">
      <p>Request an internal review. The ticket deadline stays unchanged.</p>
      <label>Reason for escalation<textarea v-model.trim="reason" maxlength="1000" required /></label>
      <button class="primary" :disabled="working || !reason">Confirm escalation</button>
    </form>
  </ActionDialog>
  <p v-if="batchNotice" role="status">{{ batchNotice }}</p>
  <div v-if="view === 'tickets' && checked.length" class="batch-controls">
    <strong>{{ checked.length }} selected</strong>
    <button class="primary" @click="startBatch">Assign selected</button>
    <button class="secondary" @click="checked = []">Clear</button>
  </div>
  <ActionDialog v-if="bulk" title="Assign selected tickets" :error="batchError" :busy="working" @dismiss="bulk = false">
    <form class="structure-editor" @submit.prevent="assignBatch">
      <p>All {{ checked.length }} tickets will be assigned together.</p>
      <label>Assign to<select v-model="assignee" required>
        <option :value="undefined" disabled>Choose staff</option>
        <option v-for="person in eligible" :key="person.id" :value="person.id">{{ person.name }}</option>
      </select></label>
      <label>Assignment reason<textarea v-model.trim="reason" required maxlength="1000" /></label>
      <button class="primary" :disabled="working || !assignee || !reason">Confirm assignment</button>
    </form>
  </ActionDialog>
  <DataTable v-if="view === 'cases'" class="ui-card staff-casework-table" label="Cases" :columns="caseColumns" :rows="caseRows"
    :row-key="item => item.reference" :row-label="item => item.title" :loading="loading" :error="error">
    <template #loading><span class="sr-only">Loading cases…</span><span class="staff-skeleton" aria-hidden="true"></span></template>
    <template #empty><EmptyState title="No cases match the current filters." icon="folder" /></template>
    <template #cell="{ row, column }">
      <span v-if="column.key !== 'title'" class="casework-field-label" aria-hidden="true">{{ column.label }}</span>
      <div v-if="column.key === 'title'">
        <button class="text-button" @click="openQueuedCase(row.reference, $event)">{{ row.title }}</button>
        <small class="staff-record-meta" :title="row.reference">{{ shortReference('CASE', row.reference) }}</small>
      </div>
      <span v-else-if="column.key === 'owner'" class="staff-assignment"><Avatar :name="row.owner" />{{ row.owner }}</span>
      <StatusBadge v-else-if="column.key === 'priority'" :label="label(row.priority)" :tone="priorityTone(row.priority)" />
      <StatusBadge v-else :label="label(row.status)" :tone="row.status === 'closed' ? 'success' : 'neutral'" />
    </template>
  </DataTable>
  <DataTable v-else-if="view === 'tickets'" class="ui-card staff-casework-table" label="Tickets" :columns="ticketColumns" :rows="visibleTickets"
    :row-key="item => item.reference" :row-label="item => item.title" :loading="loading || (['overdue', 'escalations'].includes(ticketPreset) && fetchingDeadlines)" :error="error">
    <template #loading><span class="sr-only">Loading tickets…</span><span class="staff-skeleton" aria-hidden="true"></span></template>
    <template #empty><EmptyState title="No tickets match the current filters on this page." icon="ticket" /></template>
    <template #cell="{ row, column }">
      <span v-if="column.key !== 'title'" class="casework-field-label" aria-hidden="true">{{ column.label }}</span>
      <div v-if="column.key === 'title'">
        <label v-if="ticketPreset !== 'escalations' && row.can_assign && ['open','acknowledged','in_progress','action_in_progress'].includes(row.status)" class="ticket-select">
          <input v-model="checked" type="checkbox" :value="row.reference" :disabled="!!department && department !== row.department_id" :aria-label="'Select ' + row.title">
        </label>
        <button class="text-button" @click="openTicket(row.reference)">{{ row.title }}</button>
        <small class="staff-record-meta" :title="row.reference">{{ shortReference('TKT', row.reference) }}</small>
        <button v-if="ticketPreset === 'escalations' && row.can_assign" class="secondary" @click="escalation = row.reference; reason = batchError = ''">Escalate</button>
      </div>
      <span v-else-if="column.key === 'department'">{{ row.department }}</span>
      <StatusBadge v-else-if="column.key === 'priority'" :label="label(row.priority)" :tone="priorityTone(row.priority)" />
      <template v-else-if="column.key === 'deadline'">
        <small v-if="fetchingDeadlines && row.status !== 'resolved' && deadlines[row.reference] === undefined">Checking deadlines…</small>
        <template v-else-if="deadlines[row.reference]">
          <StatusBadge :label="timing(row.reference) === 'overdue' ? 'Overdue' : timing(row.reference) === 'due-soon' ? 'Due soon' : 'Scheduled'" :tone="timing(row.reference) === 'overdue' ? 'danger' : timing(row.reference) === 'due-soon' ? 'warning' : 'neutral'" />
          <time v-if="formatDate(deadlines[row.reference]!)" class="staff-record-meta" :datetime="deadlines[row.reference]!">{{ formatDate(deadlines[row.reference]!) }}</time>
        </template>
        <span v-else aria-label="No displayed deadline">—</span>
      </template>
      <span v-else-if="column.key === 'assignee'" class="staff-assignment"><Avatar :name="row.assignee" />{{ row.assignee ?? 'Unassigned' }}</span>
      <StatusBadge v-else :label="label(row.status)" :tone="row.status === 'resolved' ? 'success' : 'neutral'" />
    </template>
  </DataTable>
  <template v-else>
    <p v-if="loading || (['overdue', 'escalations'].includes(ticketPreset) && fetchingDeadlines)" role="status">Loading cases and tickets…</p>
    <EmptyState v-else-if="!visibleTickets.length && !error" title="No tickets match the current filters on this page." icon="ticket" />
    <div v-else class="casework-board">
      <section v-for="lane in ticketLanes" :key="lane.status" class="panel board-lane">
        <div class="board-lane-heading"><h2>{{ label(lane.status) }}</h2><span class="lane-count" :aria-label="lane.rows.length + ' on this page'">{{ lane.rows.length }}</span></div>
        <p v-if="!lane.rows.length" class="lane-empty">No tickets on this page</p>
        <ul v-else class="record-list">
          <li v-for="ticket in lane.rows" :key="ticket.reference">
            <button class="text-button feedback-message" :title="ticket.reference" @click="openTicket(ticket.reference)">{{ ticket.title }}</button>
            <small class="staff-record-meta">{{ shortReference('TKT', ticket.reference) }} · {{ ticket.department }}</small>
            <StatusBadge :label="label(ticket.priority)" :tone="priorityTone(ticket.priority)" />
            <span class="staff-assignment"><Avatar :name="ticket.assignee" />{{ ticket.assignee ?? 'Unassigned' }}</span>
            <small v-if="fetchingDeadlines && ticket.status !== 'resolved' && deadlines[ticket.reference] === undefined">Checking deadlines…</small>
            <time v-else-if="deadlines[ticket.reference]" :datetime="deadlines[ticket.reference]!" :class="{ error: timing(ticket.reference) === 'overdue' }">
              {{ timing(ticket.reference) === 'overdue' ? 'Overdue' : timing(ticket.reference) === 'due-soon' ? 'Due soon' : 'Due' }} · {{ formatDate(deadlines[ticket.reference]!) }}
            </time>
          </li>
        </ul>
      </section>
    </div>
  </template>
  <p v-if="view !== 'cases' && (ticketPreset === 'unassigned' || ticketPreset === 'overdue') && (page > 1 || hasMore)" class="staff-record-meta">
    This filter applies to the current page. Use the page controls to view more.
  </p>
  <nav v-if="page > 1 || hasMore" class="button-row" aria-label="Cases and tickets pages"><button class="secondary" :disabled="page === 1 || loading" @click="load(page - 1)">Previous</button><span>Page {{ page }}</span><button class="secondary" :disabled="!hasMore || loading" @click="load(page + 1)">Next</button></nav>
  </SegmentedTabs>
  </div>
</template>
