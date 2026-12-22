<script setup lang="ts">
import { staffReportDay, staffReportPeriod, useStaffDate } from '../staff-display'
import axios from 'axios'
import { computed, defineAsyncComponent, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router'
import { api, useSession } from '../session'
import CustomerConversation from '../casework/CustomerConversation.vue'
import StatusBadge from '../components/staff-ui/StatusBadge.vue'
import Icon from '../components/Icon.vue'
import { caseError, label } from '../casework/types'

const ReportCharts = defineAsyncComponent(() => import('./ReportCharts.vue'))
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
const openValidation = ref('')
type Row = {
  reference: string; branch: string; department: string | null; status: string; event_time: string; rating: number | null
  destination: { path: string; query: Record<string, string> } | null
}
type Detail = { data: Row[]; total: number; page: number; has_more: boolean; exportable_count: number }
type Period = { filters: Filters; count: number; daily: { date: string; count: number }[] }
type Comparison = { current: Period; previous: Period; difference: number; change_percent: number | null }
const comparison = ref<Comparison>()
const previousVolume = ref<number>()
const comparing = ref(false)
const props = defineProps<{ defaultBranch?: number }>()
const route = useRoute()
const router = useRouter()
const reportSections = [
  { key: 'overview', title: 'Overview' },
  { key: 'queues', title: 'Work queues' },
  { key: 'outcomes', title: 'Outcomes' },
  { key: 'trends', title: 'Trends' },
  { key: 'metrics', title: 'All metrics' },
] as const
type Section = (typeof reportSections)[number]['key'] | 'records'
const section = computed<Section>(() => route.query.metric ? 'records'
  : reportSections.find(item => item.key === route.query.view)?.key ?? 'overview')
const validationTabs = [
  { key: 'pending', title: 'Awaiting confirmation' },
  { key: 'confirmed', title: 'Confirmed' },
  { key: 'rejected', title: 'Rejected or partial' },
  { key: 'unverified', title: 'Unverified' },
]
const validationQueue = computed(() => validationTabs.some(tab => route.query.metric === 'validation_' + tab.key))
const filtersOpen = ref(false)
const sectionHeading = ref<HTMLElement>()
const metricSearch = ref('')
const nonZeroOnly = ref(false)
const selectedChart = ref('feedback_trend')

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
const visibleMetrics = computed(() => (summary.value?.metrics ?? []).filter(metric =>
  (!nonZeroOnly.value || metric.count > 0) && (metric.label + ' ' + metric.definition).toLocaleLowerCase().includes(metricSearch.value.trim().toLocaleLowerCase())))
const metricGroups = computed(() => visibleMetrics.value.reduce<Record<string, Metric[]>>((groups, metric) => {
  (groups[metric.kind] ??= []).push(metric)
  return groups
}, {}))
const feedbackReceived = computed(() => summary.value?.metrics.find(metric => metric.key === 'feedback_received'))
const unconfirmed = computed(() => summary.value?.metrics.find(metric => metric.key === 'validation_unverified'))
const slaOutcome = computed(() => summary.value?.outcomes.find(outcome => outcome.metric === 'tickets_sla_met'))
const attention = computed(() => actions.value.filter(metric => metric.count > 0))
const displayQueues = computed(() => [...actions.value].sort((a, b) => Number(b.count > 0) - Number(a.count > 0)))
const activeScope = computed(() => {
  const applied = summary.value?.filters
  if (!applied) return []
  return [
    staffReportPeriod(applied.from, applied.to),
    summary.value?.branches.find(branch => branch.id === applied.branch_id)?.name ?? 'All branches',
    summary.value?.departments.find(dept => dept.id === applied.department_id)?.name ?? 'All departments',
  ]
})

function sentimentShare(count: number) {
  const total = summary.value?.sentiment_distribution.total ?? 0
  return total === 0 ? 0 : Math.round(count * 1000 / total) / 10
}
const formatDate = useStaffDate()

function baseQuery(values: Partial<Filters> = routeFilters()): LocationQueryRaw {
  return { from: values.from || undefined, to: values.to || undefined, branch_id: values.branch_id ?? (props.defaultBranch ? 'all' : undefined), department_id: values.department_id }
}

function sectionLink(view: Section) {
  return { path: '/reports', query: { ...baseQuery(), view: view === 'overview' ? undefined : view } }
}

function routeFilters(prefix = ''): Partial<Filters> {
  const values: Partial<Filters> = {}
  for (const key of ['from', 'to'] as const) {
    const value = route.query[prefix + key]
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) values[key] = value
  }
  for (const key of ['branch_id', 'department_id', 'category_id'] as const) {
    const value = route.query[prefix + key]
    if (typeof value === 'string' && /^[1-9]\d{0,14}$/.test(value)) values[key] = Number(value)
  }
  const topic = route.query[prefix + 'aspect_topic']
  if (prefix && typeof topic === 'string' && /^[a-z_]{1,32}$/.test(topic)) values.aspect_topic = topic
  if (!prefix) {
    delete values.category_id
    // An explicit all-branches choice must survive tabs and drill-through.
    if (route.query.branch_id !== 'all') values.branch_id ??= props.defaultBranch
  }
  return values
}

