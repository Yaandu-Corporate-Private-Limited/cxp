<script setup lang="ts">
import { staffReportPeriod } from '../staff-display'
import axios from 'axios'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { api, errorMessage } from '../session'

type Definition = { days: number; metrics: string[]; branch_id: number | null; department_id: number | null }
type Saved = { reference: string; name: string; revision: number; definition: Definition }
type Choice = { id: number; name: string }
type Catalogue = {
  data: Saved[]; page: number; has_more: boolean; metrics: { key: string; label: string }[]
  branches: Choice[]; departments: (Choice & { branch_id: number })[]
}
type Preview = {
  filters: { from: string; to: string; branch_id: number | null; department_id: number | null }
  metrics: { key: string; label: string; description: string; count: number }[]
}

const endpoint = '/api/v1/report-builder'
const catalogue = ref<Catalogue>()
const preview = ref<Preview>()
const current = ref<Saved>()
const draft = ref<Definition>({ days: 30, metrics: [], branch_id: null, department_id: null })
const name = ref('')
const busy = ref(false)
const error = ref('')
const notice = ref('')
const deleting = ref(false)
const resultHeading = ref<HTMLElement>()
const conflict = ref(false)
const valid = computed(() => name.value && draft.value.metrics.length > 0 &&
  Number.isInteger(draft.value.days) && draft.value.days >= 1 && draft.value.days <= 366)
watch(draft, () => { preview.value = undefined }, { deep: true })
const departments = computed(() => catalogue.value?.departments.filter(
  department => !draft.value.branch_id || department.branch_id === draft.value.branch_id,
) ?? [])

async function load(page = 1) {
  catalogue.value = (await api.get<Catalogue>(endpoint, { params: { page } })).data
}

async function perform(operation: () => Promise<void>) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await operation()
  } catch (failure) {
    conflict.value = axios.isAxiosError(failure) && failure.response?.status === 409
    error.value = conflict.value
      ? 'This report changed. Reload the saved reports before editing.'
      : errorMessage(failure, 'The report request could not be completed.')
  } finally {
    busy.value = false
  }
}

onMounted(() => perform(load))

function select(report?: Saved) {
  conflict.value = false
  current.value = report
  draft.value = report ? { ...report.definition, metrics: [...report.definition.metrics] }
    : { days: 30, metrics: [], branch_id: null, department_id: null }
  name.value = report?.name ?? ''
  preview.value = undefined
  deleting.value = false
  notice.value = ''
  error.value = ''
}

function reloadSaved() {
  const reference = current.value?.reference
  return perform(async () => {
    await load(catalogue.value?.page ?? 1)
    const saved = catalogue.value?.data.find(item => item.reference === reference)
    select(saved)
    if (!saved) notice.value = 'This report is no longer on this page. Select a saved report to continue.'
  })
}

function save() {
  if (!valid.value || conflict.value) return
  return perform(async () => {
    const input = { ...draft.value, name: name.value }
    const existing = current.value
    const { data } = existing
      ? await api.put<{ data: Saved }>(endpoint + '/' + existing.reference, { ...input, revision: existing.revision })
      : await api.post<{ data: Saved }>(endpoint, input)
    select(data.data)
    await load(catalogue.value?.page ?? 1)
    notice.value = 'Report saved.'
  })
}

function run() {
  if (!valid.value) return
  return perform(async () => {
    preview.value = (await api.post<Preview>(endpoint + '/preview', draft.value)).data
    await nextTick()
    resultHeading.value?.focus()
  })
}

function remove() {
  return perform(async () => {
    if (!current.value) return
    await api.delete(endpoint + '/' + current.value.reference)
    select()
    await load()
    notice.value = 'Report removed.'
  })
}
</script>

