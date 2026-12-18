<script setup lang="ts">
import { staffReportPeriod } from '../staff-display'
import { computed, onMounted, ref } from 'vue'
import { api, errorMessage } from '../session'
import Popover from '../components/staff-ui/Popover.vue'

type Dashboard = {
  roles: { key: string; label: string }[]
  selected: string | null
  filters: { from: string; to: string }
  metrics: { key: string; label: string; definition: string; count: number }[]
}

const dashboard = ref<Dashboard>()
const busy = ref(false)
const error = ref('')
const title = computed(() => dashboard.value?.roles.find(role => role.key === dashboard.value?.selected)?.label)
const attentionMetrics = new Set(['feedback_critical', 'tickets_overdue', 'tickets_verification', 'cases_reopened'])
const metrics = computed(() => dashboard.value?.metrics ?? [])
const exceptions = computed(() => metrics.value.filter(requiresAttention))

function requiresAttention(metric: Dashboard['metrics'][number]) {
  return metric.count > 0 && attentionMetrics.has(metric.key)
}

async function load(role?: string) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    dashboard.value = (await api.get<Dashboard>('/api/v1/role-dashboards', { params: { role } })).data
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
    <div class="report-heading"><h1>Role dashboards</h1><RouterLink class="secondary" to="/reports">Reports and actions</RouterLink></div>
    <p v-if="busy" role="status">Loading dashboard…</p>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <button v-if="error" type="button" class="secondary" :disabled="busy" @click="load()">Retry</button>
    <p v-if="dashboard && !title">Your roles can use Reports and actions.</p>
    <template v-if="dashboard && title">
      <section class="panel role-intro" aria-labelledby="role-title">
        <div>
          <h2 id="role-title">{{ title }} dashboard</h2>
          <p>{{ staffReportPeriod(dashboard.filters.from, dashboard.filters.to) }}</p>
        </div>
        <Popover v-if="dashboard.roles.length > 1" :label="title">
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
      </section>
      <section class="panel workday-panel structure-editor" :class="{ 'role-attention-active': exceptions.length }" aria-labelledby="dashboard-attention">
        <h2 id="dashboard-attention">Needs attention</h2>
        <p v-if="!exceptions.length">No exceptions in these measures for this period.</p>
        <RouterLink v-for="metric in exceptions" :key="metric.key" class="workday-link" :to="{ path: '/reports', query: { ...dashboard.filters, metric: metric.key } }">
          <strong>{{ metric.label }}</strong><span class="queue-status queue-urgent">{{ metric.count }}</span>
        </RouterLink>
      </section>
      <ul class="role-metrics" aria-label="Dashboard metrics">
        <li v-for="metric in metrics.filter(item => !requiresAttention(item))" :key="metric.key" class="panel" :class="{ 'attention-metric': requiresAttention(metric) }">
          <h3><RouterLink :to="{ path: '/reports', query: { ...dashboard.filters, metric: metric.key } }">{{ metric.label }}</RouterLink></h3>
          <p class="report-value">{{ metric.count }}</p>
          <p class="metric-definition">{{ metric.definition }}</p>
        </li>
      </ul>
    </template>
  </div>
</template>

<style scoped>
.role-attention-active { background: var(--danger-soft, var(--staff-danger-soft)); border-inline-start: .25rem solid var(--danger); }
.role-options { display: grid; gap: .375rem; min-width: 12rem; }
.role-options button { text-align: start; }
.role-intro { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: .75rem; }
.role-intro p, .metric-definition { margin: .25rem 0 0; color: var(--muted); font-size: .875rem; }
.role-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: 1rem; padding: 0; list-style: none; }
.role-metrics .panel { margin: 0; }
.role-metrics h3 { margin-top: 0; }
.attention-metric { border-inline-start: 3px solid var(--accent); }
</style>
