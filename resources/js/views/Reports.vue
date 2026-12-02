<script setup lang="ts">
import axios from 'axios'
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, useSession } from '../session'
import ReportCharts from './ReportCharts.vue'
import { caseError, label } from '../casework/types'

const session = useSession()

type Filters = { from: string; to: string; branch_id?: number; department_id?: number; category_id?: number; aspect_topic?: string }
type Metric = { key: string; label: string; definition: string; count: number; kind: string }
type Outcome = { label: string; metric: string; value: number | null } & (
  { unit: 'percent'; base: string; numerator: number; denominator: number } |
  { unit: 'rating' | 'minutes'; count: number }
)
type Summary = {
  filters: Filters; metrics: Metric[]; actions: string[]; can_export: boolean
  outcomes: Outcome[]
  sentiment_distribution: { total: number; metrics: string[] }
  response_coverage: { decided: number; eligible: number; percentage: number | null }
  satisfaction: { rated: number; average: number | null; scale: number }
  branches: { id: number; name: string }[]
  departments: { id: number; name: string; branch_id: number }[]
}
type Row = {
  reference: string; branch: string; department: string | null; status: string; event_time: string; rating: number | null
  destination: { path: string; query: Record<string, string> } | null
}
type Detail = { data: Row[]; total: number; page: number; has_more: boolean; exportable_count: number }
type Period = { filters: Filters; count: number; daily: { date: string; count: number }[] }
type Comparison = { current: Period; previous: Period; difference: number; change_percent: number | null }
const comparison = ref<Comparison>()
const comparing = ref(false)
const route = useRoute()
const filters = ref<Filters>({ from: '', to: '' })
const summary = ref<Summary>()
const active = ref<Metric>()
const details = ref<Detail>()
const detailFilters = ref<Filters>()
const detailContext = ref('')
const detailHeading = ref<HTMLElement>()
const loading = ref(false)
const loadingRows = ref(false)
const exporting = ref(false)
const error = ref('')
const departments = computed(() => summary.value?.departments.filter(item => !filters.value.branch_id || item.branch_id === filters.value.branch_id) ?? [])
const actions = computed(() => summary.value?.actions.map(key => summary.value?.metrics.find(metric => metric.key === key)).filter((metric): metric is Metric => Boolean(metric)) ?? [])
const sentiment = computed(() => summary.value?.metrics.filter(metric => summary.value?.sentiment_distribution.metrics.includes(metric.key)) ?? [])
const metrics = computed(() => summary.value?.metrics.filter(metric =>
  !summary.value?.actions.includes(metric.key) && !summary.value?.sentiment_distribution.metrics.includes(metric.key)) ?? [])

function sentimentShare(count: number) {
  const total = summary.value?.sentiment_distribution.total ?? 0
  return total === 0 ? 0 : Math.round(count * 1000 / total) / 10
}
const date = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeZone: 'UTC' })

function params() {
  return Object.fromEntries(Object.entries(filters.value).filter(([, value]) => value))
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const result = await api.get<Summary>('/api/v1/reports', { params: params() })
    summary.value = result.data
    filters.value = { ...result.data.filters }
    active.value = undefined
    details.value = undefined
    comparison.value = undefined
    return true
  } catch (failure) {
    error.value = caseError(failure, 'Reports could not be loaded.')
    return false
  } finally {
    loading.value = false
  }
}
onMounted(async () => {
  for (const key of ['from', 'to'] as const) {
    const value = route.query[key]
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) filters.value[key] = value
  }
  for (const key of ['branch_id', 'department_id'] as const) {
    const value = route.query[key]
    if (typeof value === 'string' && /^\d{1,15}$/.test(value)) filters.value[key] = Number(value)
  }
  await load()
  const cited = summary.value?.metrics.find(metric => metric.key === route.query.metric)
  if (cited) await drill(cited)
})

