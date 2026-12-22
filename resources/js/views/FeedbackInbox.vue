<script setup lang="ts">
import Button from '../components/staff-ui/Button.vue'
import ActionDialog from '../components/ActionDialog.vue'
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../session'
import { feedbackSourceIcon, priorityTone, shortReference, useStaffDate } from '../staff-display'
import Icon from '../components/Icon.vue'
import BulkBar from '../components/staff-ui/BulkBar.vue'
import FilterChip from '../components/staff-ui/FilterChip.vue'
import EmptyState from '../components/staff-ui/EmptyState.vue'
import Popover from '../components/staff-ui/Popover.vue'
import ListRow from '../components/staff-ui/ListRow.vue'
import SegmentedTabs from '../components/staff-ui/SegmentedTabs.vue'
import StatusBadge from '../components/staff-ui/StatusBadge.vue'

type Branch = { id: number; name: string; active: boolean }
type Department = { id: number; branch_id: number; name: string; active: boolean }
type Category = { id: number; branch_id: number; department_id: number; service: string; category: string }
type Feedback = {
  reference: string; branch_id: number; department_id: number | null; service_category_id: number | null
  status: string; priority: string; sentiment: string; source: string; rating: number | null
  language: string; created_at: string; preview: string
}
type Detail = Feedback & {
  message: string; contact_email: string | null; contact_mobile: string | null; contact_verified: boolean; consent_version: string | null; can_triage: boolean; case_reference: string | null; can_create_case: boolean
  analysis_state?: string | null
  translation_enabled: boolean
  attachment: { name: string; bytes: number } | null
  question_answers: { id: string; question: string; answer: string }[]
  duplicates: { reference: string; status: string }[]
  events: { action: string; occurred_at: string; note: string | null }[]
}
const props = defineProps<{ defaultBranch?: number }>()
const route = useRoute()
const formatDate = useStaffDate()
const queueCounts = ref<Record<string, number>>()
const queueTabs = computed(() => [
  { id: 'all', label: 'All' }, { id: 'unclassified', label: 'Unclassified' }, { id: 'high', label: 'High priority' },
].map(tab => ({ ...tab, count: queueCounts.value?.[tab.id] })))
const queueTab = ref('all')
const detailLoading = ref(false)
let detailRequest = 0
let listRequest = 0

function selectQueue(id: string) {
  queueTab.value = id
  filters.value = { ...filters.value, sentiment: id === 'unclassified' ? 'unclassified' : '', priority: id === 'high' ? 'high' : '' }
  void load()
}
const statuses = ['new', 'reviewed', 'dismissed']
const sentiments = ['unclassified', 'positive', 'neutral', 'negative', 'mixed']
const priorities = ['low', 'normal', 'high', 'urgent']
const sources = ['direct', 'qr', 'widget', 'manual', 'telephone', 'webhook']
const quickFilters = [
  { key: 'source', label: 'Source', values: sources },
  { key: 'sentiment', label: 'Sentiment', values: sentiments },
  { key: 'priority', label: 'Priority', values: priorities },
] as const
const directory = ref<{ branches: Branch[]; departments: Department[]; categories: Category[] }>({ branches: [], departments: [], categories: [] })
const feedback = ref<Feedback[]>([])
const lanes = computed(() => statuses.map(status => ({ status, rows: feedback.value.filter(item => item.status === status) })))
const filters = ref({ q: '', branch_id: '', department_id: '', source: '', status: '', sentiment: '', priority: '', from: '', to: '' })
const appliedFilters = ref({ ...filters.value })

