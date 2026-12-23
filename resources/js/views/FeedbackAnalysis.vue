<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import Icon from '../components/Icon.vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../session'
import { shortReference, useStaffDate } from '../staff-display'
import EmptyState from '../components/staff-ui/EmptyState.vue'
import ListRow from '../components/staff-ui/ListRow.vue'
import SegmentedTabs from '../components/staff-ui/SegmentedTabs.vue'
import StatusBadge from '../components/staff-ui/StatusBadge.vue'

type Target = { department_id: number; department: string; category_id: number | null; category: string | null }
type Aspect = { topic: string; sentiment: string; department_id: number | null; category_id: number | null }
type Classification = { sentiment: string; priority: string; aspects: Aspect[] }
type Recommendation = Classification & { provider: string; provider_version: string; confidence?: number | null; language: string; flags: string[]; requires_review: boolean }
type Review = Classification & { decision: string; reason?: string }
type Item = { reference: string; branch_id: number; state: string; critical_hint: boolean; requires_review: boolean; provider: string | null }
type Detail = { reference: string; suggested_priority?: string | null; case_reference: string | null; state: string; message: string; can_review: boolean; can_retry: boolean; revision: number; recommendation: Recommendation | null; review: Review | null; history: { revision: number; decision: string; created_at: string; review: Review }[]; targets: Target[]; topics: string[] }

const route = useRoute()
const formatDate = useStaffDate()
const queueCounts = ref<Record<string, number>>()
const queueTabs = computed(() => [{ id: 'all', label: 'All' }, { id: 'pending', label: 'Queued' }, { id: 'reviewed', label: 'Reviewed' }]
  .map(tab => ({ ...tab, count: queueCounts.value?.[tab.id] })))
const detailLoading = ref(false)
let detailRequest = 0
let queueRequest = 0

function selectQueue(id: string) {
  state.value = id === 'all' ? '' : id
  void load()
}
const items = ref<Item[]>([])
const branches = ref<{ id: number; name: string }[]>([])
const detail = ref<Detail | null>(null)
const confidencePercent = computed(() => {
  const value = detail.value?.recommendation?.confidence
  return typeof value === 'number' && value >= 0 && value <= 1 ? Math.round(value * 100) : null
})
const reviewHeading = ref<HTMLElement>()
const queueHeading = ref<HTMLElement>()
const routingGroups = computed(() => {
  const aspects = detail.value?.recommendation?.aspects ?? []
  return [
    { label: 'Suggested departments', aspects: aspects.filter(aspect => aspect.department_id !== null) },
    { label: 'Needs routing', aspects: aspects.filter(aspect => aspect.department_id === null) },
  ].filter(group => group.aspects.length)
})
const edit = ref<Classification | null>(null)
const decision = ref('accepted')
const editingReview = ref(false)
const reason = ref('')
const state = ref('')
const page = ref(1)
const hasMore = ref(false)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const states = ['pending', 'processing', 'ready', 'reviewed', 'failed']
const sentiments = ['unclassified', 'positive', 'neutral', 'negative', 'mixed']
const priorities = ['normal', 'high', 'urgent']
const departments = computed(() => [...new Map(detail.value?.targets.map(target => [target.department_id, target.department]) ?? [])])
const critical = computed(() => detail.value?.recommendation?.flags.includes('critical_safety') ?? false)

function label(value: string) {
  return ({
    pending: 'Queued', ready: 'Ready for review', critical_safety: 'Safety concern', sensitive_redacted: 'Sensitive data detected',
    untrusted_instructions: 'Instructions in feedback', rules: 'Private rules service', rules_fallback: 'Local rules fallback', ollama: 'Private model',
    en: 'English', ta: 'Tamil', mixed: 'Mixed',
  } as Record<string, string>)[value] ?? value.charAt(0).toUpperCase() + value.slice(1)
}

function targetName(aspect: Aspect) {
  const target = detail.value?.targets.find(item => item.department_id === aspect.department_id
    && (aspect.category_id === null || item.category_id === aspect.category_id))
  if (!target) return 'Unassigned'
  return aspect.category_id && target.category && target.category !== target.department
    ? target.department + ' · ' + target.category
    : target.department
}

