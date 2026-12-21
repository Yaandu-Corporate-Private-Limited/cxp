<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue'
import { api, errorMessage } from '../session'
import { staffReportDay } from '../staff-display'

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

const chartId = useId()
const plotWidth = 640
const plotTop = 18
const plotHeight = 140
const baseline = plotTop + plotHeight
const plotLeft = computed(() => Math.max(45, String(scale.value).length * 11 + 12))
const slotWidth = computed(() => (plotWidth - plotLeft.value) / Math.max(1, chart.value?.entries.length ?? 0))
const measured = computed(() => chart.value?.entries.filter(entry => entry.value !== null) ?? [])

const showAllDays = ref(false)
const daily = computed(() => Boolean(chart.value?.entries.length && chart.value.entries.every(entry => /^\d{4}-\d{2}-\d{2}$/.test(entry.label))))
const shownEntries = computed(() => chart.value?.entries.filter(entry => !daily.value || showAllDays.value || (entry.value !== null && entry.value !== 0)) ?? [])
function barHeight(value: number | null) {
  return value === 0 ? 1 : (value ?? 0) / scale.value * plotHeight
}

watch(() => [selected.value, props.filters] as const, async ([key, filters], _, onCleanup) => {
  const controller = new AbortController()
  onCleanup(() => controller.abort())
  busy.value = true
  chart.value = undefined
  showAllDays.value = false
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
      <template v-else>
        <figure v-if="measured.length" class="trend-figure">
          <svg role="img" :aria-labelledby="chartId + '-title ' + chartId + '-summary'" :viewBox="`0 0 ${plotWidth} ${baseline + 28}`">
            <title :id="chartId + '-title'">{{ selections[selected] }}</title>
            <path :d="`M${plotLeft} ${plotTop}H${plotWidth} M${plotLeft} ${baseline}H${plotWidth}`" class="trend-baseline" />
            <text :x="plotLeft - 6" :y="plotTop + 5" text-anchor="end">{{ scale }}{{ chart.unit === 'percent' ? '%' : '' }}</text>
            <text :x="plotLeft - 6" :y="baseline" text-anchor="end">0</text>
            <rect v-for="(entry, index) in chart.entries" v-show="entry.value !== null" :key="index"
              :class="{ 'trend-zero': entry.value === 0 }"
              :x="plotLeft + index * slotWidth + slotWidth * .15" :width="slotWidth * .7"
              :height="barHeight(entry.value)" :y="baseline - barHeight(entry.value)">
              <title>{{ staffReportDay(entry.label) }} · {{ entry.value }}</title>
            </rect>
            <template v-if="daily">
              <text :x="plotLeft" :y="baseline + 22">{{ staffReportDay(chart.entries[0]!.label) }}</text>
              <text v-if="chart.entries.length > 1" :x="plotWidth - 1" :y="baseline + 22" text-anchor="end">{{ staffReportDay(chart.entries.at(-1)!.label) }}</text>
            </template>
          </svg>
          <figcaption :id="chartId + '-summary'">{{ measured.length }} of {{ chart.entries.length }} entries measured. Values and links are in the table below.</figcaption>
        </figure>
        <button v-if="daily && (shownEntries.length !== chart.entries.length || showAllDays)" type="button" class="secondary"
          :aria-expanded="showAllDays" :aria-controls="chartId + '-days'" @click="showAllDays = !showAllDays">
          {{ showAllDays ? 'Show non-zero days' : 'Show all days' }}
        </button>
        <p v-if="!shownEntries.length">No non-zero days in this period.</p>
        <div :id="chartId + '-days'" class="trend-table" role="region" aria-label="Chart data" tabindex="0">
          <table>
            <caption>{{ selections[selected] }} data</caption>
            <thead><tr><th scope="col">Period or group</th><th scope="col">Value</th><th scope="col">Records</th></tr></thead>
            <tbody>
              <tr v-for="(entry, index) in shownEntries" :key="index">
                <th scope="row"><button type="button" class="text-button" :disabled="props.busy" @click="emit('drill', chart.metric, entry.filters, entry.label)">{{ staffReportDay(entry.label) }}</button></th>
                <td>{{ entry.value === null ? 'No measured records' : entry.value + (chart.unit === 'percent' ? '%' : chart.unit === 'rating' ? ' / 5' : '') }}</td>
                <td>
                  <button v-if="chart.base_metric && entry.eligible" type="button" class="text-button" :disabled="props.busy"
                    @click="emit('drill', chart.base_metric, entry.filters, entry.label)">{{ entry.records }} of {{ entry.eligible }}</button>
                  <template v-else>{{ entry.records }}</template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
    </template>
  </section>
</template>

<style scoped>
.chart-heading label { width: min(100%, 17rem); }
.trend-figure { margin: var(--space-3) 0; }
.trend-figure svg { display: block; width: 100%; max-height: 13rem; fill: var(--accent); }
.trend-baseline { stroke: var(--border); }
.trend-zero { fill: var(--border); }
.trend-figure text { fill: var(--muted); font-size: 17px; }
.trend-figure figcaption { margin-block: .5rem; color: var(--muted); }
.trend-table thead th { position: sticky; top: 0; background: var(--staff-canvas); }
.trend-table { max-height: 16rem; overflow: auto; }
.trend-table table { width: 100%; border-collapse: collapse; }
.trend-table caption, .trend-table :is(th, td) { text-align: start; padding: .5rem; border-bottom: 1px solid var(--border); }
</style>
