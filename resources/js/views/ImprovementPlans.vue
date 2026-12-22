<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { caseError, label } from '../casework/types'
import { api, useSession } from '../session'

const session = useSession()

type Plan = { reference: string; title: string; state: string; effective_date: string | null; window_days: number }
type Category = { id: number; category: string; service: string; department: string; branch: string }
type Action = { id: number; kind: string; description: string; completion_note: string | null; completed_at: string | null }
type Cohort = { from: string; until: string; matching: number; total: number; percentage: number | null }
type Detail = Plan & {
  whys: (string | null)[]; excerpts: string[]; root_cause: string; review_available_at: string | null; can_manage: boolean; can_review: boolean
  tickets: string[]; actions: Action[]
  cohort: { branch: string; department: string; category: string }
  review: { measurement: { before: Cohort; after: Cohort; outcome: string }; note: string } | null
}
const route = useRoute()
const endpoint = '/api/v1/improvement-plans'
const plans = ref<Plan[]>([])
const categories = ref<Category[]>([])
const selected = ref<Detail>()
const state = ref('')
const page = ref(1)
const hasMore = ref(false)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const creating = ref(false)
const revision = ref<{ title: string; root_cause: string; whys: string[]; window_days: number }>()
const heading = ref<HTMLElement>()
const draft = ref({ title: '', root_cause: '', whys: Array<string>(5).fill(''), category_id: null as number | null, window_days: 30 })
const references = ref('')
const ticketReference = ref('')
const actionKind = ref('corrective')
const actionText = ref('')
const notes = ref<Record<number, string>>({})
const reviewNote = ref('')
const canEdit = computed(() => selected.value?.state === 'open' && selected.value.can_manage)
const actionKinds = computed(() => new Set(selected.value?.actions.map(action => action.kind)))
const canMonitor = computed(() => actionKinds.value.size === 2 && selected.value?.actions.every(action => action.completed_at))
const reviewReady = computed(() => !!selected.value?.review_available_at && new Date().toISOString().slice(0, 10) >= selected.value.review_available_at)

async function load(target = 1) {
  const { data } = await api.get<{ data: Plan[]; categories: Category[]; has_more: boolean }>(endpoint, {
    params: { page: target, state: state.value || undefined },
  })
  plans.value = data.data
  categories.value = data.categories
  hasMore.value = data.has_more
  page.value = target
}

async function perform(task: () => Promise<unknown>, message = '') {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await task()
    notice.value = message
  } catch (failure) {
    error.value = caseError(failure, 'The improvement plan could not be updated.')
  } finally {
    busy.value = false
  }
}
onMounted(() => perform(async () => {
  await load()
  if (typeof route.query.plan === 'string' && /^[0-9A-Z]{26}$/.test(route.query.plan)) {
    await show(route.query.plan, true)
  }
}))

async function show(reference: string, focus = false) {
  selected.value = (await api.get<{ data: Detail }>(endpoint + '/' + reference)).data.data
  if (focus) {
    await nextTick()
    heading.value?.focus()
  }
}

function open(reference: string) {
  ticketReference.value = ''
  revision.value = undefined
  actionText.value = ''
  reviewNote.value = ''
  notes.value = {}
  return perform(() => show(reference, true))
}

function create() {
  return perform(async () => {
    const { data } = await api.post<{ reference: string }>(endpoint, {
      ...draft.value,
      ticket_references: references.value.trim().split(/[\s,]+/),
    })
    creating.value = false
    draft.value = { title: '', root_cause: '', whys: Array<string>(5).fill(''), category_id: null, window_days: 30 }
    references.value = ''
    await load()
    await show(data.reference, true)
  }, 'Improvement plan created.')
}

function update(path: string, body: object, success: string, method: 'post' | 'put' = 'post') {
  const reference = selected.value?.reference
  if (!reference) return
  return perform(async () => {
    await api[method](endpoint + '/' + reference + path, body)
    if (path === '') revision.value = undefined
    if (path === '/tickets') ticketReference.value = ''
    if (path === '/actions') actionText.value = ''
    if (path === '/review') reviewNote.value = ''
    await show(reference)
    await load(page.value)
  }, success)
}
</script>