let requestVersion = 0
let lastScope: string | undefined
let lastSection: Section | undefined

async function syncReport() {
  const version = ++requestVersion
  const scope = routeFilters()
  const scopeKey = JSON.stringify(scope)
  const view = section.value
  const viewChanged = lastSection !== undefined && view !== lastSection
  lastSection = view
  const metricKey = route.query.metric
  const context = typeof route.query.group === 'string' ? route.query.group.slice(0, 150) : ''
  const overrides = routeFilters('record_')
  const pageValue = route.query.page
  const page = typeof pageValue === 'string' && /^[1-9]\d{0,5}$/.test(pageValue) ? Number(pageValue) : 1
  error.value = ''
  loadingRows.value = false
  loading.value = false
  if (viewChanged) filtersOpen.value = false

  if (!summary.value || scopeKey !== lastScope) {
    loading.value = true
    try {
      const { data } = await api.get<Summary>('/api/v1/reports', { params: scope })
      if (version !== requestVersion) return
      const applied = { ...data.filters }
      for (const key of ['branch_id', 'department_id'] as const) {
        if (applied[key] != null) applied[key] = Number(applied[key])
      }
      summary.value = { ...data, filters: applied }
      filters.value = { ...applied }
      lastScope = scopeKey
    } catch (failure) {
      if (version === requestVersion) error.value = caseError(failure, 'Reports could not be loaded.')
      return
    } finally {
      if (version === requestVersion) loading.value = false
    }
  }

  if (view === 'overview') {
    previousVolume.value = undefined
    if (session.staff?.features.report_comparisons && summary.value && feedbackReceived.value) {
      void api.get<Comparison>('/api/v1/reports/comparison/feedback_received', { params: summary.value.filters })
        .then(({ data }) => { if (version === requestVersion) previousVolume.value = data.previous.count })
        .catch(() => { if (version === requestVersion) previousVolume.value = undefined })
    }
  }
  if (view !== 'records') {
    active.value = undefined
    details.value = undefined
    comparison.value = undefined
    if (viewChanged) {
      await nextTick()
      if (version === requestVersion) {
        window.scrollTo({ top: 0 })
        sectionHeading.value?.focus({ preventScroll: true })
      }
    }
    return
  }

  const metric = summary.value?.metrics.find(item => item.key === metricKey)
  active.value = metric
  details.value = undefined
  if (!metric || !summary.value) return
  const applied = { ...summary.value.filters, ...overrides }
  if (JSON.stringify(applied) !== JSON.stringify(detailFilters.value) || metric.key !== comparisonMetric) comparison.value = undefined
  detailFilters.value = applied
  detailContext.value = context
  loadingRows.value = true
  await nextTick()
  if (version !== requestVersion) return
  window.scrollTo({ top: 0 })
  detailHeading.value?.focus({ preventScroll: true })
  try {
    const { data } = await api.get<Detail>('/api/v1/reports/' + metric.key, { params: { ...applied, page } })
    if (version === requestVersion) details.value = data
  } catch (failure) {
    if (version === requestVersion) error.value = caseError(failure, 'Matching records could not be loaded.')
  } finally {
    if (version === requestVersion) loadingRows.value = false
  }
}

let comparisonMetric: string | undefined
watch([() => route.fullPath, () => props.defaultBranch], () => { if (route.path === '/reports') void syncReport() }, { immediate: true })

async function applyFilters() {
  const view = section.value === 'records' ? 'overview' : section.value
  const target = { path: '/reports', query: { ...baseQuery(filters.value), view: view === 'overview' ? undefined : view } }
  const unchanged = router.resolve(target).fullPath === route.fullPath
  await router.push(target)
  filtersOpen.value = false
  if (unchanged) {
    lastScope = undefined
    await syncReport()
  }
}