async function load(targetPage = 1) {
  const request = ++queueRequest
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get<{ data: Item[]; has_more: boolean }>('/api/v1/feedback-analysis', { params: { state: state.value || undefined, page: targetPage } })
    if (request !== queueRequest) return
    queueCounts.value = undefined
    if (!state.value && targetPage === 1) {
      queueCounts.value = data.has_more ? undefined : {
        all: data.data.length,
        pending: data.data.filter(item => item.state === 'pending').length,
        reviewed: data.data.filter(item => item.state === 'reviewed').length,
      }
    }
    if (detail.value && !data.data.some(item => item.reference === detail.value?.reference)) {
      detail.value = null
    }
    items.value = data.data
    hasMore.value = data.has_more
    page.value = targetPage
  } catch (failure) {
    if (request === queueRequest) error.value = errorMessage(failure, 'The analysis queue could not be loaded.')
  } finally {
    if (request === queueRequest) loading.value = false
  }
}

onMounted(async () => {
  try {
    const [structure] = await Promise.all([
      api.get('/api/v1/organisation/structure', { params: { options: 'branches' } }),
      load(),
    ])
    branches.value = structure.data.branches
    if (typeof route.query.record === 'string' && /^[0-9A-Z]{26}$/.test(route.query.record)) await open(route.query.record)
  } catch (failure) {
    error.value = errorMessage(failure, 'The organisation directory could not be loaded.')
    loading.value = false
  }
})

function resetReview() {
  const original = detail.value?.review ?? detail.value?.recommendation
  edit.value = original ? { sentiment: original.sentiment, priority: original.priority, aspects: original.aspects.map(aspect => ({ ...aspect })) } : null
  reason.value = ''
}

const hasPrioritySuggestion = computed(() => detail.value?.suggested_priority === 'high' &&
  (detail.value.review ?? detail.value.recommendation)?.priority === 'normal')

function applySuggestedPriority() {
  resetReview()
  if (!edit.value) return
  edit.value.priority = 'high'
  decision.value = 'corrected'
  editingReview.value = true
}

async function open(reference: string) {
  const request = ++detailRequest
  detailLoading.value = true
  error.value = ''
  try {
    const { data } = await api.get<{ data: Detail }>('/api/v1/feedback-analysis/' + reference)
    if (request !== detailRequest) return
    detailLoading.value = false
    detail.value = data.data
    decision.value = 'accepted'
    editingReview.value = false
    resetReview()
    await nextTick()
    reviewHeading.value?.focus()
  } catch (failure) {
    if (request !== detailRequest) return
    detail.value = null
    error.value = errorMessage(failure, 'This analysis is unavailable.')
  } finally {
    if (request === detailRequest) detailLoading.value = false
  }
}

async function closeReview() {
  ++detailRequest
  detailLoading.value = false
  detail.value = null
  error.value = ''
  notice.value = ''
  await nextTick()
  queueHeading.value?.focus()
}

async function save() {
  if (!detail.value || !edit.value || busy.value) return
  const record = detail.value
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await api.put('/api/v1/feedback-analysis/' + record.reference + '/review', {
      ...edit.value, revision: record.revision, decision: decision.value, reason: reason.value || null,
    })
    queueCounts.value = undefined
    await load(page.value)
    await open(record.reference)
    notice.value = 'Review saved.'
  } catch (failure) {
    error.value = errorMessage(failure, 'Review could not be saved. Refresh the record and try again.')
  } finally {
    busy.value = false
  }
}