type FilterKey = keyof typeof filters.value
const filterNames: Record<FilterKey, string> = { q: 'Search', branch_id: 'Branch', department_id: 'Department', source: 'Source', status: 'Status', sentiment: 'Sentiment', priority: 'Priority', from: 'From', to: 'To' }
const chips = computed(() => (Object.keys(filterNames) as FilterKey[]).flatMap(key => {
  const value = appliedFilters.value[key]
  if (!value) return []
  const display = key === 'branch_id' ? branchName(Number(value))
    : key === 'department_id' ? directory.value.departments.find(item => item.id === Number(value))?.name ?? value
    : ['source', 'status', 'sentiment', 'priority'].includes(key) ? label(value) : value
  return [{ key, text: filterNames[key] + ': ' + display }]
}))
const page = ref(1)
const hasMore = ref(false)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const view = ref<'list' | 'kanban'>('list')
const detail = ref<Detail | null>(null)
type Recommendation = { sentiment: string; priority: string; aspects: { department_id: number | null; category_id: number | null; sentiment: string }[] }
const recommendation = ref<Recommendation | null>(null)
const editingTriage = ref(false)
const detailHeading = ref<HTMLElement>()
const inboxSearch = ref<HTMLInputElement>()

async function closeDetail() {
  ++detailRequest
  detailLoading.value = false
  detail.value = null
  await nextTick()
  if (!intakeForm.value) inboxSearch.value?.focus()
}

function editTriage() {
  const record = detail.value
  const suggested = recommendation.value
  if (record?.status === 'new' && record.priority === 'normal' && record.rating !== null && record.rating <= 2) record.priority = 'high'
  if (record && record.status === 'new' && record.sentiment === 'unclassified' && suggested) {
    if (sentiments.includes(suggested.sentiment)) record.sentiment = suggested.sentiment
    if ((record.priority === 'normal' || suggested.priority === 'urgent') && priorities.includes(suggested.priority)) record.priority = suggested.priority
    const matches = suggested.aspects.filter(aspect => aspect.department_id !== null &&
      detailDepartments.value.some(department => department.id === aspect.department_id))
    const departments = [...new Set(matches.map(aspect => aspect.department_id))]
    if (record.department_id === null && departments.length === 1) record.department_id = departments[0]
    const categories = [...new Set(matches.filter(aspect => aspect.department_id === record.department_id &&
      detailCategories.value.some(category => category.id === aspect.category_id)).map(aspect => aspect.category_id))]
    if (record.service_category_id === null && categories.length === 1) record.service_category_id = categories[0]
  }
  editingTriage.value = true
}

const note = ref('')
const checked = ref<string[]>([])
const bulkStatus = ref('reviewed')
const canBulkTriage = ref(false)
const canManageChannels = ref(false)
const intakeBranchIds = ref<number[]>([])
const intakeForm = ref(false)
const caseCreationBranches = ref<number[]>([])
const followUp = ref(false)
const followUpDepartments = ref<number[]>([])
const entry = ref({ branch_id: null as number | null, department_id: null as number | null, source: 'manual', contact_mobile: '', language: 'en', rating: null as number | null, message: '' })
let lastManualPayload = ''
let manualKey = ''

const filterDepartments = computed(() => directory.value.departments.filter(department => !filters.value.branch_id || String(department.branch_id) === filters.value.branch_id))
const intakeBranches = computed(() => directory.value.branches.filter(branch => intakeBranchIds.value.includes(branch.id)))
const detailDepartments = computed(() => directory.value.departments.filter(department => department.active && department.branch_id === detail.value?.branch_id))
const detailCategories = computed(() => directory.value.categories.filter(category => category.branch_id === detail.value?.branch_id && category.department_id === detail.value?.department_id))
const entryDepartments = computed(() => directory.value.departments.filter(department => department.active && department.branch_id === entry.value.branch_id))

function label(value: string) {
  return ({ qr: 'QR code', widget: 'Website widget', manual: 'Staff entry', telephone: 'Telephone', direct: 'Direct form', webhook: 'Integration', google_fixture: 'Synthetic review' } as Record<string, string>)[value]
    ?? value.charAt(0).toUpperCase() + value.slice(1)
}

function branchName(id: number) {
  return directory.value.branches.find(branch => branch.id === id)?.name ?? 'Branch'
}

let searchTimer: ReturnType<typeof setTimeout> | undefined
onUnmounted(() => clearTimeout(searchTimer))
function scheduleSearch() {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => void load(), 250)
}

