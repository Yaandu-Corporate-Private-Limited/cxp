<script setup lang="ts">
import Button from '../components/staff-ui/Button.vue'
import FormField from '../components/staff-ui/FormField.vue'
import ActionDialog from '../components/ActionDialog.vue'
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { api } from '../session'
import { useStaffDate } from '../staff-display'
import Timeline from '../components/staff-ui/Timeline.vue'
import { caseError, label } from './types'

type Timer = { id: number; milestone: string; state: string; due_at: string | null; escalation_level: number }
type Exception = { id: number; action: string; state: string; milestone: string; reason: string; decision_reason: string | null; own_request: boolean }
type Event = { id: number; kind: string; level: number; milestone: string; cycle: number; acknowledged_at: string | null }
type Sla = {
  cycle: number | null; timers: Timer[]; exceptions: Exception[]; events: Event[]
  verification: { id: number; state: string }[]; can_work: boolean; can_verify: boolean
}
const props = defineProps<{ path: string; workflow: { name: string; version: number }; revision: number; compact?: boolean }>()
const formatDate = useStaffDate()
const timeline = computed(() => sla.value?.timers.map(timer => ({
  id: String(timer.id), title: label(timer.milestone), detail: timing(timer),
  datetime: timer.due_at ?? undefined, time: timer.due_at ? formatDate(timer.due_at) : undefined,
  tone: timing(timer) === 'Overdue' ? 'danger' as const : timer.state === 'completed' ? 'success' as const : 'neutral' as const,
})) ?? [])
const exceptionOpen = ref(false)
const sla = ref<Sla>()
const error = ref('')
const notice = ref('')
const busy = ref(false)
const milestone = ref('')
const milestoneReason = ref('')
const exceptionTimer = ref<number>()
const exceptionReason = ref('')
const decisionReasons = ref<Record<number, string>>({})
const now = ref(Date.now())
const manualTimers = computed(() => sla.value?.timers.filter(timer =>
  ['running', 'paused'].includes(timer.state) && ['first_response', 'containment', 'customer_follow_up'].includes(timer.milestone)) ?? [])
const exceptionTimers = computed(() => sla.value?.timers.filter(timer => timer.state === 'paused'
  || (timer.state === 'running' && timer.due_at && Date.parse(timer.due_at) > now.value)) ?? [])
const selectedTimer = computed(() => exceptionTimers.value.find(timer => timer.id === exceptionTimer.value))
let clock: number | undefined

async function load() {
  sla.value = (await api.get<Sla>(props.path + '/sla')).data
}

watch(() => props.revision, async () => {
  try { await load() } catch (failure) { error.value = caseError(failure, 'SLA details could not be refreshed.') }
}, { immediate: true })

onMounted(() => {
  clock = window.setInterval(() => { now.value = Date.now() }, 30_000)
})
onUnmounted(() => window.clearInterval(clock))

async function update(method: 'post' | 'put', endpoint: string, body?: object) {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    const { data } = await api[method](props.path + '/sla/' + endpoint, body)
    await load()
    notice.value = data.message
    return true
  } catch (failure) {
    error.value = caseError(failure, 'The SLA could not be updated.')
    return false
  } finally {
    busy.value = false
  }
}

async function recordMilestone() {
  if (await update('post', 'milestones', { milestone: milestone.value, reason: milestoneReason.value })) {
    milestone.value = ''
    milestoneReason.value = ''
  }
}

async function requestException() {
  if (!selectedTimer.value || !exceptionReason.value.trim() || busy.value) return
  if (await update('post', 'exceptions', {
    timer_id: selectedTimer.value.id,
    action: selectedTimer.value.state === 'paused' ? 'resume' : 'pause',
    reason: exceptionReason.value,
  })) {
    exceptionOpen.value = false
    exceptionTimer.value = undefined
    exceptionReason.value = ''
  }
}

function timing(timer: Timer) {
  if (timer.state !== 'running' || !timer.due_at) return label(timer.state)
  const minutes = Math.ceil((Date.parse(timer.due_at) - now.value) / 60_000)
  if (minutes <= 0) return 'Overdue'
  const hours = Math.floor(minutes / 60)
  return hours ? `${hours}h ${minutes % 60}m until due` : `${minutes}m until due`
}
</script>

