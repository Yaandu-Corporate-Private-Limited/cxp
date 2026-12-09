<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../session'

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
const route = useRoute()
const statuses = ['new', 'reviewed', 'dismissed']
const sentiments = ['unclassified', 'positive', 'neutral', 'negative', 'mixed']
const priorities = ['low', 'normal', 'high', 'urgent']
const sources = ['direct', 'qr', 'widget', 'manual', 'telephone', 'webhook']
const directory = ref<{ branches: Branch[]; departments: Department[]; categories: Category[] }>({ branches: [], departments: [], categories: [] })
const feedback = ref<Feedback[]>([])
const lanes = computed(() => statuses.map(status => ({ status, rows: feedback.value.filter(item => item.status === status) })))
const filters = ref({ q: '', branch_id: '', department_id: '', source: '', status: '', sentiment: '', priority: '', from: '', to: '' })
const appliedFilters = ref({ ...filters.value })
const advancedFiltersOpen = ref(false)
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
  detail.value = null
  await nextTick()
  inboxSearch.value?.focus()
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

function formatDate(value: string) {
  return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
}

async function load(targetPage = 1) {
  loading.value = true
  error.value = ''
  try {
    const requested = { ...filters.value }
    const params = { ...Object.fromEntries(Object.entries(requested).filter(([, value]) => value !== '')), page: targetPage }
    const { data } = await api.get<{ data: Feedback[]; has_more: boolean; intake_branches: number[]; case_creation_branches: number[]; can_bulk_triage: boolean; can_manage_channels: boolean }>('/api/v1/feedback', { params })
    appliedFilters.value = requested
    feedback.value = data.data
    hasMore.value = data.has_more
    intakeBranchIds.value = data.intake_branches
    canBulkTriage.value = data.can_bulk_triage
    caseCreationBranches.value = data.case_creation_branches
    canManageChannels.value = data.can_manage_channels
    page.value = targetPage
    checked.value = []
  } catch (failure) {
    error.value = errorMessage(failure, 'The feedback could not be loaded.')
  } finally {
    loading.value = false
  }
}

function removeFilter(key: FilterKey) {
  filters.value = { ...appliedFilters.value, [key]: '' }
  if (key === 'branch_id') filters.value.department_id = ''
  void load()
}

onMounted(async () => {
  try {
    directory.value = (await api.get('/api/v1/organisation/structure')).data
    if (typeof route.query.status === 'string' && statuses.includes(route.query.status)) filters.value.status = route.query.status
    await load()
    if (typeof route.query.record === 'string' && /^[0-9A-Z]{26}$/.test(route.query.record)) await open(route.query.record)
  } catch (failure) {
    error.value = errorMessage(failure, 'The organisation directory could not be loaded.')
    loading.value = false
  }
})

async function open(reference: string) {
  intakeForm.value = false
  error.value = ''
  note.value = ''
  editingTriage.value = false
  recommendation.value = null
  try {
    detail.value = (await api.get<{ data: Detail }>('/api/v1/feedback/' + reference)).data.data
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
    detail.value = null
    error.value = errorMessage(failure, 'This feedback is unavailable.')
  }
}