function drill(metric: Metric, page = 1, scope?: Partial<Filters>, context = '') {
  const overrides = Object.fromEntries(Object.entries(scope ?? {}).map(([key, value]) => ['record_' + key, value]))
  return router.push({ path: '/reports', query: { ...baseQuery(summary.value?.filters), ...overrides, metric: metric.key, group: context || undefined, page: page > 1 ? page : undefined } })
}

function openChart(key: string, scope: Partial<Filters>, context: string) {
  const metric = summary.value?.metrics.find(item => item.key === key)
  if (metric) return drill(metric, 1, scope, context)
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
  const version = requestVersion
  const metric = active.value.key
  error.value = ''
  try {
    const { data } = await api.get<Comparison>('/api/v1/reports/comparison/' + metric, { params: detailFilters.value })
    if (version === requestVersion) {
      comparison.value = data
      comparisonMetric = metric
    }
  } catch (failure) {
    if (version === requestVersion) error.value = caseError(failure, 'The period comparison could not be loaded.')
  } finally {
    comparing.value = false
  }
}

function openPeriod(period: Period) {
  if (active.value) return drill(active.value, 1, period.filters, detailContext.value)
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
  <div class="reports-page" :class="{ 'validation-queue': validationQueue }" :aria-busy="loading">
    <div class="report-heading">
      <h1>{{ validationQueue ? 'Customer validation' : 'Reports and actions' }}</h1>
      <details class="report-tools">
        <summary class="secondary">Report tools</summary>
        <div class="report-tool-list">
          <RouterLink to="/dashboards">Role dashboards</RouterLink>
          <RouterLink v-if="session.staff?.features.report_builder" to="/report-builder">Report builder</RouterLink>
          <RouterLink v-if="session.staff?.features.scheduled_reports" to="/scheduled-reports">Scheduled reports</RouterLink>
        </div>
      </details>
    </div>
    <nav class="reports-navigation" aria-label="Report sections">
      <RouterLink v-for="item in reportSections" :key="item.key" :to="sectionLink(item.key)" custom v-slot="{ href, navigate }">
        <a :href="href" :aria-current="section === item.key ? 'page' : undefined" @click="navigate">{{ item.title }}</a>
      </RouterLink>
      <span v-if="section === 'records'" aria-current="page">Records</span>
    </nav>
    <nav v-if="validationQueue" class="configuration-tabs" aria-label="Customer validation">
      <RouterLink v-for="{ key, title } in validationTabs" :key="key"
        :to="{ path: '/reports', query: { ...route.query, metric: 'validation_' + key } }"
        :aria-current="route.query.metric === 'validation_' + key ? 'page' : undefined"
        :class="{ current: route.query.metric === 'validation_' + key }">
        {{ title }}
      </RouterLink>
    </nav>
    <div v-if="summary" class="report-scope">
      <ul aria-label="Applied report filters"><li v-for="scope in activeScope" :key="scope">{{ scope }}</li></ul>
      <button type="button" class="secondary" :aria-expanded="filtersOpen" aria-controls="report-filters"
        @click="filtersOpen = !filtersOpen">{{ filtersOpen ? 'Hide filters' : 'Change filters' }}</button>
    </div>
    <form v-show="filtersOpen" id="report-filters" class="panel report-filters" aria-label="Report filters" @submit.prevent="applyFilters">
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
      <section v-if="section === 'overview'" class="report-overview" aria-labelledby="report-overview-title">
        <h2 id="report-overview-title" ref="sectionHeading" tabindex="-1">Overview</h2>
        <section class="panel report-attention" aria-labelledby="report-attention-title">
          <div class="section-heading">
            <h3 id="report-attention-title">Needs attention</h3>
            <RouterLink :to="sectionLink('queues')">View all work queues</RouterLink>
          </div>
          <p v-if="!attention.length">No work queues have pending records in this scope.</p>
          <ul v-else class="action-metrics">
            <li v-for="metric in attention.slice(0, 3)" :key="metric.key">
              <button class="metric-action metric-action-active" :class="{ 'report-breached': metric.key === 'tickets_overdue' }" :disabled="loading" @click="drill(metric)">
                <span>{{ metric.label }}</span><strong>{{ metric.count }}</strong>
              </button>
            </li>
          </ul>
        </section>
        <section v-if="feedbackReceived" class="volume-brief" aria-labelledby="volume-heading">
          <div>
            <Icon name="inbox" />
            <h3 id="volume-heading">Feedback received</h3>
            <p class="volume-number">{{ feedbackReceived.count }}</p>
            <p class="volume-note">{{ previousVolume === undefined ? 'No comparison available' : previousVolume + ' in the previous period' }}</p>
            <button class="text-button" type="button" @click="openOutcome('feedback_received')">View feedback records <Icon name="arrow" /></button>
          </div>
          <div v-if="previousVolume !== undefined" class="volume-chart" aria-label="Feedback counts by period">
            <div v-for="item in [{ label: 'Current period', value: feedbackReceived.count }, { label: 'Previous period', value: previousVolume }]" :key="item.label">
              <p><span>{{ item.label }}</span><strong>{{ item.value }}</strong></p>
              <div class="volume-track" aria-hidden="true"><span :style="{ width: item.value / Math.max(feedbackReceived.count, previousVolume, 1) * 100 + '%' }"></span></div>
            </div>
          </div>
        </section>
        <div class="report-cards report-headlines">
          <section class="panel">
            <h3>Response coverage</h3>
            <p class="report-value">{{ summary.response_coverage.percentage === null ? '—' : summary.response_coverage.percentage + '%' }}</p>
            <p>{{ summary.response_coverage.decided }} of {{ summary.response_coverage.eligible }} eligible {{ summary.response_coverage.eligible === 1 ? 'case' : 'cases' }} with a customer decision</p>
          </section>
          <section v-if="slaOutcome && slaOutcome.unit === 'percent'" class="panel">
            <h3>First-resolution SLA</h3>
            <p class="report-value">{{ outcomeValue(slaOutcome) }}</p>
            <p>{{ slaOutcome.numerator }} of {{ slaOutcome.denominator }} eligible records</p>
          </section>
          <section class="panel">
            <h3>Customer satisfaction</h3>
            <p class="report-value">{{ summary.satisfaction.average === null ? '—' : summary.satisfaction.average + ' / ' + summary.satisfaction.scale }}</p>
            <p>{{ summary.satisfaction.rated ? summary.satisfaction.rated + ' rated responses' : 'No ratings in this period' }}</p>
            <meter v-if="summary.satisfaction.average !== null" aria-label="Average feedback rating" :max="summary.satisfaction.scale" :value="summary.satisfaction.average"></meter>
          </section>
        </div>

      </section>
      <section v-else-if="section === 'queues'" class="panel report-queue" aria-labelledby="quick-actions-heading">
        <h2 id="quick-actions-heading" ref="sectionHeading" tabindex="-1">Work queues</h2>
        <ul class="action-metrics">
          <li v-for="metric in displayQueues" :key="metric.key">
            <button class="metric-action" :class="{ 'metric-action-active': metric.count > 0, 'report-breached': metric.key === 'tickets_overdue' && metric.count > 0 }" :aria-labelledby="'action-label-' + metric.key" :aria-describedby="'action-count-' + metric.key" :disabled="loading || loadingRows || exporting || comparing" @click="drill(metric)">
              <span :id="'action-label-' + metric.key">{{ metric.label }}</span>
              <strong :id="'action-count-' + metric.key">{{ metric.count }}</strong>
            </button>
          </li>
        </ul>
      </section>
      <section v-else-if="section === 'outcomes'" aria-labelledby="outcomes-heading">
        <h2 id="outcomes-heading" ref="sectionHeading" tabindex="-1">Outcome measures</h2>
        <div class="report-cards outcome-grid">
          <section v-for="outcome in summary.outcomes" :key="outcome.label" class="panel">
            <h3>{{ outcome.label }}</h3>
            <p class="report-value">{{ outcomeValue(outcome) }}</p>
            <p v-if="outcome.unit === 'percent'">{{ outcome.denominator ? outcome.numerator + ' of ' + outcome.denominator + ' eligible records' : 'No eligible records' }}</p>
            <p v-else>{{ outcome.count }} measured records</p>
            <button class="text-button" :disabled="loading || loadingRows" @click="openOutcome(outcome.metric)">View records</button>
            <template v-if="outcome.unit === 'percent'">
              <span> · </span><button class="text-button" :disabled="loading || loadingRows" @click="openOutcome(outcome.base)">View eligible records</button>
            </template>
          </section>
          <section v-if="unconfirmed" class="panel outcome-unconfirmed">
            <h3>{{ unconfirmed.label }}</h3>
            <p class="report-value">{{ unconfirmed.count }}</p>
            <p>Closed without a customer decision</p>
            <button class="text-button" :disabled="loading || loadingRows" @click="drill(unconfirmed)">View records</button>
          </section>
        </div>
      </section>
      <section v-else-if="section === 'trends'" aria-labelledby="report-trends-heading">
        <h2 id="report-trends-heading" ref="sectionHeading" tabindex="-1">Trends</h2>
        <div class="report-trends">
          <ReportCharts v-model="selectedChart" :filters="summary.filters" :busy="loading || loadingRows || comparing || exporting" @drill="openChart" />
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
        </div>
      </section>
      <section v-else-if="section === 'metrics'" class="panel" aria-labelledby="report-metrics-heading">
        <h2 id="report-metrics-heading" ref="sectionHeading" tabindex="-1">All metrics</h2>
        <div class="metric-filters">
          <label class="metric-search">Search metrics <input v-model="metricSearch" type="search" placeholder="Metric name or definition"></label>
          <label class="check-label"><input v-model="nonZeroOnly" type="checkbox"> Non-zero only</label>
        </div>
        <p v-if="!visibleMetrics.length">No metrics match your search.</p>
        <div v-else class="report-cards metric-directory">
          <section v-for="(metrics, kind) in metricGroups" :key="kind">
            <h3>{{ label(kind) }} <small>{{ metrics.length }}</small></h3>
            <ul class="record-list reports-metrics">
              <li v-for="metric in metrics" :key="metric.key">
                <button class="text-button" :disabled="loading || loadingRows || exporting || comparing" @click="drill(metric)">{{ metric.label }}</button>
                <strong :class="{ 'report-nonzero': metric.count > 0 }">{{ metric.count }}</strong>
              </li>
            </ul>
          </section>
        </div>
      </section>
      <section v-else-if="active" class="panel report-detail" aria-labelledby="report-detail-heading">
        <div class="section-heading">
          <h2 id="report-detail-heading" ref="detailHeading" tabindex="-1">{{ active.label }}</h2>
          <button v-if="details?.exportable_count" class="secondary" :disabled="exporting || loading || loadingRows" @click="exportRows">Export CSV</button>
        </div>
        <p>{{ active.definition }}</p>
        <p v-if="validationQueue" class="form-help">Expand follow-up history to review recorded attempts and available actions.</p>
        <p v-if="detailFilters && (detailContext || detailFilters.from !== summary.filters.from || detailFilters.to !== summary.filters.to)" class="record-scope">
          <strong v-if="detailContext">{{ detailContext }} · </strong>{{ staffReportPeriod(detailFilters.from, detailFilters.to) }}
        </p>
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
              <p>{{ staffReportPeriod(period.filters.from, period.filters.to) }}</p>
              <button type="button" class="text-button" :disabled="loading || loadingRows || comparing" @click="openPeriod(period)">View {{ name.toLowerCase() }} records</button>
              <details>
                <summary>{{ name }} daily counts</summary>
                <ul class="record-list"><li v-for="day in period.daily" :key="day.date"><time :datetime="day.date">{{ staffReportDay(day.date) }}</time><span>{{ day.count }}</span></li></ul>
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
                <RouterLink v-if="row.destination" :to="validationQueue
                  ? { ...row.destination, query: { ...row.destination.query, section: 'resolution' } }
                  : row.destination">{{ row.reference }}</RouterLink>
                <code v-else>{{ row.reference }}</code>
                <details v-if="validationQueue && row.destination?.query.case" @toggle="event => (event.currentTarget as HTMLDetailsElement).open ? openValidation = row.reference : openValidation === row.reference && (openValidation = '')" name="validation-history">
                  <summary>Follow-up history</summary>
                  <CustomerConversation v-if="openValidation === row.reference" :reference="row.destination.query.case" @closed="syncReport" />
                </details>
                <p>{{ row.branch }}<template v-if="row.department"> · {{ row.department }}</template></p>
              </div>
              <div>
                <StatusBadge v-if="validationQueue" :label="label(row.status)" :tone="row.status === 'confirmed' ? 'success' : 'neutral'" />
                <span v-else>{{ label(row.status) }}</span>
                <span v-if="row.rating !== null"> · {{ row.rating }}/5</span>
                <time :datetime="row.event_time">{{ formatDate(row.event_time) }}</time>
              </div>
            </li>
          </ul>
          <nav v-if="details.page > 1 || details.has_more" class="button-row" aria-label="Report pages">
            <button class="secondary" :disabled="details.page === 1 || exporting" @click="drill(active, details.page - 1, detailFilters, detailContext)">Previous</button>
            <span>Page {{ details.page }}</span>
            <button class="secondary" :disabled="!details.has_more || exporting" @click="drill(active, details.page + 1, detailFilters, detailContext)">Next</button>
          </nav>
        </template>
      </section>
      <p v-else-if="!loading">This metric is unavailable in the current scope. <RouterLink :to="sectionLink('metrics')">Browse available metrics</RouterLink></p>
    </template>
  </div>
</template>

<style scoped>
[aria-labelledby="sentiment-heading"] .reports-metrics li { flex-wrap: wrap; }
[aria-labelledby="sentiment-heading"] .period-track { flex: 0 0 100%; }
.reports-navigation { display: flex; flex-wrap: wrap; gap: .25rem; border-bottom: 1px solid var(--border); }
.reports-navigation > * { display: inline-flex; align-items: center; min-height: 2.75rem; padding: .375rem .75rem; border-bottom: 2px solid transparent; color: var(--muted); text-decoration: none; font-weight: 650; font-size: .875rem; }
.reports-navigation > a:hover { background: var(--accent-soft); }
.reports-navigation > [aria-current="page"] { border-color: var(--accent); color: var(--accent); background: var(--accent-soft); border-radius: .375rem .375rem 0 0; }
.report-scope { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: .625rem; }
.report-scope ul { display: flex; flex-wrap: wrap; gap: .375rem; margin: 0; padding: 0; font-size: .8125rem; }
.report-scope li, .record-scope { background: var(--staff-neutral-chip); border-radius: .375rem; padding: .25rem .5rem; }
.report-tools { position: relative; }
.report-tools > summary { cursor: pointer; }
.report-tool-list {
  position: absolute;
  z-index: 3;
  inset: calc(100% + .25rem) 0 auto auto;
  min-width: 11rem;
  display: grid;
  gap: .25rem;
  padding: .5rem;
  border: 1px solid var(--border);
  border-radius: .625rem;
  background: var(--surface);
  box-shadow: var(--card-shadow);
}
.report-tool-list a { padding: .625rem; border-radius: .375rem; text-decoration: none; }
.report-tool-list a:hover, .report-tool-list a:focus-visible { background: var(--accent-soft); }
.report-breached strong { color: var(--danger); }
.report-nonzero { color: var(--accent); }
.report-overview { display: grid; gap: .75rem; }
.report-headlines h3 { font-size: 1rem; }
.report-attention h3 { font-size: 1.05rem; }
.report-attention p { margin-bottom: 0; }
.metric-directory { grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); }
@media (min-width: 75rem) {
  .outcome-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
.report-trends { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr); gap: .875rem; margin-top: .75rem; align-items: start; }
.reports-page { gap: var(--space-3); }
.report-scope ul { list-style: none; }
.report-scope li { padding: 0; background: transparent; }
.report-scope li + li::before { content: '·'; margin-inline-end: var(--space-2); }
.report-scope .secondary { padding-block: 5px; min-height: 36px; }
.reports-page .metric-action.report-breached { background: var(--staff-danger-soft); border-color: var(--staff-danger); color: var(--staff-danger); }
.report-queue .metric-action { padding: var(--space-3); min-height: 6rem; }
.outcome-grid .panel { display: flex; flex-direction: column; align-items: start; gap: var(--space-2); }
.outcome-grid .panel > :is(h3,p) { margin: 0; }
.outcome-grid .panel > span { display: none; }
.outcome-grid .panel button { text-align: start; }
.outcome-unconfirmed .report-value { color: var(--staff-warning-text); }
.metric-filters { display: flex; align-items: end; justify-content: space-between; gap: var(--space-3); flex-wrap: wrap; margin-block: var(--space-3); }
.metric-search { flex: 1 1 15rem; max-width: 24rem; }
.metric-directory h3 { display: flex; justify-content: space-between; background: var(--staff-canvas); padding: var(--space-2); border-radius: var(--staff-control-radius); }
.metric-directory .reports-metrics li { padding: 4px 8px; gap: var(--space-2); }
.metric-directory .text-button { text-align: start; }
@media (min-width: 1100px) {
  .metric-directory { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .report-queue .action-metrics { grid-template-columns: repeat(5, minmax(0, 1fr)); }
}
@media (max-width: 810px) { .report-trends { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 540px) {
  .reports-navigation > * { padding-inline: .5rem; }
  .report-headlines .panel { padding-block: .75rem; }
  .report-headlines .panel p:last-child { margin-bottom: 0; }
  .report-headlines { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .625rem; }
  .report-headlines .panel { min-width: 0; }
  .report-headlines h3 { font-size: .875rem; }
}

</style>