async function load(targetPage = 1) {
  clearTimeout(searchTimer)
  const request = ++listRequest
  loading.value = true
  error.value = ''
  try {
    const requested = { ...filters.value }
    const params = { ...Object.fromEntries(Object.entries(requested).filter(([, value]) => value !== '')), page: targetPage }
    const { data } = await api.get<{ data: Feedback[]; has_more: boolean; intake_branches: number[]; case_creation_branches: number[]; can_bulk_triage: boolean; can_manage_channels: boolean }>('/api/v1/feedback', { params })
    if (request !== listRequest) return
    queueCounts.value = undefined
    if (targetPage === 1 && Object.values(requested).every(value => !value)) {
      queueCounts.value = data.has_more ? undefined : {
        all: data.data.length,
        unclassified: data.data.filter(item => item.sentiment === 'unclassified').length,
        high: data.data.filter(item => item.priority === 'high').length,
      }
    }
    appliedFilters.value = requested
    queueTab.value = requested.sentiment === 'unclassified' && !requested.priority ? 'unclassified'
      : requested.priority === 'high' && !requested.sentiment ? 'high' : 'all'
    feedback.value = data.data
    hasMore.value = data.has_more
    intakeBranchIds.value = data.intake_branches
    canBulkTriage.value = data.can_bulk_triage
    caseCreationBranches.value = data.case_creation_branches
    canManageChannels.value = data.can_manage_channels
    page.value = targetPage
    checked.value = []
  } catch (failure) {
    if (request === listRequest) error.value = errorMessage(failure, 'The feedback could not be loaded.')
  } finally {
    if (request === listRequest) loading.value = false
  }
}

function changeQuickFilter(key: typeof quickFilters[number]['key'], event: Event) {
  filters.value = { ...filters.value, [key]: (event.target as HTMLSelectElement).value }
  void load()
}

function removeFilter(key: FilterKey) {
  filters.value = { ...filters.value, [key]: '' }
  if (key === 'branch_id') filters.value.department_id = ''
  void load()
}

onMounted(async () => {
  try {
    const directoryRequest = api.get('/api/v1/organisation/structure', { params: { options: 'categories' } }).then(({ data }) => { directory.value = data })
    filters.value.branch_id = props.defaultBranch ? String(props.defaultBranch) : ''
    if (typeof route.query.status === 'string' && statuses.includes(route.query.status)) filters.value.status = route.query.status
    await Promise.all([directoryRequest, load()])
    if (route.query.record_new === '1' && intakeBranches.value.length) intakeForm.value = true
    if (typeof route.query.record === 'string' && /^[0-9A-Z]{26}$/.test(route.query.record)) await open(route.query.record)
  } catch (failure) {
    error.value = errorMessage(failure, 'The organisation directory could not be loaded.')
    loading.value = false
  }
})

async function open(reference: string) {
  const request = ++detailRequest
  detailLoading.value = true
  detail.value = null
  intakeForm.value = false
  error.value = ''
  note.value = ''
  editingTriage.value = false
  recommendation.value = null
  try {
    const { data } = await api.get<{ data: Detail }>('/api/v1/feedback/' + reference)
    if (request !== detailRequest) return
    detailLoading.value = false
    detail.value = data.data
    const opened = detail.value
    await nextTick()
    detailHeading.value?.focus()
    if (['ready', 'reviewed'].includes(opened.analysis_state ?? '')) {
      try {
        const { data } = await api.get<{ data: { recommendation: Recommendation | null; review: Recommendation | null } }>('/api/v1/feedback-analysis/' + reference)
        if (detail.value === opened) recommendation.value = data.data.review ?? data.data.recommendation
      } catch {
        // Saved feedback remains available when the recommendation cannot be loaded.
      }
    }
  } catch (failure) {
    if (request !== detailRequest) return
    detail.value = null
    error.value = errorMessage(failure, 'This feedback is unavailable.')
  } finally {
    if (request === detailRequest) detailLoading.value = false
  }
}

