<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api, errorMessage } from '../session'

type Target = { department_id: number; department: string; category_id: number | null; category: string | null }
type Aspect = { topic: string; sentiment: string; department_id: number | null; category_id: number | null }
type Classification = { sentiment: string; priority: string; aspects: Aspect[] }
type Recommendation = Classification & { provider: string; provider_version: string; confidence: number; language: string; flags: string[]; requires_review: boolean }
type Review = Classification & { decision: string; reason?: string }
type Item = { reference: string; branch_id: number; state: string; critical_hint: boolean; requires_review: boolean; provider: string | null }
type Detail = { reference: string; state: string; message: string; can_review: boolean; can_retry: boolean; revision: number; recommendation: Recommendation | null; review: Review | null; history: { revision: number; decision: string; created_at: string; review: Review }[]; targets: Target[]; topics: string[] }

const items = ref<Item[]>([])
const branches = ref<{ id: number; name: string }[]>([])
const detail = ref<Detail | null>(null)
const edit = ref<Classification | null>(null)
const decision = ref('accepted')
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
  return target ? [target.department, aspect.category_id ? target.category : null].filter(Boolean).join(' · ') : 'Unassigned'
}

async function load(targetPage = 1) {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get<{ data: Item[]; has_more: boolean }>('/api/v1/feedback-analysis', { params: { state: state.value || undefined, page: targetPage } })
    items.value = data.data
    hasMore.value = data.has_more
    page.value = targetPage
  } catch (failure) {
    error.value = errorMessage(failure, 'The analysis queue could not be loaded.')
  } finally {
    loading.value = false
  }
}

onMounted(async () => {
  try {
    branches.value = (await api.get('/api/v1/organisation/structure')).data.branches
    await load()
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

async function open(reference: string) {
  error.value = ''
  try {
    const { data } = await api.get<{ data: Detail }>('/api/v1/feedback-analysis/' + reference)
    detail.value = data.data
    decision.value = 'accepted'
    resetReview()
  } catch (failure) {
    detail.value = null
    error.value = errorMessage(failure, 'This analysis is unavailable.')
  }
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
  <h1>AI classification review</h1>
  <p v-if="error" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>

  <section v-if="detail" class="panel feedback-detail">
    <div class="section-heading">
      <h2>Review feedback</h2>
      <button class="secondary" @click="detail = null">Close review</button>
    </div>
    <p><code>{{ detail.reference }}</code> · {{ label(detail.state) }}</p>
    <div class="analysis-review-layout">
    <div class="analysis-source">
    <h3>Customer feedback</h3>
    <p class="feedback-message">{{ detail.message }}</p>
    <template v-if="detail.recommendation">
      <h3>Original recommendation</h3>
      <p>{{ label(detail.recommendation.sentiment) }} · {{ label(detail.recommendation.language) }} · {{ label(detail.recommendation.priority) }} priority</p>
      <p class="form-help">{{ label(detail.recommendation.provider) }} ({{ detail.recommendation.provider_version }}) · {{ Math.round(detail.recommendation.confidence * 100) }}% confidence estimate</p>
      <ul v-if="detail.recommendation.flags.length" class="record-list">
        <li v-for="flag in detail.recommendation.flags" :key="flag">{{ label(flag) }}</li>
      </ul>
      <ul v-if="detail.recommendation.aspects.length" class="record-list">
        <li v-for="(aspect, index) in detail.recommendation.aspects" :key="index">
          <span>{{ label(aspect.topic) }} · {{ label(aspect.sentiment) }}</span>
          <span>{{ targetName(aspect) }}</span>
        </li>
      </ul>
      <p v-else>No aspects could be classified.</p>
    </template>
    <button v-if="detail.can_retry" class="secondary" :disabled="busy" @click="retry">Retry classification</button>

    </div>
    <form v-if="detail.can_review && edit" class="analysis-review-form" @submit.prevent="save">
      <h3>Review decision</h3>
      <label>Decision
        <select v-model="decision" @change="resetReview">
          <option value="accepted">Accept current classification</option>
          <option value="corrected">Correct classification</option>
          <option value="dismissed">Dismiss recommendation</option>
        </select>
      </label>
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
      <button class="primary" :disabled="busy">Save review</button>
    </form>
    </div>

    <template v-if="detail.history.length">
      <h3>Review history</h3>
      <ol class="record-list">
        <li v-for="item in detail.history" :key="item.revision">
          <span>{{ label(item.decision) }} · {{ label(item.review.sentiment) }} · {{ label(item.review.priority) }}</span>
          <time :datetime="item.created_at">{{ new Date(item.created_at).toLocaleString() }}</time>
          <p v-if="item.review.reason">{{ item.review.reason }}</p>
        </li>
      </ol>
    </template>
  </section>

  <form class="panel feedback-filters structure-editor" @submit.prevent="load()">
    <label>Analysis state
      <select v-model="state">
        <option value="">All states</option>
        <option v-for="value in states" :key="value" :value="value">{{ label(value) }}</option>
      </select>
    </label>
    <button class="secondary" :disabled="loading">Refresh queue</button>
  </form>

  <p v-if="loading" role="status">Loading analysis queue…</p>
  <p v-else-if="items.length === 0">No feedback analysis matches the selected state.</p>
  <ul v-else class="record-list feedback-records">
    <li v-for="item in items" :key="item.reference">
      <div>
        <button class="text-button" :aria-label="'Review feedback ' + item.reference" @click="open(item.reference)">{{ item.reference }}</button>
        <p>{{ branches.find(branch => branch.id === item.branch_id)?.name ?? 'Branch' }} · {{ label(item.state) }}</p>
      </div>
      <strong v-if="item.critical_hint" class="error">Safety concern</strong>
      <span v-else-if="item.requires_review && item.state === 'ready'">Review required</span>
    </li>
  </ul>
  <nav v-if="page > 1 || hasMore" class="button-row" aria-label="Analysis pages">
    <button class="secondary" :disabled="page === 1 || loading" @click="load(page - 1)">Previous</button>
    <span>Page {{ page }}</span>
    <button class="secondary" :disabled="!hasMore || loading" @click="load(page + 1)">Next</button>
  </nav>
</template>
