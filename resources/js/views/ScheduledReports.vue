<script setup lang="ts">
import { staffReportPeriod, useStaffDate } from '../staff-display'
import SegmentedTabs from '../components/staff-ui/SegmentedTabs.vue'
import Button from '../components/staff-ui/Button.vue'
import EmptyState from '../components/staff-ui/EmptyState.vue'
import { computed, nextTick, onMounted, ref } from 'vue'
import { api } from '../session'
import { caseError, label } from '../casework/types'

type Schedule = {
  id: number; metric: string; branch: string; frequency: string; channel: string; state: string; next_at: string | null
  owner: string; mine: boolean; can_approve: boolean
}
type Run = {
  id: number; metric: string; branch: string; period_from: string; period_to: string; record_count: number; email_state: string
}
type Data = { has_more: boolean; schedules: Schedule[]; runs: Run[]; branches: { id: number; name: string }[]; metrics: Record<string, string>; email_available: boolean }
const path = '/api/v1/report-schedules'
const data = ref<Data>()
const draft = ref({ branch_id: undefined as number | undefined, metric: '', frequency: 'weekly', channel: 'in_app' })
const error = ref('')
const notice = ref('')
const busy = ref(false)
const requestOpen = ref(false)
const branchField = ref<HTMLSelectElement>()
async function toggleRequest() {
  requestOpen.value = !requestOpen.value
  await nextTick()
  if (requestOpen.value) branchField.value?.focus()
}
const formatDate = useStaffDate()
const scheduleViews = [{ key: 'pending', title: 'Pending approval' }, { key: 'approved', title: 'Active' }, { key: 'disabled', title: 'Disabled' }, { key: 'runs', title: 'Run history' }] as const
const scheduleTabs = scheduleViews.map(view => ({ id: view.key, label: view.title }))
function selectSchedule(id: string) {
  const view = scheduleViews.find(item => item.key === id)
  if (view && !busy.value) void browse(view.key, 1)
}
const scheduleView = ref<(typeof scheduleViews)[number]['key']>('pending')
const visibleSchedules = computed(() => data.value?.schedules.filter(schedule => schedule.state === scheduleView.value) ?? [])

const page = ref(1)
async function load(view = scheduleView.value, target = 1) {
  const result = await api.get<Data>(path, { params: { view, page: target } })
  data.value = result.data
  scheduleView.value = view
  page.value = target
}

async function browse(view: typeof scheduleView.value, target: number) {
  busy.value = true
  error.value = ''
  try { await load(view, target) } catch (failure) {
    error.value = caseError(failure, 'Report schedules could not be loaded.')
  } finally {
    busy.value = false
  }
}

async function perform(task: () => Promise<unknown>, message = '') {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await task()
    await load()
    notice.value = message
  } catch (failure) {
    error.value = caseError(failure, 'The report schedule could not be updated.')
  } finally {
    busy.value = false
  }
}
onMounted(() => browse(scheduleView.value, 1))

function create() {
  return perform(async () => {
    await api.post(path, draft.value)
    requestOpen.value = false
    scheduleView.value = 'pending'
  }, 'Schedule submitted for approval.')
}

function decide(id: number, action: 'approve' | 'disable') {
  return perform(async () => {
    await api.put(path + '/' + id, { action })
    scheduleView.value = action === 'approve' ? 'approved' : 'disabled'
  }, action === 'approve' ? 'Schedule approved.' : 'Schedule disabled.')
}
</script>

