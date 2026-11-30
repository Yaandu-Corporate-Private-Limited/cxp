<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api, errorMessage } from '../session'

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
    <div class="section-heading"><h1>Role dashboards</h1><RouterLink to="/reports">Reports and actions</RouterLink></div>
    <p v-if="busy" role="status">Loading dashboard…</p>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <button v-if="error" type="button" class="secondary" :disabled="busy" @click="load()">Retry</button>
    <p v-if="dashboard && !title">Your roles can use Reports and actions.</p>
    <template v-if="dashboard && title">
      <label v-if="dashboard.roles.length > 1" class="panel role-choice">Dashboard role
        <select :value="dashboard.selected" :disabled="busy" @change="load(($event.target as HTMLSelectElement).value)">
          <option v-for="role in dashboard.roles" :key="role.key" :value="role.key">{{ role.label }}</option>
        </select>
      </label>
      <section class="panel role-intro" aria-labelledby="role-title">
        <h2 id="role-title">{{ title }} dashboard</h2>
        <p>{{ dashboard.filters.from }} through {{ dashboard.filters.to }} UTC</p>
        <p>Counts use your current reporting permissions. Open Reports and actions to filter by branch, department or date.</p>
      </section>
      <ul class="role-metrics" aria-label="Dashboard metrics">
        <li v-for="metric in dashboard.metrics" :key="metric.key" class="panel">
          <h3><RouterLink :to="{ path: '/reports', query: { ...dashboard.filters, metric: metric.key } }">{{ metric.label }}</RouterLink></h3>
          <p class="report-value">{{ metric.count }}</p>
          <p>{{ metric.definition }}</p>
        </li>
      </ul>
    </template>
  </div>
</template>

<style scoped>
.role-choice { display: block; margin-bottom: 1rem; }
.role-intro { max-width: none; }
.role-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: 1rem; padding: 0; list-style: none; }
.role-metrics .panel { margin: 0; }
.role-metrics h3 { margin-top: 0; }
</style>