async function retry() {
  if (!detail.value || busy.value) return
  const reference = detail.value.reference
  busy.value = true
  error.value = ''
  try {
    await api.post('/api/v1/feedback-analysis/' + reference + '/retry')
    queueCounts.value = undefined
    await load(page.value)
    await open(reference)
    notice.value = 'Classification queued.'
  } catch (failure) {
    error.value = errorMessage(failure, 'The classification could not be queued.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <header class="queue-heading review-title">
    <div>
      <h1 ref="queueHeading" tabindex="-1">AI classification review</h1>
      <p class="feedback-caption">Review suggestions before accepting or correcting a classification.</p>
    </div>
    <button class="secondary" :disabled="loading" @click="load()">Refresh queue</button>
  </header>
  <p v-if="error" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>


  <div class="staff-feedback-split">
    <section class="staff-b3-stack staff-feedback-queue" aria-label="Analysis queue">
    <SegmentedTabs :model-value="['pending', 'reviewed'].includes(state) ? state : 'all'" :tabs="queueTabs" label="Analysis queue" @update:model-value="selectQueue">
    <form class="feedback-filters review-state" @submit.prevent="load()">
      <label>Analysis state
        <select v-model="state" @change="load()">
          <option value="">All states</option>
          <option v-for="value in states" :key="value" :value="value">{{ label(value) }}</option>
        </select>
      </label>
    </form>

    <div v-if="loading" role="status"><span class="sr-only">Loading analysis queue…</span><span class="staff-skeleton" aria-hidden="true"></span></div>
    <EmptyState v-else-if="items.length === 0 && !error" title="No feedback analysis matches the selected state." icon="inbox" />
    <ul v-else class="ui-card staff-feedback-list">
      <ListRow v-for="item in items" :key="item.reference" :selected="detail?.reference === item.reference">
        <template #leading><span class="ui-icon-tile"><Icon name="inbox" /></span></template>
        <button type="button" class="text-button" :aria-label="'Review feedback ' + item.reference"
          :title="item.reference" :aria-pressed="detail?.reference === item.reference" @click="open(item.reference)">{{ shortReference('FB', item.reference) }}</button>
        <small v-if="branches.some(branch => branch.id === item.branch_id)" class="staff-record-meta">{{ branches.find(branch => branch.id === item.branch_id)?.name }}</small>
        <strong v-if="item.critical_hint" class="error">Safety concern</strong>
        <span v-else-if="item.requires_review && item.state === 'ready'">Review required</span>
        <template #trailing><StatusBadge :label="label(item.state)" :tone="item.state === 'reviewed' ? 'success' : item.state === 'failed' ? 'danger' : 'neutral'" /></template>
      </ListRow>
    </ul>
    <nav v-if="page > 1 || hasMore" class="button-row" aria-label="Analysis pages">
      <button class="secondary" :disabled="page === 1 || loading" @click="load(page - 1)">Previous</button>
      <span>Page {{ page }}</span>
      <button class="secondary" :disabled="!hasMore || loading" @click="load(page + 1)">Next</button>
    </nav>
    </SegmentedTabs>
    </section>
    <div v-if="detailLoading" class="ui-card staff-preview" role="status"><span class="sr-only">Loading feedback review…</span><span class="staff-skeleton" aria-hidden="true"></span></div>
  <section v-else-if="detail" class="panel feedback-detail review-workspace staff-preview workspace-reveal" aria-labelledby="review-heading">
    <header class="review-header">
      <div>
        <h2 id="review-heading" ref="reviewHeading" tabindex="-1">Review feedback</h2>
        <div class="review-meta"><span class="queue-status">{{ label(detail.state) }}</span><code :title="detail.reference">{{ shortReference('FB', detail.reference) }}</code></div>
      </div>
      <div class="button-row">
        <RouterLink v-if="detail.case_reference" class="secondary workspace-action" :to="{ path: '/casework', query: { case: detail.case_reference } }">Open linked case</RouterLink>
        <button type="button" class="secondary" :disabled="busy" @click="closeReview">Back to queue</button>
      </div>
    </header>
    <div v-if="hasPrioritySuggestion" class="case-progress">
      <p>Current rules suggest High priority. The original classification and any saved review are retained in history.</p>
      <button v-if="detail.can_review && !editingReview" type="button" class="secondary" @click="applySuggestedPriority">Revise to High priority</button>
    </div>
    <p v-if="detail.case_reference">The linked case can proceed. Review this recommendation if the classification needs correction.</p>

    <details class="review-disclosure" open>
      <summary>Read customer feedback</summary>
      <p class="feedback-message staff-feedback-quote">{{ detail.message }}</p>
    </details>
    <section v-if="detail.recommendation" class="review-recommendation" aria-labelledby="recommendation-heading">
      <div class="review-summary">
        <h3 id="recommendation-heading">Original recommendation</h3>
        <ul aria-label="Classification summary" class="review-chips">
          <li class="queue-status">{{ label(detail.recommendation.sentiment) }}</li>
          <li class="queue-status" :class="{ 'queue-urgent': detail.recommendation.priority !== 'normal' }">{{ label(detail.recommendation.priority) }} priority</li>
          <li class="queue-status">{{ label(detail.recommendation.language) }}</li>
        </ul>
      </div>
      <ul v-if="detail.recommendation.flags.length" class="review-chips" aria-label="Review flags">
        <li v-for="flag in detail.recommendation.flags" :key="flag" class="queue-status queue-urgent">{{ label(flag) }}</li>
      </ul>
      <div v-for="group in routingGroups" :key="group.label" class="review-routing">
        <h4>{{ group.label }}</h4>
        <ul class="review-aspect-grid">
          <li v-for="(aspect, index) in group.aspects" :key="index" class="review-aspect">
            <div><strong>{{ label(aspect.topic) }}</strong><span class="queue-status">{{ label(aspect.sentiment) }}</span></div>
            <p>{{ targetName(aspect) }}</p>
          </li>
        </ul>
      </div>
      <p v-if="!routingGroups.length">No aspects could be classified.</p>
    </section>
    <div v-if="detail.can_retry || ['pending', 'processing'].includes(detail.state)" class="button-row">
      <button v-if="detail.can_retry" type="button" class="secondary" :disabled="busy" @click="retry">{{ detail.state === 'failed' ? 'Retry classification' : 'Reclassify with updated rules' }}</button>
      <button v-else type="button" class="secondary" @click="open(detail.reference)">Refresh recommendation</button>
    </div>

    <div v-if="detail.review && !editingReview" class="review-decision review-saved">
      <div>
        <h3>Saved review</h3>
        <p>{{ label(detail.review.decision) }} · {{ label(detail.review.sentiment) }} · {{ label(detail.review.priority) }} priority</p>
      </div>
      <button v-if="detail.can_review" type="button" class="secondary" @click="editingReview = true">Revise review</button>
    </div>
    <form v-else-if="detail.can_review && edit && ['ready', 'reviewed'].includes(detail.state)" class="review-decision" @submit.prevent="save">
      <h3>Review decision</h3>
      <div class="review-decision-controls">
        <label>Decision
          <select v-model="decision" @change="resetReview">
            <option value="accepted">Accept current classification</option>
            <option value="corrected">Correct classification</option>
            <option value="dismissed">Dismiss recommendation</option>
          </select>
        </label>
        <button v-if="decision === 'accepted'" class="primary" :disabled="busy">Accept</button>
      </div>
      <template v-if="decision === 'corrected'">
        <div class="feedback-filters">
          <label>Overall sentiment <select v-model="edit.sentiment"><option v-for="value in sentiments" :key="value" :value="value">{{ label(value) }}</option></select></label>
          <label>Priority <select v-model="edit.priority" :disabled="critical"><option v-for="value in priorities" :key="value" :value="value">{{ label(value) }}</option></select></label>
        </div>
        <fieldset v-for="(aspect, index) in edit.aspects" :key="index" class="feedback-filters analysis-aspect">
          <legend>Aspect {{ index + 1 }}</legend>
          <label>Topic <select v-model="aspect.topic"><option v-for="value in detail.topics" :key="value" :value="value">{{ label(value) }}</option></select></label>
          <label>Sentiment <select v-model="aspect.sentiment"><option v-for="value in sentiments" :key="value" :value="value">{{ label(value) }}</option></select></label>
          <label>Department
            <select v-model="aspect.department_id" @change="aspect.category_id = null">
              <option :value="null">Unassigned</option>
              <option v-for="[id, name] in departments" :key="id" :value="id">{{ name }}</option>
            </select>
          </label>
          <label>Category
            <select v-model="aspect.category_id">
              <option :value="null">Unclassified</option>
              <option v-for="target in detail.targets.filter(item => item.department_id === aspect.department_id && item.category_id !== null)" :key="target.category_id ?? 0" :value="target.category_id">{{ target.category }}</option>
            </select>
          </label>
          <button type="button" class="secondary" @click="edit.aspects.splice(index, 1)">Remove aspect</button>
        </fieldset>
        <button v-if="edit.aspects.length < 8" type="button" class="secondary" @click="edit.aspects.push({ topic: 'general', sentiment: 'neutral', department_id: null, category_id: null })">Add aspect</button>
      </template>
      <label v-if="decision !== 'accepted'">Reason <textarea v-model="reason" maxlength="1000" rows="3" required></textarea></label>
      <button v-if="decision !== 'accepted'" class="primary" :disabled="busy">{{ decision === 'corrected' ? 'Save correction' : 'Save review' }}</button>
    </form>

    <details v-if="detail.history.length" class="review-disclosure">
      <summary>Review history ({{ detail.history.length }})</summary>
      <ol class="record-list">
        <li v-for="item in detail.history" :key="item.revision">
          <span>{{ label(item.decision) }} · {{ label(item.review.sentiment) }} · {{ label(item.review.priority) }}</span>
          <time v-if="formatDate(item.created_at)" :datetime="item.created_at">{{ formatDate(item.created_at) }}</time>
          <p v-if="item.review.reason">{{ item.review.reason }}</p>
        </li>
      </ol>
    </details>
    <details v-if="detail.recommendation && confidencePercent !== null" class="review-disclosure">
      <summary>Technical details</summary>
      <p>{{ label(detail.recommendation.provider) }} · {{ detail.recommendation.provider_version }}</p>
      <p v-if="detail.recommendation.provider !== 'ollama' && detail.recommendation.confidence === 0.52">
        The rules use this score when at least one aspect is generic or has no suggested department.
      </p>
      <p>Stored {{ detail.recommendation.provider === 'ollama' ? 'model estimate' : 'rule-based score' }}: {{ confidencePercent }}%. This value does not measure classification accuracy.</p>
    </details>
  </section>
    <aside v-else class="ui-card staff-preview staff-preview-empty" aria-label="Review preview">
      <EmptyState title="Select feedback to review" icon="inbox" />
    </aside>
  </div>
</template>

<style scoped>
.review-title > div { flex: 1 1 20rem; }
.review-state label { display: flex; gap: var(--space-2); align-items: center; }
.review-state select { width: auto; flex: 1; min-width: 0; }
@media (min-width: 75rem) { .staff-feedback-split { grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); } }
.review-workspace { display: grid; gap: .875rem; }
.review-header, .review-summary, .review-aspect > div {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: .5rem;
}
.review-header h2 { margin: 0 0 .375rem; }
.review-meta, .review-chips { display: flex; flex-wrap: wrap; align-items: center; gap: .375rem; }
.review-meta code { color: var(--muted); font-size: .8125rem; overflow-wrap: anywhere; }
.review-recommendation { display: grid; gap: .75rem; padding: .875rem; background: var(--surface-raised); border: 1px solid var(--border); border-radius: .625rem; }
.review-routing h4 { font-size: .8125rem; font-weight: 700; margin-bottom: .375rem; }
.review-aspect-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: .5rem; }
.review-aspect { padding: .625rem .75rem; min-width: 0; overflow-wrap: anywhere; background: var(--surface); border: 1px solid var(--border); border-radius: .5rem; box-shadow: var(--staff-card-shadow); }
.review-aspect p { margin: .25rem 0 0; color: var(--muted); font-size: .8125rem; }
.review-disclosure { padding: .65rem .875rem; border: 1px solid var(--border); border-radius: .5rem; min-width: 0; overflow-wrap: anywhere; }
.review-disclosure summary { cursor: pointer; font-weight: 650; }
.review-decision { margin: 0; padding: .75rem .875rem; border: 1px solid var(--border); border-radius: .625rem; }
.review-saved { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .625rem; }
.review-saved p { margin: .25rem 0 0; color: var(--muted); }
.review-decision-controls { display: flex; flex-wrap: wrap; align-items: end; gap: .625rem; }
.review-decision-controls label { flex: 0 1 22rem; }
</style>