<template>
  <div class="section-heading">
    <div>
      <h1>Scheduled reports</h1>
      <p class="schedule-caption">Review requests, active schedules and previous runs.</p>
    </div>
    <div class="button-row">
      <RouterLink to="/reports">Reports and actions</RouterLink>
      <Button v-if="data?.branches.length" :variant="requestOpen ? 'secondary' : 'primary'" :disabled="busy"
        :aria-expanded="requestOpen" @click="toggleRequest">{{ requestOpen ? 'Cancel schedule' : 'New schedule' }}</Button>
    </div>
  </div>
  <p v-if="error" class="error" role="alert">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>
  <p v-if="!data && busy" role="status">Loading report schedules…</p>
  <template v-if="data">
    <form v-if="requestOpen" class="panel structure-editor" @submit.prevent="create">
      <h2>Request a schedule</h2>
      <label>Branch
        <select ref="branchField" v-model="draft.branch_id" required :disabled="busy">
          <option :value="undefined" disabled>Choose a branch</option>
          <option v-for="branch in data.branches" :key="branch.id" :value="branch.id">{{ branch.name }}</option>
        </select>
      </label>
      <label>Metric
        <select v-model="draft.metric" required :disabled="busy">
          <option value="" disabled>Choose a metric</option>
          <option v-for="(title, metric) in data.metrics" :key="metric" :value="metric">{{ title }}</option>
        </select>
      </label>
      <label>Frequency
        <select v-model="draft.frequency" :disabled="busy"><option value="daily">Daily</option><option value="weekly">Weekly</option></select>
      </label>
      <label>Notice delivery
        <select v-model="draft.channel" :disabled="busy">
          <option value="in_app">In-app notice</option>
          <option v-if="data.email_available" value="email">In-app notice and email reminder</option>
        </select>
      </label>
      <p class="form-help">An independent approver must approve the schedule. Runs are scheduled for 08:00 UTC.</p>
      <button class="primary" :disabled="busy">Request report schedule</button>
    </form>
    <SegmentedTabs variant="underline" label="Scheduled report views" :model-value="scheduleView" :tabs="scheduleTabs" @update:model-value="selectSchedule">
    <section v-if="scheduleView !== 'runs'" class="panel structure-editor schedule-results" aria-labelledby="report-schedule-heading">
      <h2 id="report-schedule-heading" :class="{ 'sr-only': !visibleSchedules.length }">Report schedules</h2>
      <EmptyState v-if="!visibleSchedules.length" :title="'No schedules in this view.'" icon="chart"
        :description="scheduleView === 'pending' ? 'New schedules appear here until an independent reviewer approves them.' : 'Select another tab to see schedules in other stages.'">
        <template v-if="data.branches.length && !requestOpen && scheduleView === 'pending'" #actions>
          <Button icon="plus" @click="toggleRequest">Request a schedule</Button>
        </template>
      </EmptyState>
      <ul v-else class="record-list">
        <li v-for="schedule in visibleSchedules" :key="schedule.id">
          <div>
            <strong>{{ data.metrics[schedule.metric] }}</strong>
            <p>{{ schedule.branch }} · {{ schedule.owner }}</p>
            <p>{{ label(schedule.frequency) }} · {{ label(schedule.channel) }} · {{ label(schedule.state) }}</p>
            <p v-if="schedule.state === 'approved' && schedule.next_at">Next run {{ formatDate(schedule.next_at) }}</p>
          </div>
          <div class="button-row">
            <button v-if="schedule.state === 'pending' && schedule.can_approve" class="primary" :disabled="busy" @click="decide(schedule.id, 'approve')">Approve schedule</button>
            <button v-if="schedule.state !== 'disabled' && (schedule.mine || schedule.can_approve)" class="secondary" :disabled="busy" @click="decide(schedule.id, 'disable')">Disable schedule</button>
          </div>
        </li>
      </ul>
    </section>
    <section v-else class="panel structure-editor" aria-labelledby="report-runs-heading">
      <h2 id="report-runs-heading">My report runs</h2>
      <EmptyState v-if="!data.runs.length" title="No completed runs yet." icon="chart" />
      <ul v-else class="record-list">
        <li v-for="run in data.runs" :key="run.id">
          <div>
            <strong>{{ data.metrics[run.metric] }} · {{ run.record_count }}</strong>
            <p>{{ run.branch }} · {{ staffReportPeriod(run.period_from, run.period_to) }}</p>
            <p v-if="run.email_state !== 'none'">Email {{ label(run.email_state).toLowerCase() }}</p>
          </div>
        </li>
      </ul>
    </section>
    </SegmentedTabs>
    <nav v-if="page > 1 || data.has_more" class="button-row" aria-label="Scheduled report pages">
      <button class="secondary" :disabled="busy || page === 1" @click="browse(scheduleView, page - 1)">Previous</button>
      <span role="status">Page {{ page }}</span>
      <button class="secondary" :disabled="busy || !data.has_more" @click="browse(scheduleView, page + 1)">Next</button>
    </nav>
  </template>
</template>

<style scoped>
.schedule-caption { color: var(--staff-muted); margin: var(--space-1) 0 0; }
.schedule-results { max-width: none; }
.schedule-results :deep(.ui-empty) { align-content: center; gap: var(--space-3); min-height: 17rem; }
.schedule-results :deep(.ui-empty .ui-icon-tile) { height: 48px; width: 48px; background: var(--staff-accent-soft); }
.schedule-results .record-list li { flex-wrap: wrap; overflow-wrap: anywhere; }
</style>