async function perform(action: () => Promise<void>, message: string) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    queueCounts.value = undefined
    await action()
    if (!error.value) notice.value = message
  } catch (failure) {
    error.value = errorMessage(failure, 'The feedback could not be saved.')
  } finally {
    busy.value = false
  }
}

function triage() {
  const record = detail.value
  if (!record) return
  return perform(async () => {
    const { status, sentiment, priority, department_id, service_category_id } = record
    await api.put('/api/v1/feedback/' + record.reference + '/triage', { status, sentiment, priority, department_id, service_category_id })
    await load(page.value)
    await open(record.reference)
  }, 'Triage saved.')
}

function addNote() {
  const reference = detail.value?.reference
  if (!reference) return
  return perform(async () => {
    await api.post('/api/v1/feedback/' + reference + '/notes', { note: note.value })
    await open(reference)
  }, 'Note added.')
}

function applyBulk() {
  return perform(async () => {
    await api.put('/api/v1/feedback/bulk', { references: checked.value, status: bulkStatus.value })
    await load(page.value)
  }, 'Selected feedback updated.')
}

function submitEntry() {
  return perform(async () => {
    const request = followUp.value
      ? { ...entry.value, create_case: true, follow_up_department_ids: followUpDepartments.value }
      : entry.value
    const payload = JSON.stringify(request)
    if (payload !== lastManualPayload) {
      manualKey = crypto.randomUUID()
      lastManualPayload = payload
    }
    const { data } = await api.post<{ reference: string }>('/api/v1/feedback/staff', request, { headers: { 'Idempotency-Key': manualKey } })
    entry.value.message = ''
    entry.value.contact_mobile = ''
    followUp.value = false
    followUpDepartments.value = []
    lastManualPayload = ''
    manualKey = ''
    intakeForm.value = false
    await load()
    await open(data.reference)
  }, 'Feedback recorded.')
}
async function getAttachment(reference: string) {
  try {
    const { data } = await api.get<{ url: string }>('/api/v1/feedback/' + reference + '/attachment/link')
    window.location.assign(data.url)
  } catch (failure) {
    error.value = errorMessage(failure, 'Could not open the attachment.')
  }
}

const translation = ref<{ reference: string; locale: string; text: string }>()
const translationLocale = ref('en')
const safeToProcess = ref(false)
const translating = ref(false)
watch(() => detail.value?.reference, () => {
  translation.value = undefined
  safeToProcess.value = false
})

async function translate(reference: string) {
  if (translating.value || !safeToProcess.value) return
  translating.value = true
  translation.value = undefined
  error.value = ''
  try {
    const { data } = await api.post<{ text: string; locale: string }>('/api/v1/feedback/' + reference + '/translation', {
      locale: translationLocale.value, safe_to_process: true,
    })
    if (detail.value?.reference === reference) translation.value = { ...data, reference }
  } catch (failure) {
    error.value = errorMessage(failure, 'Local translation is unavailable.')
  } finally {
    translating.value = false
  }
}

</script>