async function drill(metric: Metric, page = 1, focus = true, scope?: Partial<Filters>, context = '') {
  if (!summary.value) return
  loadingRows.value = true
  const applied = { ...summary.value.filters, ...scope }
  if (active.value?.key !== metric.key || JSON.stringify(applied) !== JSON.stringify(detailFilters.value)) {
    comparison.value = undefined
  }
  detailFilters.value = applied
  detailContext.value = context
  active.value = metric
  details.value = undefined
  error.value = ''
  try {
    const { data } = await api.get<Detail>('/api/v1/reports/' + metric.key, { params: { ...detailFilters.value, page } })
    details.value = data
    if (focus) {
      await nextTick()
      detailHeading.value?.focus()
    }
  } catch (failure) {
    error.value = caseError(failure, 'Matching records could not be loaded.')
  } finally {
    loadingRows.value = false
  }
}

function openChart(key: string, scope: Partial<Filters>, context: string) {
  const metric = summary.value?.metrics.find(item => item.key === key)
  if (metric) return drill(metric, 1, true, scope, context)
}

function openOutcome(key: string) {
  const metric = summary.value?.metrics.find(item => item.key === key)
  if (metric) return drill(metric)
}

function outcomeValue(outcome: Outcome) {
  if (outcome.value === null) return '—'
  if (outcome.unit === 'percent') return outcome.value + '%'
  return outcome.value + (outcome.unit === 'rating' ? ' / 5' : ' min')
}

async function compare() {
  if (!summary.value || !active.value) return
  comparing.value = true
  error.value = ''
  try {
    comparison.value = (await api.get<Comparison>('/api/v1/reports/comparison/' + active.value.key, {
      params: detailFilters.value,
    })).data
  } catch (failure) {
    error.value = caseError(failure, 'The period comparison could not be loaded.')
  } finally {
    comparing.value = false
  }
}

async function openPeriod(period: Period) {
  const metric = active.value
  if (!metric) return
  filters.value = { ...period.filters }
  delete filters.value.category_id
  delete filters.value.aspect_topic
  if (await load()) await drill(metric, 1, true, period.filters)
}

function periodWidth(value: number, comparison: Comparison) {
  return 100 * value / Math.max(comparison.current.count, comparison.previous.count, 1) + '%'
}
async function exportRows() {
  if (!summary.value || !active.value) return
  exporting.value = true
  error.value = ''
  try {
    const { data } = await api.get<Blob>('/api/v1/reports/' + active.value.key + '/export', {
      params: detailFilters.value, responseType: 'blob',
    })
    const url = URL.createObjectURL(data)
    const link = document.createElement('a')
    link.href = url
    link.download = 'yaandu-' + active.value.key + '.csv'
    link.click()
    window.setTimeout(() => URL.revokeObjectURL(url), 1000)
  } catch (failure) {
    if (axios.isAxiosError(failure) && failure.response?.status === 422) {
      error.value = 'Narrow the report period or scope before exporting.'
    } else {
      error.value = caseError(failure, 'The CSV could not be exported.')
    }
  } finally {
    exporting.value = false
  }
}
</script>