<template>
  <div class="structure-editor improvement-page">
    <header class="ui-page-header"><div>
      <h1 v-if="selected" id="improvement-heading" ref="heading" tabindex="-1">{{ selected.title }}</h1>
      <h1 v-else>Improvement plans</h1>
      <p v-if="!selected">Link related tickets, record corrective actions and check their effectiveness.</p>
    </div>

    <div class="button-row">
      <button v-if="selected" class="secondary" @click="selected = undefined">Close plan</button>
      <button v-else-if="categories.length" class="primary" :aria-expanded="creating" @click="creating = !creating">New improvement plan</button>
    </div>
    </header>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-if="notice" role="status">{{ notice }}</p>
    <form v-if="creating" class="panel structure-editor" @submit.prevent="create">
      <h2>New corrective and preventive action plan</h2>
      <label>Plan title <input v-model="draft.title" maxlength="140" required></label>
      <label>Service category
        <select v-model="draft.category_id" required>
          <option :value="null" disabled>Choose a service category</option>
          <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.branch }} · {{ category.department }} · {{ category.category }}</option>
        </select>
      </label>
      <label>Root cause <textarea v-model="draft.root_cause" rows="3" maxlength="4000" required></textarea></label>
            <details>
              <summary>Five whys (optional)</summary>
              <label v-for="n in 5" :key="n">Why {{ n }}<textarea v-model.trim="draft.whys[n-1]" rows="2" maxlength="800" /></label>
            </details>
      <label>Related ticket references
        <textarea v-model="references" rows="2" required maxlength="700"></textarea>
      </label>
      <p class="form-help">Enter ticket references in the selected category, separated by spaces or commas.</p>
      <label>Days in each comparison window <input v-model.number="draft.window_days" type="number" min="7" max="90" required></label>
      <button class="primary" :disabled="busy">Save improvement plan</button>
    </form>

    <section v-if="selected" class="plan-detail" aria-labelledby="improvement-heading">
      <div class="plan-summary">
        <div><small>Progress</small><strong>{{ label(selected.state) }}</strong></div>
        <div><small>Linked tickets</small><strong>{{ selected.tickets.length }}</strong></div>
        <div><small>Actions complete</small><strong>{{ selected.actions.filter(item => item.completed_at).length }} / {{ selected.actions.length }}</strong></div>
        <div><small>Comparison window</small><strong>{{ selected.window_days }} days</strong></div>
      </div>
      <div class="plan-meta">
        <span>{{ selected.cohort.branch }} · {{ selected.cohort.department }} · {{ selected.cohort.category }}</span>
        <code>{{ selected.reference }}</code>
        <RouterLink v-if="session.staff?.features.management_assistant" :to="{ path: '/management-assistant', query: { plan: selected.reference } }">Ask about this plan</RouterLink>
      </div>
      <div class="plan-grid">
        <section class="ui-card structure-editor cause">
          <h3>Root cause</h3>
          <p class="feedback-message">{{ selected.root_cause }}</p>
          <template v-for="(why,i) in selected.whys" :key="i">
            <p v-if="why" class="feedback-message"><strong>Why {{ i+1 }}</strong> {{ why }}</p>
          </template>
          <details v-if="selected.excerpts?.length">
            <summary>Related feedback ({{ selected.excerpts.length }})</summary>
            <blockquote v-for="(excerpt,i) in selected.excerpts" :key="i" class="feedback-message">{{ excerpt }}</blockquote>
          </details>
          <button v-if="canEdit && !revision" class="secondary" @click="revision = { title: selected.title, root_cause: selected.root_cause, whys: Array.from({ length: 5 }, (_, i) => selected!.whys?.[i] ?? ''), window_days: selected.window_days }">Edit root cause and plan</button>
          <form v-if="canEdit && revision" class="structure-editor" @submit.prevent="update('', revision, 'Improvement plan updated.', 'put')">
            <label>Updated plan title <input v-model="revision.title" maxlength="140" required></label>
            <label>Updated root cause <textarea v-model="revision.root_cause" rows="3" maxlength="4000" required></textarea></label>
            <details>
              <summary>Five whys (optional)</summary>
              <label v-for="n in 5" :key="n">Why {{ n }}<textarea v-model.trim="revision.whys[n-1]" rows="2" maxlength="800" /></label>
            </details>
            <label>Updated window length in days <input v-model.number="revision.window_days" type="number" min="7" max="90" required></label>
            <div class="button-row">
              <button class="primary" :disabled="busy">Save revision</button>
              <button class="secondary" type="button" @click="revision = undefined">Cancel revision</button>
            </div>
          </form>
        </section>
        <section class="ui-card structure-editor related">
          <h3>Related tickets</h3>
          <ul class="record-list">
            <li v-for="ticket in selected.tickets" :key="ticket"><RouterLink :to="{ path: '/casework', query: { ticket } }">{{ ticket }}</RouterLink></li>
          </ul>
          <form v-if="canEdit" class="feedback-filters" @submit.prevent="update('/tickets', { ticket_reference: ticketReference }, 'Ticket linked.')">
            <label>Another ticket reference <input v-model="ticketReference" maxlength="26" required></label>
            <button class="secondary" :disabled="busy">Link ticket</button>
          </form>
        </section>
        <section class="ui-card structure-editor actions">
          <h3>Corrective and preventive actions</h3>
          <ul v-if="selected.actions.length" class="record-list">
            <li v-for="action in selected.actions" :key="action.id">
              <div>
                <strong>{{ label(action.kind) }} · {{ action.completed_at ? 'Completed' : 'Open' }}</strong>
                <p class="feedback-message">{{ action.description }}</p>
                <p v-if="action.completion_note" class="feedback-message">{{ action.completion_note }}</p>
              </div>
              <form v-if="canEdit && !action.completed_at" @submit.prevent="update('/actions/' + action.id, { note: notes[action.id] }, 'Action completed.', 'put')">
                <label>Completion note <textarea v-model="notes[action.id]" maxlength="2000" rows="2" required></textarea></label>
                <button class="secondary" :disabled="busy">Complete action</button>
              </form>
            </li>
          </ul>
          <p v-else>No actions recorded.</p>
          <form v-if="canEdit" class="structure-editor" @submit.prevent="update('/actions', { kind: actionKind, description: actionText }, 'Action added.')">
            <label>Action type <select v-model="actionKind"><option value="corrective">Corrective</option><option value="preventive">Preventive</option></select></label>
            <label>Action description <textarea v-model="actionText" maxlength="2000" rows="2" required></textarea></label>
            <button class="secondary" :disabled="busy">Add action</button>
          </form>
          <button v-if="canEdit && canMonitor" class="primary" :disabled="busy" @click="update('/monitor', {}, 'Monitoring started.')">Start monitoring</button>
        </section>
        <section class="ui-card structure-editor effectiveness">
          <h3>Effectiveness review</h3>
          <p v-if="!selected.review && selected.state !== 'monitoring'">Monitoring has not started. The comparison uses two {{ selected.window_days }}-day windows.</p>
          <template v-if="selected.state === 'monitoring'">
            <p>Monitoring starts {{ selected.effective_date }} UTC. Review opens {{ selected.review_available_at }} UTC.</p>
            <form v-if="selected.can_review && reviewReady" @submit.prevent="update('/review', { note: reviewNote }, 'Effectiveness review recorded.')">
              <label>Review note <textarea v-model="reviewNote" maxlength="2000" rows="3" required></textarea></label>
              <button class="primary" :disabled="busy">Record effectiveness review</button>
            </form>
          </template>
          <template v-if="selected.review">
            <p>{{ label(selected.review.measurement.outcome) }}</p>
            <p>Each rate uses the number of tickets in this category divided by all tickets in this department.</p>
            <ul class="record-list">
              <li v-for="(cohort, period) in { Baseline: selected.review.measurement.before, Monitoring: selected.review.measurement.after }" :key="period">
                <strong>{{ period }}</strong>
                <span>{{ cohort.matching }} of {{ cohort.total }} tickets<template v-if="cohort.percentage !== null"> · {{ cohort.percentage }}%</template></span>
                <span>{{ cohort.from }} to before {{ cohort.until }} UTC</span>
              </li>
            </ul>
            <p class="feedback-message">{{ selected.review.note }}</p>
          </template>
        </section>
      </div>
    </section>

    <section class="panel structure-editor" aria-label="Improvement plan list">
      <form class="feedback-filters" @submit.prevent="perform(load)">
        <label>Plan status
          <select v-model="state"><option value="">All statuses</option><option value="open">Open</option><option value="monitoring">Monitoring</option><option value="reviewed">Reviewed</option></select>
        </label>
        <button class="secondary" :disabled="busy">Apply plan filter</button>
      </form>
      <p v-if="!plans.length && !busy">No improvement plans match.</p>
      <ul v-else class="record-list">
        <li v-for="plan in plans" :key="plan.reference"><button class="text-button" :disabled="busy" @click="open(plan.reference)">{{ plan.title }}</button><span>{{ label(plan.state) }}</span></li>
      </ul>
      <nav v-if="page > 1 || hasMore" class="button-row" aria-label="Improvement plan pages">
        <button class="secondary" :disabled="busy || page <= 1" @click="perform(() => load(page - 1))">Previous</button>
        <button class="secondary" :disabled="busy || !hasMore" @click="perform(() => load(page + 1))">Next</button>
      </nav>
    </section>
  </div>
</template>

<style scoped>
.plan-meta { display: flex; flex-wrap: wrap; gap: .5rem 1rem; color: var(--staff-muted); font-size: .875rem; }
.plan-detail, .plan-grid { display: grid; gap: 1rem; min-width: 0; overflow-wrap: anywhere; }
.plan-detail, .improvement-page > [aria-label="Improvement plan list"] { grid-column: 1 / -1; }
.plan-detail > p, .plan-grid :is(h3, p) { margin: 0; }
.plan-grid .ui-card { min-width: 0; max-width: none; align-content: start; }
.plan-grid .record-list li { flex-wrap: wrap; }
.plan-grid .record-list li > *, .plan-grid label { min-width: 0; max-width: 100%; }
.plan-grid .related form { display: grid; grid-template-columns: minmax(0, 1fr); }
.plan-grid .effectiveness li { display: grid; gap: .35rem; }
.plan-grid .effectiveness li span:last-child { font-size: .8125rem; color: var(--staff-muted); }
@media (min-width: 68rem) {
  .plan-grid { grid-template-columns: minmax(0, 2fr) minmax(17rem, 1fr); align-items: start; }
}
</style>
