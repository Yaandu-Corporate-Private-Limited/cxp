<script setup lang="ts">
import { metricShare, staffCount, staffReportPeriod } from '../staff-display'
import { computed, onMounted, ref } from 'vue'
import { api, errorMessage } from '../session'
import Popover from '../components/staff-ui/Popover.vue'
import Icon from '../components/Icon.vue'

const props = defineProps<{ branchId?: number }>()
type Dashboard = {
  decision_count: number | null
  roles: { key: string; label: string }[]
  selected: string | null
  filters: { from: string; to: string; branch_id?: number }
  metrics: { key: string; label: string; definition: string; count: number }[]
}

const emit = defineEmits<{ initial: [dashboard: Dashboard] }>()
const dashboard = ref<Dashboard>()
const busy = ref(false)
const error = ref('')
const title = computed(() => dashboard.value?.roles.find(role => role.key === dashboard.value?.selected)?.label)
const attentionMetrics = new Set(['feedback_critical', 'tickets_overdue', 'tickets_verification', 'cases_reopened'])
const metrics = computed(() => dashboard.value?.metrics ?? [])
const confirmedRatio = computed(() => {
  const confirmed = metrics.value.find(item => item.key === 'validation_confirmed')?.count
  const total = dashboard.value?.decision_count
  return metricShare(confirmed, total)
})
const exceptions = computed(() => metrics.value.filter(requiresAttention))

function requiresAttention(metric: Dashboard['metrics'][number]) {
  return metric.count > 0 && attentionMetrics.has(metric.key)
}

async function load(role?: string) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    dashboard.value = (await api.get<Dashboard>('/api/v1/role-dashboards', { params: { role, branch_id: props.branchId } })).data
    if (!role) emit('initial', dashboard.value)
  } catch (failure) {
    error.value = errorMessage(failure, 'Could not load this dashboard.')
  } finally {
    busy.value = false
  }
}

onMounted(() => load())
</script>

<template>
  <div class="reports-page">
    <header class="report-heading role-intro">
      <div>
        <h1>Role dashboards</h1>
        <div v-if="dashboard && title" class="role-period"><h2>{{ title }} dashboard</h2> · {{ staffReportPeriod(dashboard.filters.from, dashboard.filters.to) }}</div>
      </div>
      <div class="ui-actions">
        <Popover v-if="dashboard && title && dashboard.roles.length > 1" :label="title">
          <template #default="{ close }">
            <div class="role-options">
              <button v-for="role in dashboard.roles" :key="role.key" type="button" class="text-button"
                :aria-pressed="dashboard.selected === role.key" :disabled="busy"
                @click="close(true); load(role.key)">
                {{ role.label }}<span v-if="dashboard.selected === role.key" aria-hidden="true"> ✓</span>
              </button>
            </div>
          </template>
        </Popover>
        <RouterLink class="secondary" to="/reports">Reports and actions</RouterLink>
      </div>
    </header>
    <p v-if="busy" role="status">Loading dashboard…</p>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <button v-if="error" type="button" class="secondary" :disabled="busy" @click="load()">Retry</button>
    <p v-if="dashboard && !title">Your roles can use Reports and actions.</p>
    <template v-if="dashboard && title">
      <section class="panel role-attention" :class="{ 'role-attention-active': exceptions.length }" aria-labelledby="dashboard-attention">
        <Icon :name="exceptions.length ? 'alert' : 'check'" /><h2 id="dashboard-attention">Needs attention</h2>
        <p v-if="!exceptions.length">No exceptions in these measures for this period.</p>
        <RouterLink v-for="metric in exceptions" :key="metric.key" class="exception-link" :to="{ path: '/reports', query: { ...dashboard.filters, metric: metric.key } }">
          <strong>{{ staffCount(metric.count) }}</strong> {{ metric.label }} →
        </RouterLink>
      </section>
      <ul class="role-metrics" aria-label="Dashboard metrics">
        <li v-for="metric in metrics.filter(item => !requiresAttention(item))" :key="metric.key" class="panel">
          <h3><Icon :name="metric.key.startsWith('feedback') ? 'inbox' : metric.key === 'validation_confirmed' ? 'check' : 'folder'" /><RouterLink :to="{ path: '/reports', query: { ...dashboard.filters, metric: metric.key } }">{{ metric.label }}</RouterLink></h3>
          <p class="report-value">{{ staffCount(metric.count) }}</p>
          <div v-if="metric.key === 'validation_confirmed' && confirmedRatio" class="decision-share">
            <progress :value="confirmedRatio.count" :max="confirmedRatio.total" aria-label="Share of customer decisions confirmed"></progress>
            <small>{{ staffCount(confirmedRatio.count) }} of {{ staffCount(confirmedRatio.total) }} customer decisions</small>
          </div>
          <p class="metric-definition">{{ metric.definition }}</p>
        </li>
      </ul>
    </template>
  </div>
</template>

<style scoped>
.role-attention-active { background: var(--danger-soft, var(--staff-danger-soft)); border-inline-start: .25rem solid var(--danger); }
.role-options { display: grid; gap: .375rem; min-width: 12rem; }

.role-intro { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: .75rem; }
.role-period h2 { display: inline; font: inherit; }
.role-period, .metric-definition { margin: .25rem 0 0; color: var(--muted); font-size: .875rem; }
.role-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: 1rem; padding: 0; list-style: none; }
.role-metrics .panel { margin: 0; }
.role-metrics h3 { margin-top: 0; }
.role-options button { text-align: start; padding: 9px 12px; text-decoration: none; color: var(--staff-text); border-radius: 8px; }
.role-options button:is(:hover, [aria-pressed=true]) { background: var(--staff-accent-soft); color: var(--staff-accent-hover); }
.role-intro h1, .role-attention :is(h2,p) { margin: 0; }
.role-attention { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; padding: 14px 18px; }
.role-attention h2 { font-size: .9375rem; margin-right: 6px; }
.role-attention-active :is(svg,a) { color: var(--staff-danger); }
.role-metrics h3 { display: flex; align-items: center; gap: 10px; }
.role-metrics h3 svg { background: var(--staff-accent-soft); color: var(--staff-accent); padding: 7px; width: 32px; height: 32px; flex: none; border-radius: 9px; }
.role-metrics a { color: var(--staff-text); text-decoration: none; }
.role-metrics a:hover { text-decoration: underline; }
.decision-share progress { width: 100%; height: 6px; accent-color: var(--staff-success); }
@media (max-width: 767px) {
  .role-intro .ui-actions { display: grid; width: 100%; }
  .role-intro :deep(.ui-popover > button) { width: 100%; }
}
</style>
