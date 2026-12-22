<script setup lang="ts">
import { useStaffDate } from '../staff-display'
import StatusBadge from '../components/staff-ui/StatusBadge.vue'
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../session'
import { caseError, label } from '../casework/types'

const formatStaffDate = useStaffDate()

type Row = { id: number; topic: string; branch: string; department: string | null; state: string | null }
type Detail = {
  id: number; topic: string; case_reference: string | null; source_reference: string | null; source_available: boolean
  can_nominate: boolean; can_verify: boolean; can_approve: boolean
  recipients: { id: number; name: string }[]
  nomination: {
    state: string; recipient: string; rationale: string
    history: { action: string; note: string | null; name: string }[]
  } | null
}
const base = '/api/v1/recognition'
const rows = ref<Row[]>([])
const stages = ['All', 'Awaiting review', 'Decided']
const stage = ref('All')
const exactStage = ref('')
const states = ['Suggested', 'Nominated', 'Verified', 'Approved', 'Rejected']
const filteredRows = computed(() => rows.value.filter(row => {
  const status = row.state ?? 'suggested'
  if (exactStage.value) return status === exactStage.value.toLowerCase()
  const decided = status === 'approved' || status === 'rejected'
  return stage.value === 'All' || (stage.value === 'Decided' ? decided : !decided)
}))
const mine = ref<{ topic: string; created_at: string }[]>([])
const detail = ref<Detail>()
const heading = ref<HTMLElement>()
const person = ref<number>()
const rationale = ref('')
const note = ref('')
const page = ref(1)
const hasMore = ref(false)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const notice = ref('')

async function load(target = 1) {
  const { data } = await api.get(base, { params: { page: target } })
  rows.value = data.data
  mine.value = data.mine
  hasMore.value = data.has_more
  if (target !== page.value) {
    stage.value = 'All'
    exactStage.value = ''
  }
  page.value = target
}

async function show(id: number, focus = false) {
  detail.value = (await api.get<{ data: Detail }>(base + '/' + id)).data.data
  if (focus) {
    await nextTick()
    heading.value?.focus()
  }
}

async function perform(task: () => Promise<void>, message = '') {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await task()
    notice.value = message
  } catch (failure) {
    error.value = caseError(failure, 'The recognition request could not be completed.')
  } finally {
    busy.value = false
    loading.value = false
  }
}
const route = useRoute()
onMounted(async () => {
  await perform(load)
  if (typeof route.query.recognition === 'string' && /^\d{1,15}$/.test(route.query.recognition)) {
    await open(Number(route.query.recognition))
  }
})

function open(id: number) {
  person.value = undefined
  rationale.value = ''
  note.value = ''
  return perform(() => show(id, true))
}

function nominate() {
  const id = detail.value?.id
  if (!id) return
  return perform(async () => {
    await api.post(base + '/' + id + '/nomination', { recipient_id: person.value, rationale: rationale.value })
    await show(id)
    await load(page.value)
    person.value = undefined
    rationale.value = ''
  }, 'Nomination recorded.')
}

function decide(action: 'verify' | 'approve' | 'reject') {
  const id = detail.value?.id
  if (!id) return
  return perform(async () => {
    await api.post(base + '/' + id + '/decision', { action, note: note.value })
    await show(id)
    await load(page.value)
    note.value = ''
  }, 'Recognition decision saved.')
}
</script>