<template>
  <section aria-labelledby="sla-heading" class="ui-card staff-casework-stack">
    <h3 id="sla-heading">{{ compact ? 'Deadlines' : 'Service-level deadlines' }}</h3>
    <p>{{ workflow.name }} · Version {{ workflow.version }}<template v-if="sla?.cycle"> · Cycle {{ sla.cycle }}</template></p>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-if="notice" role="status">{{ notice }}</p>
    <template v-if="sla">
      <p v-if="!sla.timers.length">No active timer cycle.</p>
      <Timeline v-else-if="compact" label="Deadline timeline" :items="timeline" />
      <ul v-else class="record-list">
        <li v-for="timer in sla.timers" :key="timer.id">
          <strong>{{ label(timer.milestone) }}</strong>
          <span>{{ timing(timer) }}<template v-if="timer.escalation_level"> · Escalation {{ timer.escalation_level }}</template></span>
          <time v-if="timer.due_at && formatDate(timer.due_at)" :datetime="timer.due_at">{{ formatDate(timer.due_at) }}</time>
        </li>
      </ul>
      <template v-if="!compact">
      <form v-if="sla.can_work && manualTimers.length" class="structure-editor" @submit.prevent="recordMilestone">
        <label>Milestone
          <select v-model="milestone" required>
            <option value="" disabled>Select a milestone</option>
            <option v-for="timer in manualTimers" :key="timer.id" :value="timer.milestone">{{ label(timer.milestone) }}</option>
          </select>
        </label>
        <label>Milestone note <textarea v-model="milestoneReason" maxlength="1000" rows="2" required></textarea></label>
        <button class="secondary" :disabled="busy">Record milestone</button>
      </form>
      <button v-if="sla.can_work && exceptionTimers.length" type="button" class="secondary" @click="exceptionTimer = undefined; exceptionReason = ''; exceptionOpen = true">Pause or resume a deadline</button>
      <ActionDialog v-if="exceptionOpen && sla.can_work" title="Request a timer exception" :busy="busy" :error="error" @dismiss="exceptionOpen = false">
      <form class="structure-editor" @submit.prevent="requestException">
        <p class="form-help">The deadline changes only after the request is approved.</p>
        <label>Timer exception
          <select v-model="exceptionTimer" required>
            <option :value="undefined" disabled>Select a timer</option>
            <option v-for="timer in exceptionTimers" :key="timer.id" :value="timer.id">{{ timer.state === 'paused' ? 'Resume' : 'Pause' }} {{ label(timer.milestone).toLowerCase() }}</option>
          </select>
        </label>
        <FormField label="Exception reason" required>
          <template #default="{ control }"><textarea v-bind="control" v-model="exceptionReason" rows="2" maxlength="1000"></textarea></template>
        </FormField>
        <div class="button-row">
          <Button variant="secondary" :disabled="busy" @click="exceptionOpen = false">Cancel</Button>
          <Button type="submit" :loading="busy" :disabled-reason="!selectedTimer ? 'Select a timer to continue.' : !exceptionReason.trim() ? 'Enter an exception reason to continue.' : undefined">Request exception</Button>
        </div>
      </form>
      </ActionDialog>
      <template v-if="sla.exceptions.length">
        <h4>Timer exceptions</h4>
        <ul class="record-list">
          <li v-for="item in sla.exceptions" :key="item.id">
            <strong>{{ label(item.action) }} {{ label(item.milestone).toLowerCase() }} · {{ label(item.state) }}</strong>
            <span>{{ item.reason }}</span>
            <span v-if="item.decision_reason">{{ item.decision_reason }}</span>
            <form v-if="sla.can_verify && !item.own_request && item.state === 'pending'" class="structure-editor"
              @submit.prevent="update('put', 'exceptions/' + item.id, { decision: ($event.submitter as HTMLButtonElement).value, reason: decisionReasons[item.id] })">
              <label>Decision reason <textarea v-model="decisionReasons[item.id]" maxlength="1000" rows="2" required></textarea></label>
              <div class="button-row">
                <button class="secondary" value="approved" :disabled="busy">Approve</button>
                <button class="secondary" value="declined" :disabled="busy">Decline</button>
              </div>
            </form>
          </li>
        </ul>
      </template>
      <details v-if="sla.events.length" class="feedback-translation">
        <summary>Deadline activity ({{ sla.events.length }})</summary>
        <ul class="record-list">
          <li v-for="event in sla.events" :key="event.id">
            <span>{{ label(event.milestone) }} · {{ label(event.kind) }} · Cycle {{ event.cycle }}<template v-if="event.level"> · Level {{ event.level }}</template></span>
            <span v-if="event.acknowledged_at">Acknowledged</span>
            <button v-else-if="sla.can_verify && event.kind === 'breach'" class="secondary" :disabled="busy" @click="update('put', 'events/' + event.id)">Acknowledge escalation</button>
          </li>
        </ul>
      </details>
      <p v-if="sla.verification.length">Latest verification request · {{ label(sla.verification[0]!.state) }}</p>
      </template>
    </template>
  </section>
</template>