<template>
  <header class="queue-heading">
    <div>
      <h1>Feedback inbox</h1>
      <p class="feedback-caption">Filter incoming feedback and select a message to review.</p>
    </div>
    <div class="button-row">
      <button v-if="intakeBranches.length" class="primary" @click="closeDetail(); intakeForm = !intakeForm">Record feedback</button>
      <RouterLink class="secondary workspace-action" to="/feedback-analysis">AI classification review</RouterLink>
      <RouterLink v-if="canManageChannels" class="secondary workspace-action" to="/feedback-channels">Feedback channels</RouterLink>
    </div>
  </header>
  <p v-if="error && !intakeForm" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>

  <ActionDialog v-if="intakeForm" title="Record feedback" :busy="busy" :error="error" @dismiss="intakeForm = false">
  <form class="task-form staff-intake" @submit.prevent="submitEntry">
    <p class="form-help">Only include a mobile number if the customer agreed to follow-up.</p>
    <div class="task-fields">
      <label>Source<select v-model="entry.source"><option value="manual">Staff entry</option><option value="telephone">Telephone</option></select></label>
      <label>Branch<select v-model="entry.branch_id" required @change="entry.department_id = null; followUp = false; followUpDepartments = []"><option :value="null" disabled>Select a branch</option><option v-for="item in intakeBranches" :key="item.id" :value="item.id">{{ item.name }}</option></select></label>
      <label>Intake department<select v-model="entry.department_id"><option :value="null">Unassigned</option><option v-for="item in entryDepartments" :key="item.id" :value="item.id">{{ item.name }}</option></select></label>
      <label>Language<select v-model="entry.language"><option value="en">English</option><option value="ta">Tamil</option></select></label>
      <label>Mobile number (optional)<input v-model="entry.contact_mobile" type="tel" autocomplete="off" maxlength="32"></label>
      <label>Rating (optional)<select v-model="entry.rating"><option :value="null">No rating</option><option v-for="value in 5" :key="value" :value="value">{{ value }} / 5</option></select></label>
    </div>
    <label>Feedback<textarea v-model="entry.message" required minlength="5" maxlength="4000" rows="4"></textarea></label>
    <label v-if="entry.branch_id && caseCreationBranches.includes(entry.branch_id)" class="check-label">
      <input v-model="followUp" type="checkbox"> Open a follow-up case
    </label>
    <fieldset v-if="followUp" class="task-fields">
      <legend>Departments responsible for follow-up</legend>
      <p>Select up to 10 departments. Each receives a ticket under the same case. Leave empty to open a case without tickets.</p>
      <label v-for="item in entryDepartments" :key="item.id" class="check-label">
        <input v-model="followUpDepartments" type="checkbox" :value="item.id"
          :disabled="followUpDepartments.length >= 10 && !followUpDepartments.includes(item.id)"> {{ item.name }}
      </label>
    </fieldset>
    <div class="button-row">
      <Button variant="secondary" :disabled="busy" @click="intakeForm = false">Cancel</Button>
      <Button type="submit" :loading="busy">{{ followUp ? 'Save feedback and open case' : 'Save feedback' }}</Button>
    </div>
  </form>
  </ActionDialog>


  <div v-if="!intakeForm" class="staff-feedback-split staff-inbox-split">
  <section class="staff-b3-stack staff-feedback-queue" aria-label="Feedback list">
  <SegmentedTabs :model-value="queueTab" :tabs="queueTabs" label="Feedback queue" @update:model-value="selectQueue">
  <form class="inbox-toolbar" @submit.prevent="load()">
    <label>Search feedback <input ref="inboxSearch" v-model="filters.q" type="search" maxlength="120"
      placeholder="Keywords or reference" @input="scheduleSearch"></label>
    <div class="ui-actions" aria-label="Quick filters">
      <Popover v-for="filter in quickFilters" :key="filter.key" :label="filter.label">
        <template #default="{ close }">
          <label>{{ filter.label }}
            <select :value="filters[filter.key]" @change="changeQuickFilter(filter.key, $event); close(true)">
              <option value="">All</option>
              <option v-for="option in filter.values" :key="option" :value="option">{{ label(option) }}</option>
            </select>
          </label>
        </template>
      </Popover>
    </div>
    <details class="inbox-more-filters">
      <summary>More filters</summary>
      <div class="feedback-filters">
        <label>Branch<select v-model="filters.branch_id" @change="filters.department_id = ''; load()"><option value="">All branches</option><option v-for="item in directory.branches" :key="item.id" :value="String(item.id)">{{ item.name }}</option></select></label>
        <label>Department<select @change="load()" v-model="filters.department_id"><option value="">All departments</option><option v-for="item in filterDepartments" :key="item.id" :value="String(item.id)">{{ item.name }}</option></select></label>
        <label>Status<select @change="load()" v-model="filters.status"><option value="">All statuses</option><option v-for="value in statuses" :key="value" :value="value">{{ label(value) }}</option></select></label>
        <label>From<input @change="load()" v-model="filters.from" type="date"></label>
        <label>To<input @change="load()" v-model="filters.to" type="date" :min="filters.from || undefined"></label>
      </div>
    </details>
    <ul v-if="chips.length" class="queue-chips" aria-label="Active feedback filters">
      <li v-for="chip in chips" :key="chip.key">
        <FilterChip :label="chip.text" removable @remove="removeFilter(chip.key)" />
      </li>
    </ul>
    <div class="view-switch" role="group" aria-label="Feedback view">
      <button type="button" :aria-pressed="view === 'list'" @click="view = 'list'">List</button>
      <button type="button" :aria-pressed="view === 'kanban'" @click="view = 'kanban'">Kanban</button>
    </div>
  </form>
  <div v-if="loading" role="status"><span class="sr-only">Loading feedback…</span><span class="staff-skeleton" aria-hidden="true"></span></div>
  <EmptyState v-else-if="!feedback.length && !error" title="No feedback matches the selected filters." icon="inbox" />
  <template v-else>
    <form v-if="checked.length" @submit.prevent="applyBulk">
      <BulkBar :count="checked.length">
        <label>Status for selected<select v-model="bulkStatus"><option v-for="value in statuses" :key="value" :value="value">{{ label(value) }}</option></select></label>
        <button class="primary" :disabled="busy">Update {{ checked.length }} selected</button>
      </BulkBar>
    </form>
    <ul v-if="view === 'list'" class="ui-card staff-feedback-list" aria-label="Feedback records">
      <ListRow v-for="record in feedback" :key="record.reference" :selected="detail?.reference === record.reference">
        <template #leading>
          <div class="staff-feedback-leading">
            <label v-if="canBulkTriage" class="check-label">
              <input v-model="checked" type="checkbox" :value="record.reference"><span class="sr-only">Select feedback {{ record.reference }}</span>
            </label>
            <span class="ui-icon-tile"><Icon :name="feedbackSourceIcon(record.source)" /></span>
          </div>
        </template>
        <button type="button" class="text-button staff-two-lines" :aria-pressed="detail?.reference === record.reference"
          @click="open(record.reference)">{{ record.preview }}</button>
        <small class="staff-record-meta">
          <span :title="record.reference">{{ shortReference('FB', record.reference) }}</span> · {{ label(record.source) }}
          <template v-if="formatDate(record.created_at)"> · <time :datetime="record.created_at">{{ formatDate(record.created_at) }}</time></template>
        </small>
        <template #trailing>
          <div class="staff-feedback-badges"><StatusBadge :label="label(record.priority)" :tone="priorityTone(record.priority)" />
            <StatusBadge :label="label(record.sentiment)" :tone="record.sentiment === 'unclassified' ? 'neutral' : 'accent'" />
          </div>
        </template>
      </ListRow>
    </ul>
    <div v-else class="kanban-board structure-editor">
      <section v-for="lane in lanes" :key="lane.status" class="panel board-lane">
        <div class="board-lane-heading"><h2>{{ label(lane.status) }}</h2><span class="lane-count" :aria-label="lane.rows.length + ' on this page'">{{ lane.rows.length }}</span></div>
        <p v-if="!lane.rows.length" class="lane-empty">No feedback on this page</p>
        <ul v-else class="record-list">
          <li v-for="record in lane.rows" :key="record.reference">
            <button class="text-button feedback-message" @click="open(record.reference)">{{ record.preview }}</button>
            <span>{{ branchName(record.branch_id) }} · {{ label(record.priority) }}</span>
          </li>
        </ul>
      </section>
    </div>
  </template>
  <nav v-if="page > 1 || hasMore" class="button-row" aria-label="Feedback pages">
    <button class="secondary" :disabled="page === 1 || loading" @click="load(page - 1)">Previous</button>
    <span>Page {{ page }}</span>
    <button class="secondary" :disabled="!hasMore || loading" @click="load(page + 1)">Next</button>
  </nav>
  </SegmentedTabs>
  </section>
  <div v-if="detailLoading" class="ui-card staff-preview" role="status"><span class="sr-only">Loading feedback detail…</span><span class="staff-skeleton" aria-hidden="true"></span></div>
  <section v-else-if="detail" class="panel feedback-detail staff-preview" aria-label="Feedback detail">
    <div class="section-heading"><h2 ref="detailHeading" tabindex="-1">Feedback detail</h2>
      <StatusBadge :label="label(detail.priority) + ' priority'" :tone="priorityTone(detail.priority)" /><button class="secondary" @click="closeDetail">Close detail</button></div>
    <p>{{ branchName(detail.branch_id) }} · {{ label(detail.source) }}<template v-if="formatDate(detail.created_at)"> · <time :datetime="detail.created_at">{{ formatDate(detail.created_at) }}</time></template></p>
    <p><code :title="detail.reference">{{ shortReference('FB', detail.reference) }}</code></p>
    <blockquote class="feedback-message staff-feedback-quote">{{ detail.message }}</blockquote>
    <section class="case-progress" aria-label="Feedback follow-up">
      <h3>Follow-up</h3>
      <template v-if="detail.case_reference">
        <p>The case owner coordinates follow-up. Departments record their work on the linked tickets.</p>
        <RouterLink :to="{ path: '/casework', query: { case: detail.case_reference } }">Open linked case</RouterLink>
      </template>
      <template v-else-if="detail.can_create_case">
        <p>No case is linked yet. Open a case if this feedback needs follow-up.</p>
        <RouterLink class="ui-button ui-button--primary" :to="{ path: '/casework', query: { feedback: detail.reference } }">Create case</RouterLink>
      </template>
      <p v-else>Follow-up details will appear here when you have access to the linked case.</p>
    </section>
    <dl v-if="detail.question_answers.length">
      <div v-for="item in detail.question_answers" :key="item.id">
        <dt>{{ item.question }}</dt><dd>{{ item.answer }}</dd>
      </div>
    </dl>
    <details v-if="detail.translation_enabled" class="feedback-translation">
      <summary>Local translation</summary>
      <label>Translate to
        <select v-model="translationLocale" :disabled="translating">
          <option value="en">English</option><option value="ta">தமிழ்</option>
        </select>
      </label>
      <label class="check-label">
        <input v-model="safeToProcess" type="checkbox" :disabled="translating">
        I reviewed this text for personal and clinical details and approved it for local processing.
      </label>
      <button type="button" class="secondary" :disabled="translating || !safeToProcess" @click="translate(detail.reference)">Translate feedback</button>
      <p v-if="translating" role="status">Translating…</p>
      <div v-if="translation?.reference === detail.reference">
        <p role="status">Model translation. Verify it against the original.</p>
        <p class="feedback-message" :lang="translation.locale">{{ translation.text }}</p>
      </div>
    </details>
    <p v-if="detail.attachment">
      <button type="button" class="text-button" @click="getAttachment(detail.reference)">Download attachment</button>
      <span> {{ detail.attachment.name }}</span>
    </p>
    <p v-if="detail.contact_mobile">Mobile number {{ detail.contact_mobile }}</p>
    <p v-if="detail.contact_email">Contact email {{ detail.contact_email }}<template v-if="detail.contact_verified"> · Verified at submission</template></p>
    <p v-if="detail.consent_version">Consent version {{ detail.consent_version }}</p>
    <section class="case-progress" aria-label="Feedback classification">
      <h3>Classification</h3>
      <dl class="feedback-classification">
        <div><dt>Rating</dt><dd>{{ detail.rating === null ? 'No rating supplied' : detail.rating + ' / 5' }}</dd></div>
        <div><dt>Priority</dt><dd>{{ label(detail.priority) }}</dd></div>
        <div><dt>Sentiment</dt><dd>{{ detail.sentiment !== 'unclassified' ? label(detail.sentiment) : recommendation ? label(recommendation.sentiment) + ' (suggested)' : detail.analysis_state === 'failed' ? 'Analysis unavailable' : detail.analysis_state ? 'Awaiting classification' : 'Not classified' }}</dd></div>
        <div><dt>Category</dt><dd>{{ directory.categories.find(category => category.id === detail?.service_category_id)?.category ?? 'No category assigned' }}</dd></div>
      </dl>
      <p v-if="detail.rating !== null && detail.rating <= 2">{{ detail.status === 'new' && detail.priority === 'normal' ? 'Older intake record. Edit triage to apply the high priority suggested by the rating.' : 'Ratings of 1 or 2 start at high priority.' }}</p>
      <p v-if="recommendation">From feedback context · {{ label(recommendation.sentiment) }} · {{ label(recommendation.priority) }} priority</p>
      <p v-else-if="detail.analysis_state && !['ready', 'reviewed', 'failed'].includes(detail.analysis_state)">Analysis is queued or running.</p>
      <div class="button-row">
        <button v-if="detail.can_triage && !editingTriage" type="button" class="secondary" @click="editTriage">Classify manually</button>
        <button v-if="!editingTriage && detail.analysis_state && !recommendation" type="button" class="secondary" @click="open(detail.reference)">Refresh classification</button>
        <RouterLink v-if="recommendation" :to="{ path: '/feedback-analysis', query: { record: detail.reference } }">View classification details</RouterLink>
      </div>
    </section>
    <form v-if="detail.can_triage && editingTriage" class="feedback-filters" @submit.prevent="triage">
      <label>Status<select v-model="detail.status"><option v-for="value in statuses" :key="value" :value="value">{{ label(value) }}</option></select></label>
      <label>Sentiment<select v-model="detail.sentiment"><option v-for="value in sentiments" :key="value" :value="value">{{ label(value) }}</option></select></label>
      <label>Priority<select v-model="detail.priority"><option v-for="value in priorities" :key="value" :value="value">{{ label(value) }}</option></select></label>
      <label>Department<select v-model="detail.department_id" @change="detail.service_category_id = null"><option :value="null">Unassigned</option><option v-for="item in detailDepartments" :key="item.id" :value="item.id">{{ item.name }}</option></select></label>
      <label>Category<select v-model="detail.service_category_id"><option :value="null">Unclassified</option><option v-for="item in detailCategories" :key="item.id" :value="item.id">{{ item.service }} · {{ item.category }}</option></select></label>
      <button class="primary" :disabled="busy">Save triage</button>
      <button type="button" class="secondary" @click="open(detail.reference)">Cancel edit</button>
    </form>
    <h3 v-if="detail.duplicates.length">Possible duplicates</h3>
    <ul v-if="detail.duplicates.length" class="record-list">
      <li v-for="item in detail.duplicates" :key="item.reference"><button class="text-button" @click="open(item.reference)" :title="item.reference">{{ shortReference('FB', item.reference) }}</button><span>{{ label(item.status) }}</span></li>
    </ul>
    <h3>Activity and internal notes</h3>
    <ul class="record-list">
      <li v-for="(event, index) in detail.events" :key="index"><span>{{ event.note ?? label(event.action) }}</span><time v-if="formatDate(event.occurred_at)" :datetime="event.occurred_at">{{ formatDate(event.occurred_at) }}</time></li>
    </ul>
    <form v-if="detail.can_triage" @submit.prevent="addNote">
      <label>Internal note<textarea v-model="note" maxlength="2000" rows="3"></textarea></label>
      <button class="secondary" :disabled="busy || !note.trim()">Add note</button>
    </form>
  </section>
  <aside v-else class="ui-card staff-preview staff-preview-empty" aria-label="Feedback preview">
    <EmptyState title="Select feedback to preview" icon="inbox" />
  </aside>
  </div>
</template>

<style scoped>
.staff-inbox-split .staff-preview { min-width: 0; overflow-wrap: anywhere; }
@media (min-width: 75rem) { .staff-inbox-split { grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); } }
.feedback-classification { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); gap: .75rem; }
.feedback-classification dt { color: var(--muted); }
.feedback-classification dd { margin: 0; font-weight: 650; overflow-wrap: anywhere; }
.feedback-translation > label { margin-block: .75rem; }
.feedback-translation .check-label input { flex-shrink: 0; }
</style>