<template>
  <header class="queue-heading">
    <div>
      <h1>Report builder</h1>
      <p class="builder-counter">Choose up to 12 metrics and preview the current UTC reporting window.</p>
    </div>
    <RouterLink class="secondary workspace-action" to="/reports">Back to reports and actions</RouterLink>
  </header>
  <p v-if="error" role="alert" class="error">{{ error }}</p>
  <button v-if="conflict" class="secondary" type="button" :disabled="busy"
    @click="reloadSaved">Discard edits and reload</button>
  <p v-if="notice" role="status">{{ notice }}</p>
  <p v-if="busy" role="status">Working on report…</p>
  <button v-if="!catalogue && error" type="button" class="secondary" :disabled="busy" @click="perform(load)">Reload report builder</button>

  <div v-if="catalogue" class="workspace-columns builder-layout">
    <section class="panel workspace-surface" aria-labelledby="saved-reports-heading">
      <h2 id="saved-reports-heading">Saved reports</h2>
      <p v-if="!catalogue.data.length">No saved reports on this page.</p>
      <ul v-else class="record-list">
        <li v-for="report in catalogue.data" :key="report.reference">
          <button type="button" class="text-button" :disabled="busy" :aria-pressed="current?.reference === report.reference" @click="select(report)">{{ report.name }}</button>
        </li>
      </ul>
      <div class="button-row">
        <button type="button" class="secondary" :disabled="busy" @click="select()">New report</button>
        <button v-if="catalogue.page > 1" type="button" class="secondary" :disabled="busy" @click="perform(() => load(catalogue!.page - 1))">Previous page</button>
        <button v-if="catalogue.has_more" type="button" class="secondary" :disabled="busy" @click="perform(() => load(catalogue!.page + 1))">Next page</button>
      </div>
    </section>

    <form class="panel workspace-surface" aria-labelledby="report-definition" @submit.prevent="save">
      <h2 id="report-definition">Report definition</h2>
      <div class="settings-fields builder-fields">
        <label>Report name <input v-model.trim="name" maxlength="100" required :disabled="busy"></label>
        <label>Days including today (UTC) <input v-model.number="draft.days" type="number" min="1" max="366" required :disabled="busy"></label>
        <label>Branch
          <select v-model="draft.branch_id" :disabled="busy" @change="draft.department_id = null">
            <option :value="null">All permitted branches</option>
            <option v-for="branch in catalogue.branches" :key="branch.id" :value="branch.id">{{ branch.name }}</option>
          </select>
        </label>
        <label>Department
          <select v-model="draft.department_id" :disabled="busy">
            <option :value="null">All permitted departments</option>
            <option v-for="department in departments" :key="department.id" :value="department.id">
              {{ !draft.branch_id ? (catalogue.branches.find(branch => branch.id === department.branch_id)?.name ?? 'Branch') + ' · ' : '' }}{{ department.name }}
            </option>
          </select>
        </label>
      </div>
      <fieldset :disabled="busy">
        <legend>Metrics</legend>
        <p class="builder-counter">{{ draft.metrics.length }} of 12 selected</p>
        <div class="builder-metrics">
          <label v-for="metric in catalogue.metrics" :key="metric.key" class="check-label">
            <input v-model="draft.metrics" type="checkbox" :value="metric.key" :disabled="draft.metrics.length >= 12 && !draft.metrics.includes(metric.key)">
            {{ metric.label }}
          </label>
        </div>
      </fieldset>
      <div class="button-row">
        <button type="button" class="secondary" :disabled="busy || !valid" @click="run">Run report</button>
        <button class="primary" :disabled="busy || !valid || conflict">Save report</button>
        <button v-if="current && !deleting" type="button" class="secondary" :disabled="busy" @click="deleting = true">Remove saved report</button>
      </div>
      <div v-if="deleting" class="button-row">
        <span>Remove this saved definition?</span>
        <button type="button" class="secondary" :disabled="busy" @click="remove">Confirm removal</button>
        <button type="button" class="secondary" :disabled="busy" @click="deleting = false">Keep report</button>
      </div>
    </form>

    <section v-if="preview" class="panel workspace-surface report-output workspace-reveal" aria-labelledby="report-output">
      <h2 id="report-output" ref="resultHeading" tabindex="-1">Report results</h2>
      <p>{{ staffReportPeriod(preview.filters.from, preview.filters.to) }}</p>
      <ul class="record-list">
        <li v-for="metric in preview.metrics" :key="metric.key">
          <div>
            <RouterLink :to="{ path: '/reports', query: { ...preview.filters, branch_id: preview.filters.branch_id ?? 'all', metric: metric.key } }">{{ metric.label }}</RouterLink>
            <p>{{ metric.description }}</p>
          </div>
          <strong>{{ metric.count }}</strong>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
fieldset { min-width: 0; }
.builder-layout > * { min-width: 0; }
.builder-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: .625rem; }
.builder-fields label { min-width: 0; }
.builder-metrics label:has(:checked) { background: var(--staff-accent-soft); border-color: var(--staff-accent); }
.builder-layout .button-row { margin-top: var(--space-3); }
@media (min-width: 768px) {
  .builder-metrics { max-height: 35vh; overflow: auto; }
}
@media (max-width: 767px) {
  .builder-metrics { max-height: 42vh; overflow: auto; }
  .builder-layout .button-row > button { min-height: 44px; }
}
.builder-metrics {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr));
  gap: .375rem;
  background: var(--surface-raised);
  border: 1px solid var(--border);
  border-radius: .5rem;
  padding: .5rem;
}
.builder-metrics label { padding: .5rem; min-height: 2.5rem; border: 1px solid var(--border); border-radius: .375rem; background: var(--surface); }
.builder-counter { margin-block: .25rem .5rem; color: var(--muted); font-size: .875rem; }
.report-output { grid-column: 1 / -1; }
.report-output li strong { color: var(--accent-hover); font-size: 1.375rem; font-variant-numeric: tabular-nums; }
@media (min-width: 1000px) {
  .builder-layout { grid-template-columns: minmax(13rem, 1fr) minmax(0, 2.4fr); }
}
</style>