<template>
  <header class="ui-page-header">
    <div><h1>Recognition centre</h1><p>Review nominations and verify the source before approval.</p></div>
  </header>
  <p v-if="error" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>
  <p v-if="loading" role="status">Loading recognition…</p>
  <div class="workspace-columns recognition-layout" :class="{ reviewing: detail }">
  <section v-if="detail" class="panel workspace-surface recognition-detail workspace-reveal" aria-labelledby="recognition-detail">
    <div class="section-heading">
      <h2 id="recognition-detail" ref="heading" tabindex="-1">{{ label(detail.topic) }} recognition</h2>
      <button class="secondary" @click="detail = undefined">Close recognition</button>
    </div>
    <div class="button-row">
      <RouterLink v-if="detail.case_reference" :to="{ path: '/casework', query: { case: detail.case_reference } }">Open source case</RouterLink>
      <RouterLink v-if="detail.source_reference" :to="{ path: '/feedback-inbox', query: { record: detail.source_reference } }">Open source feedback</RouterLink>
    </div>
    <p v-if="!detail.source_available">Source feedback is unavailable.</p>
    <p v-else-if="detail.can_verify && detail.nomination?.state === 'nominated' && !detail.source_reference">Verification requires access to the source feedback.</p>
    <template v-if="detail.nomination">
      <p>{{ detail.nomination.recipient }} · {{ label(detail.nomination.state) }}</p>
      <p class="feedback-message">{{ detail.nomination.rationale }}</p>
      <h3>Decision history</h3>
      <ul class="record-list">
        <li v-for="event in detail.nomination.history" :key="event.action">
          <div><strong>{{ label(event.action) }} · {{ event.name }}</strong><p v-if="event.note" class="feedback-message">{{ event.note }}</p></div>
        </li>
      </ul>
      <form v-if="(detail.nomination.state === 'nominated' && detail.can_verify) || (detail.nomination.state === 'verified' && detail.can_approve)"
        class="structure-editor" @submit.prevent="decide(($event.submitter as HTMLButtonElement).value as 'verify' | 'approve' | 'reject')">
        <label>Decision note <textarea v-model="note" :disabled="busy" maxlength="2000" rows="2" required></textarea></label>
        <div class="button-row">
          <button v-if="detail.nomination.state === 'nominated'" class="primary" value="verify" :disabled="busy || !detail.source_reference">Verify recognition</button>
          <button v-else class="primary" value="approve" :disabled="busy || !detail.source_available">Approve recognition</button>
          <button class="secondary" value="reject" :disabled="busy">Reject recognition</button>
        </div>
      </form>
    </template>
    <form v-else-if="detail.can_nominate && detail.source_available && detail.recipients.length"
      class="structure-editor" @submit.prevent="nominate">
      <label>Recipient
        <select v-model="person" :disabled="busy" required>
          <option :value="undefined" disabled>Select a staff member</option>
          <option v-for="recipient in detail.recipients" :key="recipient.id" :value="recipient.id">{{ recipient.name }}</option>
        </select>
      </label>
      <label>Nomination rationale <textarea v-model="rationale" :disabled="busy" maxlength="2000" rows="3" required></textarea></label>
      <button class="primary" :disabled="busy">Record nomination</button>
    </form>
    <p v-else-if="detail.can_nominate && detail.source_available">There are no eligible recipients in this scope.</p>
  </section>

  <section v-if="!loading" class="panel workspace-surface" aria-labelledby="recognition-queue">
    <h2 id="recognition-queue">Recognition recommendations</h2>
    <div v-if="rows.length" class="recognition-controls">
    <div class="view-switch recognition-stages" role="group" aria-label="Filter this page by stage">
      <button v-for="item in stages" :key="item" :aria-pressed="stage === item" @click="stage = item; exactStage = ''">{{ item }}</button>
    </div>
    <label><span class="sr-only">Specific stage on this page</span>
      <select v-model="exactStage" @change="stage = 'All'">
        <option value="">Filter by stage</option>
        <option v-for="item in states" :key="item">{{ item }}</option>
      </select>
    </label>
    </div>
    <p v-if="rows.length" class="staff-record-meta" role="status">Page {{ page }} · {{ filteredRows.length }} of {{ rows.length }} recommendations on this page</p>
    <p v-if="!rows.length">No recommendations in your scope.</p>
    <p v-else-if="!filteredRows.length" role="status">No matching recommendations on this page.</p>
    <ul v-else class="record-list">
      <li v-for="row in filteredRows" :key="row.id">
        <div>
          <button class="text-button" :disabled="busy" @click="open(row.id)">{{ label(row.topic) }} recognition</button>
          <p>{{ row.branch }}<template v-if="row.department"> · {{ row.department }}</template></p>
        </div>
        <button type="button" class="secondary review-action" :disabled="busy" :aria-label="'Review ' + label(row.topic) + ' recommendation'" @click="open(row.id)">Review</button>
        <StatusBadge :label="row.state ? label(row.state) : 'Suggested'"
          :tone="row.state === 'approved' ? 'success' : row.state === 'verified' ? 'warning' : row.state === 'rejected' ? 'danger' : 'accent'" />
      </li>
    </ul>
    <nav v-if="page > 1 || hasMore" class="button-row" aria-label="Recognition pages">
      <button class="secondary" :disabled="busy || page <= 1" @click="perform(() => load(page - 1))">Previous</button>
      <button class="secondary" :disabled="busy || !hasMore" @click="perform(() => load(page + 1))">Next</button>
    </nav>
  </section>
  <section v-if="!loading" class="panel workspace-surface" aria-labelledby="my-recognition">
    <h2 id="my-recognition">My recognition</h2>
    <p v-if="!mine.length">No approved recognition yet.</p>
    <ul v-else class="record-list">
      <li v-for="(award, index) in mine" :key="index">
        <strong>{{ label(award.topic) }}</strong>
        <time :datetime="award.created_at">{{ formatStaffDate(award.created_at) }}</time>
      </li>
    </ul>
  </section>

  </div>
</template>

<style scoped>
.recognition-layout:not(.reviewing) { grid-template-columns: minmax(0, 1fr); }
.recognition-layout > section { min-width: 0; }
.recognition-layout [aria-labelledby=my-recognition] { grid-column: 1 / -1; }
.recognition-controls { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .5rem; }
.recognition-stages { width: fit-content; margin-block: .875rem; }
.recognition-stages button { min-height: 2.75rem; }
[aria-labelledby=recognition-queue] .record-list li { display: flex; align-items: center; flex-wrap: wrap; gap: .75rem; }
[aria-labelledby=recognition-queue] .record-list li > div { flex: 1 1 14rem; min-width: 0; overflow-wrap: anywhere; }
[aria-labelledby=recognition-queue] .record-list p { margin: .25rem 0 0; color: var(--staff-muted); }
.review-action { order: 1; }
</style>