<template>
  <div class="reports-page" :aria-busy="loading">
    <div class="report-heading">
      <h1>Reports and actions</h1>
      <div class="button-row">
        <RouterLink class="secondary" to="/dashboards">Role dashboards</RouterLink>
        <RouterLink v-if="session.staff?.features.report_builder" class="secondary" to="/report-builder">Report builder</RouterLink>
        <RouterLink v-if="session.staff?.features.scheduled_reports" class="secondary" to="/scheduled-reports">Scheduled reports</RouterLink>
      </div>
    </div>
    <form class="panel report-filters" aria-label="Report filters" @submit.prevent="load">
      <label>From (UTC) <input v-model="filters.from" type="date" :max="filters.to || undefined"></label>
      <label>To (UTC) <input v-model="filters.to" type="date" :min="filters.from || undefined"></label>
      <label>Branch
        <select v-model="filters.branch_id" @change="filters.department_id = undefined">
          <option :value="undefined">All branches</option>
          <option v-for="branch in summary?.branches" :key="branch.id" :value="branch.id">{{ branch.name }}</option>
        </select>
      </label>
      <label>Department
        <select v-model="filters.department_id">
          <option :value="undefined">All departments</option>
          <option v-for="department in departments" :key="department.id" :value="department.id">
            {{ filters.branch_id ? department.name : (summary?.branches.find(branch => branch.id === department.branch_id)?.name ?? 'Branch') + ' · ' + department.name }}
          </option>
        </select>
      </label>
      <button class="primary" :disabled="loading || loadingRows || exporting || comparing">Apply report filters</button>
    </form>
    <p v-if="loading" role="status">Loading reports…</p>
    <p v-if="error" role="alert" class="error">{{ error }}</p>
    <template v-if="summary">
      <section class="panel report-queue" aria-labelledby="quick-actions-heading">
        <h2 id="quick-actions-heading">Quick actions</h2>
        <ul class="action-metrics">
          <li v-for="metric in actions" :key="metric.key">
            <button class="metric-action" :class="{ 'metric-action-active': metric.count > 0 }" :aria-labelledby="'action-label-' + metric.key" :aria-describedby="'action-count-' + metric.key" :disabled="loading || loadingRows || exporting || comparing" @click="drill(metric)">
              <span :id="'action-label-' + metric.key">{{ metric.label }}</span>
              <strong :id="'action-count-' + metric.key">{{ metric.count }}</strong>
            </button>
          </li>
        </ul>
      </section>
      <div class="report-cards report-headlines">
        <section class="panel">
          <h2>Response coverage</h2>
          <p class="report-value">{{ summary.response_coverage.percentage === null ? '—' : summary.response_coverage.percentage + '%' }}</p>
          <p>{{ summary.response_coverage.decided }} of {{ summary.response_coverage.eligible }} eligible {{ summary.response_coverage.eligible === 1 ? 'case' : 'cases' }} responded</p>
        </section>
        <section class="panel">
          <h2>Customer satisfaction</h2>
          <p class="report-value">{{ summary.satisfaction.average === null ? '—' : summary.satisfaction.average + ' / ' + summary.satisfaction.scale }}</p>
          <p>{{ summary.satisfaction.rated }} rated responses</p>
        </section>
      </div>
      <section aria-labelledby="outcomes-heading">
        <h2 id="outcomes-heading">Outcome measures</h2>
        <div class="report-cards">
          <section v-for="outcome in summary.outcomes" :key="outcome.label" class="panel">
            <h3>{{ outcome.label }}</h3>
            <p class="report-value">{{ outcomeValue(outcome) }}</p>
            <p v-if="outcome.unit === 'percent'">{{ outcome.numerator }} of {{ outcome.denominator }} eligible records</p>
            <p v-else>{{ outcome.count }} measured records</p>
            <button class="text-button" :disabled="loading || loadingRows" @click="openOutcome(outcome.metric)">View records</button>
            <template v-if="outcome.unit === 'percent'">
              <span> · </span><button class="text-button" :disabled="loading || loadingRows" @click="openOutcome(outcome.base)">View eligible records</button>
            </template>
          </section>
        </div>
      </section>
      <section class="panel" aria-labelledby="sentiment-heading">
        <h2 id="sentiment-heading">Sentiment distribution</h2>
        <p v-if="summary.sentiment_distribution.total === 0">No feedback in this period.</p>
        <p v-else>Share of {{ summary.sentiment_distribution.total }} feedback {{ summary.sentiment_distribution.total === 1 ? 'record' : 'records' }} in scope, including unclassified feedback.</p>
        <ul class="record-list reports-metrics">
          <li v-for="metric in sentiment" :key="metric.key">
            <button class="text-button" :disabled="loading || loadingRows || exporting || comparing" @click="drill(metric)">{{ metric.label }}</button>
            <strong>{{ metric.count }}<template v-if="summary.sentiment_distribution.total"> · {{ sentimentShare(metric.count) }}%</template></strong>
            <div v-if="summary.sentiment_distribution.total" class="period-track" aria-hidden="true">
              <span :style="{ width: sentimentShare(metric.count) + '%' }"></span>
            </div>
          </li>
        </ul>
      </section>
      <ReportCharts :filters="summary.filters" :busy="loading || loadingRows || comparing || exporting" @drill="openChart" />
      <section class="panel" aria-labelledby="report-metrics-heading">
        <h2 id="report-metrics-heading">Report metrics</h2>
        <ul class="record-list reports-metrics">
          <li v-for="metric in metrics" :key="metric.key">
            <button class="text-button" :disabled="loading || loadingRows || exporting || comparing" @click="drill(metric)">{{ metric.label }}</button>
            <strong>{{ metric.count }}</strong>
          </li>
        </ul>
      </section>
      <section v-if="active" class="panel" aria-labelledby="report-detail-heading">
        <div class="section-heading">
          <h2 id="report-detail-heading" ref="detailHeading" tabindex="-1">{{ active.label }}</h2>
          <button v-if="details?.exportable_count" class="secondary" :disabled="exporting || loading || loadingRows" @click="exportRows">Export CSV</button>
        </div>
        <p>{{ active.definition }}</p>
        <p v-if="detailContext">Chart group {{ detailContext }}</p>
        <button v-if="session.staff?.features.report_comparisons" type="button" class="secondary" :disabled="comparing || loading || loadingRows" @click="compare">Compare with previous period</button>
        <p v-if="comparing" role="status">Loading period comparison…</p>
        <section v-if="comparison" class="structure-editor" aria-label="Period comparison">
          <h3>Period comparison</h3>
          <p>{{ comparison.difference > 0 ? '+' : '' }}{{ comparison.difference }} records
            <template v-if="comparison.change_percent !== null"> · {{ comparison.change_percent }}%</template>
          </p>
          <p v-if="comparison.change_percent === null">Percentage change is unavailable with a zero baseline.</p>
          <ul class="period-bars">
            <li v-for="(period, name) in { Current: comparison.current, Previous: comparison.previous }" :key="name">
              <strong>{{ name }} · {{ period.count }}</strong>
              <div class="period-track" aria-hidden="true"><span :style="{ width: periodWidth(period.count, comparison) }"></span></div>
              <p>{{ period.filters.from }} through {{ period.filters.to }} UTC</p>
              <button type="button" class="text-button" :disabled="loading || loadingRows || comparing" @click="openPeriod(period)">View {{ name.toLowerCase() }} records</button>
              <details>
                <summary>{{ name }} daily counts</summary>
                <ul class="record-list"><li v-for="day in period.daily" :key="day.date"><time :datetime="day.date">{{ day.date }}</time><span>{{ day.count }}</span></li></ul>
              </details>
            </li>
          </ul>
        </section>
        <p v-if="loadingRows" role="status">Loading matching records…</p>
        <template v-if="details">
          <p>{{ details.total }} matching {{ details.total === 1 ? 'record' : 'records' }}<template v-if="details.exportable_count > 0 && details.exportable_count < details.total"> · {{ details.exportable_count }} available to export</template></p>
          <ul v-if="details.data.length" class="record-list report-records">
            <li v-for="row in details.data" :key="row.reference">
              <div>
                <RouterLink v-if="row.destination" :to="row.destination">{{ row.reference }}</RouterLink>
                <code v-else>{{ row.reference }}</code>
                <p>{{ row.branch }}<template v-if="row.department"> · {{ row.department }}</template></p>
              </div>
              <div>
                <span>{{ label(row.status) }}<template v-if="row.rating !== null"> · {{ row.rating }}/5</template></span>
                <time :datetime="row.event_time">{{ date.format(new Date(row.event_time)) }} UTC</time>
              </div>
            </li>
          </ul>
          <nav v-if="details.page > 1 || details.has_more" class="button-row" aria-label="Report pages">
            <button class="secondary" :disabled="details.page === 1 || exporting" @click="drill(active, details.page - 1, true, detailFilters, detailContext)">Previous</button>
            <span>Page {{ details.page }}</span>
            <button class="secondary" :disabled="!details.has_more || exporting" @click="drill(active, details.page + 1, true, detailFilters, detailContext)">Next</button>
          </nav>
        </template>
      </section>
    </template>
  </div>
</template>

<style scoped>
[aria-labelledby="sentiment-heading"] .reports-metrics li { flex-wrap: wrap; }
[aria-labelledby="sentiment-heading"] .period-track { flex: 0 0 100%; }
</style>