async function perform(action: () => Promise<void>, message: string) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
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
    <h1>Feedback inbox</h1>
    <div class="button-row">
      <button v-if="intakeBranches.length" class="primary" @click="intakeForm = !intakeForm; detail = null">Record feedback</button>
      <RouterLink class="secondary workspace-action" to="/feedback-analysis">AI classification review</RouterLink>
      <RouterLink v-if="canManageChannels" class="secondary workspace-action" to="/feedback-channels">Feedback channels</RouterLink>
    </div>
  </header>
  <p v-if="error" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>

  <form v-if="intakeForm" class="panel task-form workspace-reveal" @submit.prevent="submitEntry">
    <h2>Record feedback</h2>
    <p>Capture feedback received in person or by telephone. Open a case when follow-up is needed.</p>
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
    <div class="button-row"><button class="primary" :disabled="busy">{{ followUp ? 'Save feedback and open case' : 'Save feedback' }}</button><button type="button" class="secondary" @click="intakeForm = false">Cancel</button></div>
  </form>

  <section v-if="detail" class="panel feedback-detail structure-editor">
    <div class="section-heading"><h2 ref="detailHeading" tabindex="-1">Feedback detail</h2><button class="secondary" @click="closeDetail">Close detail</button></div>
    <p>{{ branchName(detail.branch_id) }} · {{ label(detail.source) }} · {{ formatDate(detail.created_at) }}</p>
    <p><code>{{ detail.reference }}</code></p>
    <p class="feedback-message">{{ detail.message }}</p>
    <section class="case-progress" aria-label="Feedback follow-up">
      <h3>Follow-up</h3>
      <template v-if="detail.case_reference">
        <p>The case owner coordinates follow-up. Departments record their work on the linked tickets.</p>
        <RouterLink :to="{ path: '/casework', query: { case: detail.case_reference } }">Open linked case</RouterLink>
      </template>
      <template v-else-if="detail.can_create_case">
        <p>No case is linked yet. Open a case if this feedback needs follow-up.</p>
        <RouterLink :to="{ path: '/casework', query: { feedback: detail.reference } }">Open or create case</RouterLink>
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
        <button v-if="detail.can_triage && !editingTriage" type="button" class="secondary" @click="editTriage">Edit triage</button>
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
      <li v-for="item in detail.duplicates" :key="item.reference"><button class="text-button" @click="open(item.reference)">{{ item.reference }}</button><span>{{ label(item.status) }}</span></li>
    </ul>
    <h3>Activity and internal notes</h3>
    <ul class="record-list">
      <li v-for="(event, index) in detail.events" :key="index"><span>{{ event.note ?? label(event.action) }}</span><time>{{ formatDate(event.occurred_at) }}</time></li>
    </ul>
    <form v-if="detail.can_triage" @submit.prevent="addNote">
      <label>Internal note<textarea v-model="note" maxlength="2000" rows="3"></textarea></label>
      <button class="secondary" :disabled="busy || !note.trim()">Add note</button>
    </form>
  </section>

  <template v-if="!detail && !intakeForm">
  <form class="panel inbox-toolbar structure-editor" @submit.prevent="load(); advancedFiltersOpen = false">
    <div class="inbox-search">
    <label>Search feedback <input ref="inboxSearch" v-model="filters.q" type="search" maxlength="120" placeholder="Keywords or reference"></label>
      <button type="submit" class="secondary" :disabled="loading">Apply filters</button>
      <button type="button" class="secondary" :aria-expanded="advancedFiltersOpen" aria-controls="feedback-filters" @click="advancedFiltersOpen = !advancedFiltersOpen">Filters</button>
    </div>
    <div v-show="advancedFiltersOpen" id="feedback-filters" class="feedback-filters">
      <label>Branch<select v-model="filters.branch_id" @change="filters.department_id = ''"><option value="">All branches</option><option v-for="item in directory.branches" :key="item.id" :value="String(item.id)">{{ item.name }}</option></select></label>
      <label>Department<select v-model="filters.department_id"><option value="">All departments</option><option v-for="item in filterDepartments" :key="item.id" :value="String(item.id)">{{ item.name }}</option></select></label>
      <label>Source<select v-model="filters.source"><option value="">All sources</option><option v-for="value in sources" :key="value" :value="value">{{ label(value) }}</option></select></label>
      <label>Status<select v-model="filters.status"><option value="">All statuses</option><option v-for="value in statuses" :key="value" :value="value">{{ label(value) }}</option></select></label>
      <label>Sentiment<select v-model="filters.sentiment"><option value="">All sentiments</option><option v-for="value in sentiments" :key="value" :value="value">{{ label(value) }}</option></select></label>
      <label>Priority<select v-model="filters.priority"><option value="">All priorities</option><option v-for="value in priorities" :key="value" :value="value">{{ label(value) }}</option></select></label>
      <label>From<input v-model="filters.from" type="date"></label>
      <label>To<input v-model="filters.to" type="date" :min="filters.from || undefined"></label>
    </div>
    <ul v-if="chips.length" class="queue-chips" aria-label="Active feedback filters">
      <li v-for="chip in chips" :key="chip.key">
        <button type="button" :aria-label="'Remove filter ' + chip.text" :disabled="loading" @click="removeFilter(chip.key)">{{ chip.text }} <span aria-hidden="true">×</span></button>
      </li>
    </ul>
  </form>

  <div class="view-switch structure-editor" role="group" aria-label="Feedback view">
    <button :aria-pressed="view === 'list'" @click="view = 'list'">List</button>
    <button :aria-pressed="view === 'kanban'" @click="view = 'kanban'">Kanban</button>
  </div>
  <p v-if="loading" role="status">Loading feedback…</p>
  <p v-else-if="!feedback.length">No feedback matches the selected filters.</p>
  <template v-else>
    <form v-if="checked.length" class="button-row structure-editor" @submit.prevent="applyBulk">
      <label>Status for selected<select v-model="bulkStatus"><option v-for="value in statuses" :key="value" :value="value">{{ label(value) }}</option></select></label>
      <button class="primary" :disabled="busy">Update {{ checked.length }} selected</button>
    </form>
    <ul v-if="view === 'list'" class="record-list feedback-records">
      <li v-for="record in feedback" :key="record.reference">
        <label v-if="canBulkTriage" class="check-label"><input v-model="checked" type="checkbox" :value="record.reference"><span class="sr-only">Select feedback {{ record.reference }}</span></label>
        <div>
          <button class="text-button feedback-message" @click="open(record.reference)">{{ record.preview }}</button>
          <p>{{ branchName(record.branch_id) }} · {{ label(record.source) }} · {{ formatDate(record.created_at) }}</p>
        </div>
        <span class="queue-status" :class="{ 'queue-urgent': record.priority === 'urgent' || record.priority === 'high' }">{{ label(record.status) }} · {{ label(record.sentiment) }} · {{ label(record.priority) }}</span>
      </li>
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
  </template>
</template>

<style scoped>
.feedback-classification { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); gap: .75rem; }
.feedback-classification dt { color: var(--muted); }
.feedback-classification dd { margin: 0; font-weight: 650; overflow-wrap: anywhere; }
.feedback-translation > label { margin-block: .75rem; }
.feedback-translation .check-label input { flex-shrink: 0; }
</style>
