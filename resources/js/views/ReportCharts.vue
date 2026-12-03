<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { api, errorMessage } from '../session'

type Filters = { from: string; to: string; branch_id?: number; department_id?: number; category_id?: number; aspect_topic?: string }
type Chart = {
  metric: string
  base_metric: string | null
  unit: 'count' | 'percent' | 'rating'
  entries: { label: string; value: number | null; records: number; eligible: number; filters: Partial<Filters> }[]
}
const props = defineProps<{ filters: Filters; busy: boolean }>()
const emit = defineEmits<{ drill: [metric: string, filters: Partial<Filters>, label: string] }>()
const selections: Record<string, string> = {
  feedback_trend: 'Feedback trend',
  branch_performance: 'Branch response performance',
  department_performance: 'Department SLA performance',
  complaint_categories: 'Complaint categories',
  positive_aspects: 'Top positive aspects',
  negative_aspects: 'Top negative aspects',
  sla_trend: 'SLA compliance trend',
  resolution_trend: 'First resolution trend',
  satisfaction_trend: 'Customer satisfaction trend',
  escalation_trend: 'Escalation trend',
  department_workload: 'Department workload',
  recurrence_trend: 'Recurring complaint trend',
}
const selected = defineModel<string>({ required: true })
const chart = ref<Chart>()
const busy = ref(false)
const error = ref('')
const scale = computed(() => chart.value?.unit === 'percent' ? 100 : chart.value?.unit === 'rating' ? 5
  : Math.max(1, ...(chart.value?.entries.map(entry => entry.value ?? 0) ?? [])))

watch(() => [selected.value, props.filters] as const, async ([key, filters], _, onCleanup) => {
  const controller = new AbortController()
  onCleanup(() => controller.abort())
  busy.value = true
  chart.value = undefined
  error.value = ''
  try {
    const response = await api.get<Chart>('/api/v1/reports/charts/' + key, { params: filters, signal: controller.signal })
    if (!controller.signal.aborted) chart.value = response.data
  } catch (failure) {
    if (!controller.signal.aborted) error.value = errorMessage(failure, 'Could not load this chart.')
  } finally {
    if (!controller.signal.aborted) busy.value = false
  }
}, { immediate: true })
</script>

<template>
  <section class="panel" aria-labelledby="report-charts-heading">
    <div class="section-heading chart-heading">
      <h2 id="report-charts-heading">Trends and breakdowns</h2>
      <label>Chart
        <select v-model="selected" :disabled="props.busy">
          <option v-for="(title, key) in selections" :key="key" :value="key">{{ title }}</option>
        </select>
      </label>
    </div>
    <p v-if="busy" role="status">Loading chart…</p>
    <p v-if="error" role="alert" class="error">{{ error }}</p>
    <template v-if="chart">
      <p v-if="!chart.entries.length">No records in this scope and period.</p>
      <ul v-else class="record-list chart-list" tabindex="0" :aria-label="selections[selected]">
        <li v-for="entry in chart.entries" :key="JSON.stringify(entry.filters)">
          <div class="chart-value">
            <button type="button" class="text-button" :disabled="props.busy" @click="emit('drill', chart.metric, entry.filters, entry.label)">{{ entry.label }}</button>
            <strong v-if="entry.value !== null">{{ entry.value }}{{ chart.unit === 'percent' ? '%' : chart.unit === 'rating' ? ' / 5' : '' }}</strong>
            <span v-else>No measured records</span>
          </div>
          <div v-if="entry.value !== null" class="period-track" aria-hidden="true"><span :style="{ width: entry.value / scale * 100 + '%' }"></span></div>
          <button v-if="chart.base_metric && entry.eligible" type="button" class="text-button" :disabled="props.busy"
            @click="emit('drill', chart.base_metric, entry.filters, entry.label)">{{ entry.records }} of {{ entry.eligible }} eligible records</button>
          <span v-else-if="chart.unit === 'rating' && entry.records">{{ entry.records }} rated responses</span>
        </li>
      </ul>
    </template>
  </section>
</template>

<style scoped>
.chart-heading label { width: min(100%, 17rem); }
.chart-list { max-block-size: 24rem; overflow-y: auto; padding: .125rem .5rem .125rem .125rem; }
.chart-list li { display: block; }
.chart-value { display: flex; justify-content: space-between; align-items: baseline; gap: 1rem; }
.chart-value button { text-align: start; }
.chart-value strong { font-variant-numeric: tabular-nums; }
</style>
